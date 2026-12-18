<?php
declare(strict_types=1);

/**
 * Embedded SQLite data layer for CSC Outreach 2.
 *
 * The whole app (web UI + AJAX + mining scripts) talks to a single
 * data/app.db file. The legacy JSON files are kept only as a readable
 * snapshot/mirror so external tooling (e.g. Flutter asset sync) and
 * directory-mining scripts keep working.
 *
 * Run the one-time import with:  php data/migrate_json_to_sqlite.php
 */

function db_file(): string
{
    static $resolved = null;
    if ($resolved !== null) return $resolved;

    $env = getenv('CSC_DB_FILE');
    if (is_string($env) && trim($env) !== '') {
        $resolved = trim($env);
        return $resolved;
    }

    $resolved = __DIR__ . '/../data/app.db';
    return $resolved;
}

if (!defined('DB_FILE')) {
    define('DB_FILE', db_file());
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $dbFile = db_file();
    if (!is_dir(dirname($dbFile))) mkdir(dirname($dbFile), 0775, true);

    $created = !file_exists($dbFile);
    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA synchronous = NORMAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    // Several maintenance scripts may run at the same time; wait instead of
    // failing with "database is locked".
    $pdo->exec('PRAGMA busy_timeout = 20000');

    db_ensure_schema($pdo);
    // This build is SQLite-only: there is no JSON mirror to import or re-sync.
    return $pdo;
}

function db_ensure_schema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS professors (
        id INTEGER PRIMARY KEY,
        university TEXT NOT NULL DEFAULT \'\',
        professor TEXT NOT NULL DEFAULT \'\',
        position TEXT NOT NULL DEFAULT \'\',
        research TEXT NOT NULL DEFAULT \'\',
        email TEXT,
        email_unverified INTEGER NOT NULL DEFAULT 0,
        sent INTEGER NOT NULL DEFAULT 0,
        followup_sent INTEGER NOT NULL DEFAULT 0,
        rejected INTEGER NOT NULL DEFAULT 0,
        accepted INTEGER NOT NULL DEFAULT 0,
        error TEXT,
        sent_at TEXT,
        followup_at TEXT,
        country TEXT,
        profile TEXT,
        source TEXT,
        status TEXT,
        extra TEXT NOT NULL DEFAULT \'{}\'
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_professors_uni ON professors(university)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_professors_sent ON professors(sent)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_professors_email ON professors(email)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_professors_accepted ON professors(accepted)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_professors_rejected ON professors(rejected)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_professors_followup ON professors(followup_sent)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_professors_sent_at ON professors(sent_at)');

    $pdo->exec('CREATE TABLE IF NOT EXISTS kv (
        key TEXT PRIMARY KEY,
        value TEXT NOT NULL,
        updated_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
    )');
}

function db_count_professors(PDO $pdo = null): int
{
    $pdo = $pdo ?? db();
    $v = $pdo->query('SELECT COUNT(*) AS c FROM professors')->fetch();
    return (int) ($v['c'] ?? 0);
}

/** Keys shared between professors and the kv tables handling them. */
function db_kv_json_load(PDO $pdo, string $key)
{
    $stmt = $pdo->prepare('SELECT value FROM kv WHERE key = ?');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    if (!$row || $row['value'] === '') return null;
    $decoded = json_decode((string) $row['value'], true);
    return $decoded === null && $row['value'] !== 'null' ? null : $decoded;
}

/**
 * If the legacy professors.json was modified externally (mining scripts calling
 * file_get_contents/file_put_contents directly), re-import it so the SQLite
 * store stays authoritative for the web app.
 */
function db_sync_from_json_if_changed(PDO $pdo): void
{
    // Intentionally a no-op. This build has no professors.json mirror;
    // SQLite is the single canonical store for all professor records.
}

function db_kv_json_save(PDO $pdo, string $key, $value): void
{
    $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) $json = 'null';
    $stmt = $pdo->prepare('INSERT INTO kv(key, value, updated_at) VALUES(?, ?, datetime(\'now\'))
        ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at');
    $stmt->execute([$key, $json]);
}

/**
 * Shared upsert SQL for the professors table.
 * Never deletes existing rows: rows not in the input survive untouched.
 */
function db_professors_upsert_sql(): string
{
    return 'INSERT INTO professors(
        id, university, professor, position, research, email, email_unverified, sent, followup_sent,
        rejected, accepted, error, sent_at, followup_at, country, profile, source, status, extra
    ) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
    ON CONFLICT(id) DO UPDATE SET
        university=excluded.university, professor=excluded.professor, position=excluded.position,
        research=excluded.research, email=excluded.email,
        email_unverified=excluded.email_unverified,
        sent=excluded.sent, followup_sent=excluded.followup_sent,
        rejected=excluded.rejected, accepted=excluded.accepted,
        error=excluded.error, sent_at=excluded.sent_at, followup_at=excluded.followup_at,
        country=excluded.country, profile=excluded.profile,
        source=excluded.source, status=excluded.status, extra=excluded.extra';
}

/**
 * Reassign incoming rows whose id is already taken by a DIFFERENT email.
 * Concurrent stale snapshots race on (maxId+1); without this an incoming row
 * silently overwrites the record holding that id. Rows whose email matches
 * the existing record keep their id (normal update).
 */
function professors_reassign_conflicting_ids(array $profs, PDO $pdo): array
{
    $maxId = 0;
    $find = $pdo->prepare('SELECT id, LOWER(COALESCE(email, \'\')) AS e FROM professors WHERE id = ?');
    $row = $pdo->query('SELECT IFNULL(MAX(id), 0) FROM professors')->fetch(\PDO::FETCH_NUM);
    $maxId = (int) ($row[0] ?? 0);
    $taken = []; // id => email (rows in this batch, incl. reassigned)
    foreach ($profs as $p) {
        if (is_array($p) && isset($p['id'])) $maxId = max($maxId, (int) $p['id']);
    }
    $out = [];
    foreach ($profs as $p) {
        if (!is_array($p) || !isset($p['id'])) { $out[] = $p; continue; }
        $id = (int) $p['id'];
        $email = strtolower(trim((string) ($p['email'] ?? '')));
        $conflict = isset($taken[$id])
            ? !($taken[$id] !== '' && $taken[$id] === $email)
            : false;
        if (!$conflict && $id > 0) {
            $find->execute([$id]);
            $r = $find->fetch(\PDO::FETCH_ASSOC);
            if ($r) {
                $existing = strtolower(trim((string) $r['e']));
                $conflict = !($existing !== '' && $existing === $email);
            }
        }
        if ($conflict) {
            ++$maxId;
            $id = $maxId;
            $p['id'] = (string) $id;
        }
        $taken[$id] = $email;
        $out[] = $p;
    }
    return $out;
}

function db_import_json(PDO $pdo): array
{
    $dir = dirname(db_file());
    $imported = 0;
    $prof = is_file($dir . '/professors.json') ? json_decode((string) file_get_contents($dir . '/professors.json'), true) : [];
    if (is_array($prof)) {
        // Upsert only — never wipe rows that are missing from this snapshot.
        $ins = $pdo->prepare(db_professors_upsert_sql());
        $known = array_flip([
            'id','university','professor','position','research','email','email_unverified','sent',
            'followup_sent','rejected','accepted','error','sent_at','followup_at','country',
            'profile','source','status',
        ]);
        $pdo->beginTransaction();
        foreach ($prof as $p) {
            if (!is_array($p)) continue;
            $id = $p['id'] ?? null;
            if ($id === null) continue;
            $extra = [];
            foreach ($p as $k => $v) if (!isset($known[$k])) $extra[$k] = $v;
            if (isset($extra['extra']) && is_string($extra['extra'])) {
                // A previously encoded extra blob — fold it back down instead of re-wrapping.
                $inner = json_decode($extra['extra'], true);
                $innerRaw = $extra['extra'];
                unset($extra['extra']);
                if (is_array($inner)) {
                    $extra = array_merge($inner, $extra);
                } elseif ($innerRaw !== '' && $innerRaw !== '{}' && $innerRaw !== '[]') {
                    $extra['extra_raw'] = $innerRaw;
                }
            }
            $ins->execute([
                (int) $id,
                (string) ($p['university'] ?? ''),
                (string) ($p['professor'] ?? ''),
                (string) ($p['position'] ?? ''),
                (string) ($p['research'] ?? ''),
                isset($p['email']) ? (string) $p['email'] : null,
                !empty($p['email_unverified']) ? 1 : 0,
                !empty($p['sent']) ? 1 : 0,
                !empty($p['followup_sent']) ? 1 : 0,
                !empty($p['rejected']) ? 1 : 0,
                !empty($p['accepted']) ? 1 : 0,
                isset($p['error']) ? (string) $p['error'] : null,
                isset($p['sent_at']) ? (string) $p['sent_at'] : null,
                isset($p['followup_at']) ? (string) $p['followup_at'] : null,
                isset($p['country']) ? (string) $p['country'] : null,
                isset($p['profile']) ? (string) $p['profile'] : null,
                isset($p['source']) ? (string) $p['source'] : null,
                isset($p['status']) ? (string) $p['status'] : null,
                json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            $imported++;
        }
        $pdo->commit();
    }

    foreach (['settings', 'university_coords', 'scholarships', 'admission_timelines'] as $key) {
        $file = is_file($dir . '/' . $key . '.json') ? json_decode((string) file_get_contents($dir . '/' . $key . '.json'), true) : null;
        if ($file !== null) db_kv_json_save($pdo, $key, $file);
    }
    if (is_file($dir . '/coord_overrides.php')) {
        $ov = include $dir . '/coord_overrides.php';
        if (is_array($ov)) db_kv_json_save($pdo, 'coord_overrides', $ov);
    }

    return ['professors' => $imported];
}

/** Inflate one professors row from SQL to the legacy array shape. */
function db_row_to_professor(array $row): array
{
    $extra = is_string($row['extra'] ?? null) ? (json_decode((string) $row['extra'], true) ?: []) : [];
    if (!is_array($extra)) $extra = [];
    $out = $extra;
    foreach (['university','professor','position','research','email','error','sent_at','followup_at','country','profile','source','status'] as $k) {
        if (isset($row[$k]) && $row[$k] !== null) $out[$k] = $row[$k];
    }
    $out['id'] = (string) ($row['id'] ?? '');
    $out['email_unverified'] = (bool) ((int) ($row['email_unverified'] ?? 0));
    $out['sent'] = (bool) ((int) ($row['sent'] ?? 0));
    $out['followup_sent'] = (bool) ((int) ($row['followup_sent'] ?? 0));
    $out['rejected'] = (bool) ((int) ($row['rejected'] ?? 0));
    $out['accepted'] = (bool) ((int) ($row['accepted'] ?? 0));
    return $out;
}

/** Save a list of professor arrays back to SQLite (transactional, never deletes existing rows). */
function db_professors_save(array $profs): void
{
    $pdo = db();
    $pdo->beginTransaction();
    // Resolve id conflicts with existing rows before writing (see
    // professors_reassign_conflicting_ids). Reassigned ids return via the
    // dir_save_professors path so callers can sync both stores.
    $profs = professors_reassign_conflicting_ids($profs, $pdo);
    // Upsert only — never delete rows that are absent from this snapshot.
    $ins = $pdo->prepare(db_professors_upsert_sql());
    $known = array_flip([
        'id','university','professor','position','research','email','email_unverified','sent',
        'followup_sent','rejected','accepted','error','sent_at','followup_at','country',
        'profile','source','status',
    ]);
    foreach ($profs as $p) {
        if (!is_array($p) || !isset($p['id'])) continue;
        $extra = [];
        foreach ($p as $k => $v) if (!isset($known[$k])) $extra[$k] = $v;
        if (isset($extra['extra']) && is_string($extra['extra'])) {
            // A previously encoded extra blob — fold it back down instead of re-wrapping.
            $inner = json_decode($extra['extra'], true);
            $innerRaw = $extra['extra'];
            unset($extra['extra']);
            if (is_array($inner)) {
                $extra = array_merge($inner, $extra);
            } elseif ($innerRaw !== '' && $innerRaw !== '{}' && $innerRaw !== '[]') {
                $extra['extra_raw'] = $innerRaw;
            }
        }
        $ins->execute([
            (int) $p['id'],
            (string) ($p['university'] ?? ''),
            (string) ($p['professor'] ?? ''),
            (string) ($p['position'] ?? ''),
            (string) ($p['research'] ?? ''),
            isset($p['email']) ? (string) $p['email'] : null,
            !empty($p['email_unverified']) ? 1 : 0,
            !empty($p['sent']) ? 1 : 0,
            !empty($p['followup_sent']) ? 1 : 0,
            !empty($p['rejected']) ? 1 : 0,
            !empty($p['accepted']) ? 1 : 0,
            isset($p['error']) ? (string) $p['error'] : null,
            isset($p['sent_at']) ? (string) $p['sent_at'] : null,
            isset($p['followup_at']) ? (string) $p['followup_at'] : null,
            isset($p['country']) ? (string) $p['country'] : null,
            isset($p['profile']) ? (string) $p['profile'] : null,
            isset($p['source']) ? (string) $p['source'] : null,
            isset($p['status']) ? (string) $p['status'] : null,
            json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }
    $pdo->commit();
}

/**
 * Patch a single professor row without rewriting the whole dataset.
 * Used by the email send/follow-up endpoints: a full db_professors_save()
 * upserts every row (~440k) on every send, which is far too slow and keeps
 * colliding with the background JSON/SQLite rebuild scripts (database locked).
 */
function db_professor_patch(string $id, array $patch): bool
{
    $pdo = db();
    $q = $pdo->prepare('SELECT * FROM professors WHERE id = ?');
    $q->execute([(int) $id]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;
    $p = db_row_to_professor($row);
    $data = [array_merge($p, $patch)];
    // Parallel rebuild agents may briefly hold the write lock. Retry briefly
    // instead of failing the whole send request; roll back any half-open
    // transaction before retrying so the next attempt can start cleanly.
    for ($attempt = 0; $attempt < 6; $attempt++) {
        try {
            db_professors_save($data);
            return true;
        } catch (Throwable $e) {
            try { if ($pdo->inTransaction()) $pdo->rollBack(); } catch (Throwable $ignored) {}
            if ($attempt === 5) {
                error_log('db_professor_patch failed after retries: ' . $e->getMessage());
                return false;
            }
            usleep(300000 * ($attempt + 1));
        }
    }
    return false;
}

/** Load all professors from SQLite as legacy-shaped arrays. */
function db_professors_load(): array
{
    $pdo = db();
    $out = [];
    // Stream rows one by one instead of fetchall'ing the whole table.
    foreach ($pdo->query('SELECT * FROM professors ORDER BY id') as $row) {
        $out[] = db_row_to_professor($row);
    }
    return $out;
}

function db_kv_load(string $key, $fallback = null)
{
    return db_kv_json_load(db(), $key) ?? $fallback;
}

function db_kv_save(string $key, $value): void
{
    db_kv_json_save(db(), $key, $value);
}

