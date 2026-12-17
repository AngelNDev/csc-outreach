<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Shared, cached backend logic for the outreach directory.
 *
 * Extracted from index.php / api.php so the dashboard render and the AJAX
 * card endpoints run through one data pipeline, and so hot loops do not
 * re-read or re-parse the dataset on every action.
 */

const DIR_PAGE_SIZE = 48;

function &dir_professors(): array
{
    static $cached = null;
    if ($cached === null) {
        $cached = db_professors_load();
        $GLOBALS['DIR_SNAPSHOT_BUILT'] = true;
    }
    return $cached;
}

/** Access the full snapshot only when it has already been built for this request. */
function &dir_professors_cached(): array
{
    if (empty($GLOBALS['DIR_SNAPSHOT_BUILT'])) {
        $empty = [];
        return $empty;
    }
    return dir_professors();
}

/* ------------------------------------------------------------------ *
 * SQL fast paths.
 *
 * The dataset holds ~470k records. Loading every row into PHP arrays costs
 * roughly 700 MB and several seconds on every request. All read-heavy
 * endpoints therefore use the queries below and only inflate the 48 rows
 * that are actually rendered into the legacy array shape.
 * ------------------------------------------------------------------ */

/** Status-tab condition in SQL, equivalent to dir_filtered(). */
function dir_status_where(string $filter): string
{
    switch ($filter) {
        case 'unsent':   return '(sent = 0 AND rejected = 0 AND accepted = 0)';
        case 'sent':     return '(sent = 1 AND accepted = 0)';
        case 'followup': return '(sent = 1 AND followup_sent = 0 AND rejected = 0 AND accepted = 0)';
        case 'error':    return "(error IS NOT NULL AND error <> '' AND rejected = 0 AND accepted = 0)";
        case 'accepted': return '(accepted = 1)';
        default:         return '';
    }
}

/** Distinct university names, computed once per request. */
function dir_uni_names(): array
{
    static $names = null;
    if ($names === null) {
        $names = db()->query('SELECT DISTINCT university FROM professors WHERE university IS NOT NULL')
                     ->fetchAll(PDO::FETCH_COLUMN);
    }
    return $names;
}

/** Small temporary table used to pass a PHP-computed name set into SQLite. */
function dir_temp_uni_table(string $table, array $names): void
{
    $pdo = db();
    $pdo->exec("CREATE TEMP TABLE IF NOT EXISTS $table (name TEXT PRIMARY KEY)");
    $pdo->exec("DELETE FROM $table");
    $ins = $pdo->prepare("INSERT OR IGNORE INTO $table (name) VALUES (?)");
    foreach ($names as $n) $ins->execute([(string) $n]);
}

/** Escape user input so LIKE treats %, _ and \ literally, as stripos() did. */
function dir_like_param(string $search): string
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], strtolower($search)) . '%';
}

/**
 * Build the WHERE clause shared by the card, target and count queries.
 * Returns [array of conditions, array of named bind parameters].
 */
function dir_scope_where(string $filter, string $search, string $uniFilter, string $region, string $country): array
{
    $where = [];
    $params = [];

    $status = dir_status_where($filter);
    if ($status !== '') $where[] = $status;
    if ($uniFilter !== '') {
        $where[] = 'university = :uni';
        $params[':uni'] = $uniFilter;
    }

    $region = strtolower(trim($region));
    $country = strtolower(trim($country));
    if (($region !== '' && $region !== 'all') || ($country !== '' && $country !== 'all')) {
        $names = [];
        foreach (dir_uni_names() as $u) {
            $c = strtolower((string) (university_info((string) $u)['country'] ?? ''));
            if ($country !== '' && $country !== 'all') {
                if ($c === $country) $names[] = $u;
            } elseif (dir_matches_map_region($c, $region)) {
                $names[] = $u;
            }
        }
        dir_temp_uni_table('dir_geo_scope', $names);
        $where[] = 'university IN (SELECT name FROM dir_geo_scope)';
    }

    if ($search !== '') {
        $q = dir_like_param($search);
        $where[] = "(LOWER(COALESCE(professor,'')) LIKE :q ESCAPE '\\'
            OR LOWER(COALESCE(university,'')) LIKE :q ESCAPE '\\'
            OR LOWER(COALESCE(email,'')) LIKE :q ESCAPE '\\'
            OR LOWER(COALESCE(research,'')) LIKE :q ESCAPE '\\'
            OR university IN (SELECT name FROM dir_sch_scope))";
        $params[':q'] = $q;
        $sq = strtolower($search);
        $schNames = [];
        foreach (dir_uni_names() as $u) {
            $sch = scholarship_for_university((string) $u);
            if ($sch && stripos((string) ($sch['name'] ?? ''), $sq) !== false) $schNames[] = $u;
        }
        dir_temp_uni_table('dir_sch_scope', $schNames);
    }

    return [$where, $params];
}

/** SQL equivalent of dir_sort(). Ties keep id order (PHP 8 sort is stable). */
function dir_sort_sql(string $sort): string
{
    $name = "LOWER(COALESCE(professor, ''))";
    $rank = "CASE WHEN rejected = 1 THEN 5 WHEN accepted = 1 THEN 4
        WHEN sent = 1 AND followup_sent = 1 THEN 3 WHEN sent = 1 THEN 2
        WHEN error IS NOT NULL AND error <> '' THEN 1 ELSE 0 END";
    switch ($sort) {
        case 'name-desc': return "$name DESC, id ASC";
        case 'uni':       return "LOWER(COALESCE(university, '')) ASC, $name ASC, id ASC";
        case 'status':    return "$rank ASC, $name ASC, id ASC";
        default:          return 'id ASC';
    }
}

/** One filtered, sorted page of professors; $total receives the full match count. */
function dir_query_page(string $filter, string $search, string $uniFilter, string $region, string $country,
                        string $sort, int $offset, int $limit, ?int &$total): array
{
    $pdo = db();
    [$where, $params] = dir_scope_where($filter, $search, $uniFilter, $region, $country);
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    $count = $pdo->prepare('SELECT COUNT(*) FROM professors' . $w);
    foreach ($params as $k => $v) $count->bindValue($k, $v);
    $count->execute();
    $total = (int) $count->fetchColumn();

    $stmt = $pdo->prepare('SELECT * FROM professors' . $w . ' ORDER BY ' . dir_sort_sql($sort)
        . ' LIMIT :lim OFFSET :off');
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->bindValue(':lim', max(0, $limit), PDO::PARAM_INT);
    $stmt->bindValue(':off', max(0, $offset), PDO::PARAM_INT);
    $stmt->execute();

    $out = [];
    foreach ($stmt as $row) $out[] = db_row_to_professor($row);
    return $out;
}

/** All tab/action counts for a scope in a single pass over the table. */
function dir_counts_scope(string $filter, string $search, string $uniFilter, string $region, string $country): array
{
    $pdo = db();
    [$where, $params] = dir_scope_where($filter, $search, $uniFilter, $region, $country);
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $sql = "SELECT COUNT(*) AS c,
        SUM(CASE WHEN sent = 0 AND rejected = 0 AND accepted = 0 THEN 1 ELSE 0 END) AS unsent,
        SUM(CASE WHEN sent = 1 AND accepted = 0 THEN 1 ELSE 0 END) AS sent,
        SUM(CASE WHEN sent = 1 AND followup_sent = 0 AND rejected = 0 AND accepted = 0 THEN 1 ELSE 0 END) AS fup,
        SUM(CASE WHEN error IS NOT NULL AND error <> '' AND rejected = 0 AND accepted = 0 THEN 1 ELSE 0 END) AS err,
        SUM(CASE WHEN accepted = 1 THEN 1 ELSE 0 END) AS acc,
        SUM(CASE WHEN sent = 0 AND rejected = 0 AND accepted = 0 AND email IS NOT NULL AND email <> '' THEN 1 ELSE 0 END) AS send_targets,
        SUM(CASE WHEN sent = 1 AND followup_sent = 0 AND rejected = 0 AND accepted = 0 AND email IS NOT NULL AND email <> '' THEN 1 ELSE 0 END) AS fup_targets
        FROM professors" . $w;
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->execute();
    $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    return [
        'all'           => (int) ($r['c'] ?? 0),
        'unsent'        => (int) ($r['unsent'] ?? 0),
        'sent'          => (int) ($r['sent'] ?? 0),
        'fup'           => (int) ($r['fup'] ?? 0),
        'error'         => (int) ($r['err'] ?? 0),
        'accepted'      => (int) ($r['acc'] ?? 0),
        'send'          => (int) ($r['send_targets'] ?? 0),
        'send_followup' => (int) ($r['fup_targets'] ?? 0),
    ];
}

/** Target id/name pairs for the bulk "send" actions. */
function dir_targets_sql(string $kind, string $search, string $uniFilter, string $region, string $country): array
{
    [$where, $params] = dir_scope_where('all', $search, $uniFilter, $region, $country);
    $where[] = $kind === 'send_followup'
        ? '(sent = 1 AND followup_sent = 0 AND rejected = 0 AND accepted = 0)'
        : '(sent = 0 AND rejected = 0 AND accepted = 0)';
    $where[] = "email IS NOT NULL AND email <> ''";
    $stmt = db()->prepare('SELECT id, professor FROM professors WHERE ' . implode(' AND ', $where) . ' ORDER BY id');
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->execute();
    $out = [];
    foreach ($stmt as $r) {
        $out[] = ['id' => (string) $r['id'], 'name' => (string) $r['professor']];
    }
    return $out;
}

/** Dashboard statistics, equivalent to dir_stats(), computed inside SQLite. */
function dir_stats_sql(): array
{
    $today = quota_day();
    $stmt = db()->prepare("SELECT university,
        COUNT(*) AS c,
        SUM(CASE WHEN sent = 1 THEN 1 ELSE 0 END) AS sent_any,
        SUM(CASE WHEN sent = 1 AND accepted = 0 THEN 1 ELSE 0 END) AS sent_count,
        SUM(CASE WHEN sent = 1 AND accepted = 0 AND substr(COALESCE(sent_at, ''), 1, 10) = :today THEN 1 ELSE 0 END) AS sent_today,
        SUM(CASE WHEN accepted = 1 THEN 1 ELSE 0 END) AS acc,
        SUM(CASE WHEN sent = 0 AND accepted = 0 AND rejected = 0 THEN 1 ELSE 0 END) AS unsent,
        SUM(CASE WHEN sent = 1 AND followup_sent = 0 AND accepted = 0 AND rejected = 0 THEN 1 ELSE 0 END) AS fup,
        SUM(CASE WHEN error IS NOT NULL AND error <> '' AND accepted = 0 AND rejected = 0 THEN 1 ELSE 0 END) AS err
        FROM professors GROUP BY university");
    $stmt->execute([':today' => $today]);

    $total = $sentCount = $sentTodayCount = $unsentCount = $fupCount = $errorCount = $accCount = 0;
    $universities = [];
    $uniStats = [];
    foreach ($stmt as $r) {
        $u = $r['university'] === null ? 'Unknown' : (string) $r['university'];
        $c = (int) $r['c'];
        $sentAny = (int) $r['sent_any'];
        $acc = (int) $r['acc'];
        $total += $c;
        $sentCount += (int) $r['sent_count'];
        $sentTodayCount += (int) $r['sent_today'];
        $unsentCount += (int) $r['unsent'];
        $fupCount += (int) $r['fup'];
        $errorCount += (int) $r['err'];
        $accCount += $acc;
        if (!isset($universities[$u])) {
            $universities[$u] = ['name' => $u, 'total' => 0, 'sent' => 0];
            $uniStats[$u] = ['total' => 0, 'sent' => 0, 'acc' => 0];
        }
        $universities[$u]['total'] += $c;
        $universities[$u]['sent'] += $sentAny;
        $uniStats[$u]['total'] += $c;
        $uniStats[$u]['sent'] += $sentAny;
        $uniStats[$u]['acc'] += $acc;
    }
    uksort($universities, 'strcmp');

    return [
        'total' => $total,
        'sentCount' => $sentCount,
        'sentTodayCount' => $sentTodayCount,
        'unsentCount' => $unsentCount,
        'fupCount' => $fupCount,
        'errorCount' => $errorCount,
        'accCount' => $accCount,
        'quotaLeft' => max(0, EMAIL_QUOTA - $sentTodayCount),
        'pct' => $total > 0 ? (int) round($sentCount / $total * 100) : 0,
        'universities' => $universities,
        'uniStats' => $uniStats,
    ];
}

function dir_save_professors(array $d): void
{
    // Resolve id conflicts with the LIVE store before any write so the same
    // (possibly stale) snapshot can never silently clobber another record.
    try {
        $d = professors_reassign_conflicting_ids($d, db());
    } catch (Throwable $e) {
        error_log('dir_save_professors: id reassignment failed: ' . $e->getMessage());
    }
    db_professors_save($d);
    dir_mirror_save($d);
}

/** No JSON mirror in this build: SQLite is the only professor store. */
function dir_mirror_save(array $d): void
{
    // Kept as a no-op so existing call sites remain valid.
}

/** Look up a single record straight from SQLite (no full-dataset load). */
function dir_find(string $id): ?array
{
    if ($id === '' || !ctype_digit($id)) return null;
    $q = db()->prepare('SELECT * FROM professors WHERE id = ?');
    $q->execute([(int) $id]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    return $row ? db_row_to_professor($row) : null;
}

function dir_update(string $id, array $u): bool
{
    $p = dir_find($id);
    if ($p === null) return false;
    // Patch only this row in SQLite. A full dir_save_professors() here
    // upserts every professor (~440k rows) on every single email send,
    // which takes tens of seconds and triggers "database is locked"
    // and 60s browser timeouts.
    if (!db_professor_patch($id, $u)) return false;
    // Keep the in-memory snapshot in sync when it has already been built.
    foreach (dir_professors_cached() as &$cached) {
        if ((string) ($cached['id'] ?? '') === $id) {
            $cached = array_merge($cached, $u);
            break;
        }
    }
    unset($cached);
    return true;
}

/**
 * The current quota day (YYYY-MM-DD) in the app timezone.
 *
 * Every daily counter (quota, "sent today") must use this single source so
 * the counter rolls over exactly when the operator's local day changes.
 */
function quota_day(): string
{
    return date('Y-m-d');
}

function count_sent_today(): int
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM professors
        WHERE sent = 1 AND accepted = 0
          AND substr(COALESCE(sent_at, ''), 1, 10) = ?");
    $stmt->execute([quota_day()]);
    return (int) $stmt->fetchColumn();
}

function quota_status(): array
{
    $used = count_sent_today();
    return [
        'day'      => quota_day(),
        'timezone' => defined('APP_TIMEZONE') ? APP_TIMEZONE : date_default_timezone_get(),
        'used'     => $used,
        'limit'    => EMAIL_QUOTA,
        'left'     => max(0, EMAIL_QUOTA - $used),
    ];
}

/**
 * Clear the send marks of the current quota day so those professors can be
 * emailed again and the daily counter returns to zero. Records from previous
 * days keep their sent state (they were really contacted).
 */
function reset_quota_day(): array
{
    $day = quota_day();
    // One bulk UPDATE instead of one upsert per professor (the old loop took
    // minutes and repeatedly hit "database is locked").
    $stmt = db()->prepare("UPDATE professors SET sent = 0, sent_at = '', error = NULL
        WHERE sent = 1 AND sent_at LIKE ?");
    $stmt->execute([$day . '%']);
    $cleared = $stmt->rowCount();

    // Keep an already-built in-memory snapshot in sync for this request.
    foreach (dir_professors_cached() as &$p) {
        if (!empty($p['sent']) && !empty($p['sent_at'])
            && substr((string) $p['sent_at'], 0, 10) === $day) {
            $p['sent'] = false;
            $p['sent_at'] = '';
            $p['error'] = null;
        }
    }
    unset($p);

    $status = quota_status();
    $status['cleared'] = $cleared;
    return $status;
}

function dir_stats(array $professors): array
{
    $today = quota_day();
    $total = count($professors);
    $sentCount = 0;
    $sentTodayCount = 0;
    $unsentCount = 0;
    $fupCount = 0;
    $errorCount = 0;
    $accCount = 0;

    $universities = [];
    $uniStats = [];

    foreach ($professors as $p) {
        $u = (string) ($p['university'] ?? 'Unknown');
        $isSent = !empty($p['sent']);
        $isAcc = !empty($p['accepted']);
        $isRej = !empty($p['rejected']);
        $isErr = !empty($p['error']) && !$isAcc && !$isRej;
        $isFup = !empty($p['followup_sent']);
        $isClosed = $isAcc || $isRej;

        if (!isset($universities[$u])) {
            $universities[$u] = ['name' => $u, 'total' => 0, 'sent' => 0];
            $uniStats[$u] = ['total' => 0, 'sent' => 0, 'acc' => 0];
        }
        $universities[$u]['total']++;
        $uniStats[$u]['total']++;

        if ($isSent) {
            $universities[$u]['sent']++;
            $uniStats[$u]['sent']++;
            if (!$isAcc) {
                $sentCount++;
                if (!empty($p['sent_at']) && substr((string) $p['sent_at'], 0, 10) === $today) {
                    $sentTodayCount++;
                }
            }
        }
        if ($isAcc) $accCount++;
        if ($isAcc) $uniStats[$u]['acc']++;
        if (!$isSent && !$isClosed) $unsentCount++;
        if ($isSent && !$isFup && !$isClosed) $fupCount++;
        if ($isErr) $errorCount++;
    }
    uksort($universities, 'strcmp');

    $quotaLeft = max(0, EMAIL_QUOTA - $sentTodayCount);
    $pct = $total > 0 ? (int) round($sentCount / $total * 100) : 0;

    return [
        'total' => $total,
        'sentCount' => $sentCount,
        'sentTodayCount' => $sentTodayCount,
        'unsentCount' => $unsentCount,
        'fupCount' => $fupCount,
        'errorCount' => $errorCount,
        'accCount' => $accCount,
        'quotaLeft' => $quotaLeft,
        'pct' => $pct,
        'universities' => $universities,
        'uniStats' => $uniStats,
    ];
}

function dir_filtered(array $professors, string $filter, string $search, string $uniFilter): array
{
    $closed = fn(array $p) => !empty($p['rejected']) || !empty($p['accepted']);
    $list = $professors;
    if ($uniFilter !== '') {
        $list = array_filter($list, fn($p) => (string) ($p['university'] ?? '') === $uniFilter);
    }
    if ($search !== '') {
        $sq = strtolower($search);
        $list = array_filter($list, function ($p) use ($sq) {
            if (stripos((string) ($p['professor'] ?? ''), $sq) !== false) return true;
            if (stripos((string) ($p['university'] ?? ''), $sq) !== false) return true;
            if (stripos((string) ($p['email'] ?? ''), $sq) !== false) return true;
            if (stripos((string) ($p['research'] ?? ''), $sq) !== false) return true;
            $sch = scholarship_for_university((string) ($p['university'] ?? ''));
            return (bool) $sch && stripos((string) $sch['name'], $sq) !== false;
        });
    }
    switch ($filter) {
        case 'unsent':
            $list = array_filter($list, fn($p) => empty($p['sent']) && !$closed($p));
            break;
        case 'sent':
            $list = array_filter($list, fn($p) => !empty($p['sent']) && empty($p['accepted']));
            break;
        case 'followup':
            $list = array_filter($list, fn($p) => !empty($p['sent']) && empty($p['followup_sent']) && !$closed($p));
            break;
        case 'error':
            $list = array_filter($list, fn($p) => !empty($p['error']) && !$closed($p));
            break;
        case 'accepted':
            $list = array_filter($list, fn($p) => !empty($p['accepted']));
            break;
    }
    return array_values($list);
}

function dir_map_regions(): array
{
    static $r = null;
    if ($r === null) {
        $r = [
            'europe' => array_flip(['albania','andorra','austria','belarus','belgium','bosnia and herzegovina','bulgaria','croatia','cyprus','czechia','denmark','estonia','finland','france','germany','greece','hungary','iceland','ireland','italy','kosovo','latvia','liechtenstein','lithuania','luxembourg','malta','moldova','monaco','montenegro','netherlands','north macedonia','norway','poland','portugal','romania','san marino','serbia','slovakia','slovenia','spain','sweden','switzerland','ukraine','united kingdom','vatican city','turkey']),
            'russia' => array_flip(['russia']),
            'central-asia' => array_flip(['kazakhstan','kyrgyzstan','tajikistan','turkmenistan','uzbekistan']),
            'asia' => array_flip(['afghanistan','armenia','azerbaijan','bahrain','bangladesh','bhutan','brunei','cambodia','china','georgia','hong kong','india','indonesia','iran','iraq','israel','japan','jordan','kuwait','laos','lebanon','macau','malaysia','maldives','mongolia','myanmar','nepal','north korea','oman','pakistan','palestine','philippines','qatar','saudi arabia','singapore','south korea','sri lanka','syria','taiwan','thailand','timor-leste','turkey','united arab emirates','vietnam','yemen']),
        ];
    }
    return $r;
}

function dir_matches_map_region(string $country, string $region): bool
{
    $value = strtolower(trim($country));
    if ($region === '' || $region === 'all') return true;
    if ($region === 'china') return $value === 'china';
    if ($region === 'us') return $value === 'united states';
    $regions = dir_map_regions();
    return isset($regions[$region][$value]);
}

/**
 * Best-matching map region id for a country (for data-region attributes on
 * sidebar university rows). Returns '' when unknown.
 */
function dir_region_for_country(string $country): string
{
    static $reverse = null;
    if ($reverse === null) {
        $reverse = [];
        foreach (dir_map_regions() as $region => $members) {
            foreach (array_keys($members) as $c) {
                if (!isset($reverse[$c])) $reverse[$c] = $region;
            }
        }
    }
    return $reverse[strtolower(trim($country))] ?? '';
}

function dir_filter_map(array $professors, string $region, string $countryFilter): array
{
    $region = strtolower(trim($region));
    $countryFilter = strtolower(trim($countryFilter));
    if (($region === '' || $region === 'all') && ($countryFilter === '' || $countryFilter === 'all')) return $professors;
    $out = [];
    foreach ($professors as $p) {
        $c = strtolower((string) (university_info((string) ($p['university'] ?? ''))['country'] ?? ''));
        if ($countryFilter !== '' && $countryFilter !== 'all') {
            if ($c !== $countryFilter) continue;
        } elseif (!dir_matches_map_region($c, $region)) {
            continue;
        }
        $out[] = $p;
    }
    return $out;
}

function dir_send_targets(array $professors, string $kind): array
{
    $closed = fn(array $p) => !empty($p['rejected']) || !empty($p['accepted']);
    $out = [];
    foreach ($professors as $p) {
        $isSent = !empty($p['sent']);
        $isFupSent = !empty($p['followup_sent']);
        $isClosed = (bool) $closed($p);
        if ($kind === 'send_followup') {
            if (!$isSent || $isFupSent || $isClosed || empty($p['email'])) continue;
        } else {
            if ($isSent || $isClosed || empty($p['email'])) continue;
        }
        $out[] = ['id' => (string) ($p['id'] ?? ''), 'name' => (string) ($p['professor'] ?? '')];
    }
    return $out;
}

function dir_state_of(array $p): array
{
    $isSent = !empty($p['sent']);
    $isFup = !empty($p['followup_sent']);
    $isAcc = !empty($p['accepted']);
    $isErr = !empty($p['error']) && !$isAcc && empty($p['rejected']);
    $isRej = !empty($p['rejected']);

    if ($isRej) { $state = 'rejected'; $bcls = 'bdg-r'; $btxt = 'Rejected'; }
    elseif ($isAcc) { $state = 'accepted'; $bcls = 'bdg-a'; $btxt = 'Accepted'; }
    elseif ($isSent && $isFup) { $state = 'followup'; $bcls = 'bdg-f'; $btxt = 'Follow-up sent'; }
    elseif ($isSent) { $state = 'sent'; $bcls = 'bdg-s'; $btxt = 'Sent'; }
    elseif ($isErr) { $state = 'error'; $bcls = 'bdg-e'; $btxt = 'Error'; }
    else { $state = 'pending'; $bcls = 'bdg-p'; $btxt = 'Pending'; }

    return [
        'state' => $state,
        'bcls' => $bcls,
        'btxt' => $btxt,
        'isSent' => $isSent,
        'isFup' => $isFup,
        'isAcc' => $isAcc,
        'isErr' => $isErr,
        'isRej' => $isRej,
        'canFup' => $isSent && !$isFup && !$isRej && !$isAcc,
        'hasMail' => !empty($p['email']),
    ];
}

function dir_sort(array $list, string $sort): array
{
    if ($sort === '') return $list;
    $stateRank = ['pending' => 0, 'error' => 1, 'sent' => 2, 'followup' => 3, 'accepted' => 4, 'rejected' => 5];
    // Decorate-sort-undecorate: the derived keys are computed once per record
    // instead of on every comparison. With tens of thousands of rows the
    // per-comparison recomputation dominated page render time.
    $keys = [];
    foreach ($list as $i => $row) {
        $state = dir_state_of($row)['state'];
        $keys[$i] = [
            'name' => strtolower((string) ($row['professor'] ?? '')),
            'uni'  => strtolower((string) ($row['university'] ?? '')),
            'rank' => $stateRank[$state] ?? 0,
        ];
    }
    $cmp = function (int $ia, int $ib) use ($sort, $keys): int {
        $a = $keys[$ia];
        $b = $keys[$ib];
        switch ($sort) {
            case 'name-desc':
                return strcmp($b['name'], $a['name']);
            case 'uni':
                return strcmp($a['uni'], $b['uni']) ?: strcmp($a['name'], $b['name']);
            case 'status':
                return ($a['rank'] - $b['rank']) ?: strcmp($a['name'], $b['name']);
        }
        return strcmp($a['name'], $b['name']);
    };
    $idx = array_keys($list);
    usort($idx, $cmp);
    $out = [];
    foreach ($idx as $i) $out[] = $list[$i];
    return $out;
}

function dir_initials(string $n): string
{
    $out = '';
    foreach (preg_split('/\s+/', trim($n)) as $w) {
        if ($w === '') continue;
        $out .= substr($w, 0, 1);
        if (strlen($out) >= 2) break;
    }
    return strtoupper($out);
}

function dir_pinnable_unis(): array
{
    static $lookup = null;
    if ($lookup === null) {
        $lookup = [];
        $data = db_kv_load('university_coords');
        if (is_array($data)) {
            $byName = is_array($data['byName'] ?? null) ? $data['byName'] : [];
            // canonical names that have valid coordinates
            $coordCanon = [];
            $groups = is_array($data['groups'] ?? null) ? $data['groups'] : [];
            foreach ($groups as $g) {
                if (!is_array($g)) continue;
                if ($g['lat'] === null || $g['lon'] === null) continue;
                $coordCanon[(string) ($g['canonical'] ?? '')] = true;
            }
            // map every raw name (and its canonical) to pinnable if its canonical has coords
            foreach ($byName as $raw => $canon) {
                if (isset($coordCanon[(string) $canon])) $lookup[(string) $raw] = true;
            }
            // raw names that are themselves canonicals with coords
            foreach (array_keys($coordCanon) as $canon) {
                $lookup[$canon] = true;
            }
        }
    }
    return $lookup;
}

function dir_cards_html(array $list, int $limit, array $pinnable): string
{
    $av = ['#13604e', '#cf5c1c', '#5d54c9', '#0f7383', '#b8770f', '#b23a36', '#2f6b8f', '#7a4f9e'];
    $out = '';
    foreach ($list as $i => $p) {
        $c = dir_state_of($p);
        $isSent = (bool) $c['isSent'];
        $isFup = (bool) $c['isFup'];
        $isAcc = (bool) $c['isAcc'];
        $isErr = (bool) $c['isErr'];
        $isRej = (bool) $c['isRej'];
        $hasMail = (bool) $c['hasMail'];
        $state = (string) $c['state'];
        $bcls = (string) $c['bcls'];
        $btxt = (string) $c['btxt'];
        $canFup = (bool) $c['canFup'];

        $pid = htmlspecialchars((string) ($p['id'] ?? ''));
        $pname = htmlspecialchars((string) ($p['professor'] ?? ''));
        $pos = htmlspecialchars((string) ($p['position'] ?? ''));
        $email = (string) ($p['email'] ?? '');
        $uni = htmlspecialchars((string) ($p['university'] ?? ''));
        $uniRaw = (string) ($p['university'] ?? '');
        $research = (string) ($p['research'] ?? '');
        $sch = scholarship_for_university($uniRaw);
        $schName = (string) ($sch['name'] ?? '');
        $schUrl = (string) ($sch['url'] ?? '');
        $schNote = (string) ($sch['note'] ?? '');
        $schLower = mb_strtolower($schName);

        if ($isRej) { $stateF = 'rejected'; $bclsF = 'bdg-r'; $btxtF = 'Rejected'; }
        elseif ($isAcc) { $stateF = 'accepted'; $bclsF = 'bdg-a'; $btxtF = 'Accepted'; }
        elseif ($isSent && $isFup) { $stateF = 'followup'; $bclsF = 'bdg-f'; $btxtF = 'Follow-up sent'; }
        elseif ($isSent) { $stateF = 'sent'; $bclsF = 'bdg-s'; $btxtF = 'Sent'; }
        elseif ($isErr) { $stateF = 'error'; $bclsF = 'bdg-e'; $btxtF = 'Error'; }
        else { $stateF = 'pending'; $bclsF = 'bdg-p'; $btxtF = 'Pending'; }

        $meta = 'No email sent yet';
        if ($isAcc) {
            $meta = 'Pre-admission received — no follow-up';
        } elseif ($isSent && !empty($p['sent_at'])) {
            $meta = 'Initial email sent ' . date('d M Y', strtotime((string) $p['sent_at']));
        } elseif (!$isSent && $isErr) {
            $meta = 'Last error: ' . mb_substr((string) $p['error'], 0, 70);
        }

        $metaSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
        if ($isAcc || ($isSent && !empty($p['sent_at']))) {
            $metaSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
        } elseif (!$isSent && $isErr) {
            $metaSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/></svg>';
        }

        $color = $av[abs(crc32(mb_strtolower(trim((string) ($p['professor'] ?? 'x'))))) % count($av)];

        $out .= '<article class="card card--visible"';
        $out .= ' data-id="' . $pid . '" data-name="' . $pname . '" data-state="' . $stateF . '"';
        $out .= ' data-uni="' . $uni . '" data-email="' . ($hasMail ? '1' : '0') . '"';
        $out .= ' data-email-addr="' . htmlspecialchars($email) . '"';
        $out .= ' data-position="' . $pos . '"';
        $out .= ' data-research="' . htmlspecialchars(mb_substr(preg_replace('/\s+/', ' ', trim((string)$research)), 0, 140)) . '"';
        $out .= ' data-scholarship="' . htmlspecialchars($schLower) . '">';
        $out .= '<header class="card-hd">';
        $out .= '<div class="ava" style="--c:' . $color . '">' . htmlspecialchars(dir_initials((string) ($p['professor'] ?? '?'))) . '</div>';
        $out .= '<div class="card-id">';
        $out .= '<h3 class="card-name">' . $pname . '</h3>';
        $out .= '<div class="card-pos">' . $pos . '</div>';
        $out .= '</div>';
        $out .= '<span class="bdg ' . $bclsF . '">' . $btxtF . '</span>';
        $out .= '</header>';
        $out .= '<div class="card-em-row">';
        if ($hasMail) {
            $out .= '<a class="card-em" href="mailto:' . htmlspecialchars($email) . '">' . htmlspecialchars($email) . '</a>';
            $out .= '<button class="mini" type="button" data-copy="' . htmlspecialchars($email) . '" title="Copy email" aria-label="Copy email">';
            $out .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
            $out .= '</button>';
        } else {
            $out .= '<span class="card-em card-em--none">No email address</span>';
        }
        $out .= '</div>';
        $out .= '<div class="card-u">';
        $out .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>';
        $out .= '<span>' . $uni . '</span>';
        if (isset($pinnable[$uniRaw])) {
            $out .= '<button class="mini mini-pin" type="button" data-uni-focus="' . $uni . '" title="Show on map" aria-label="Show on map">';
            $out .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>';
            $out .= '</button>';
            $out .= '<a class="mini mini-gm" href="https://www.google.com/maps/search/?api=1&query=' . urlencode($uniRaw) . '" target="_blank" rel="noopener" title="Open in Google Maps" aria-label="Open in Google Maps">';
            $out .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
            $out .= '</a>';
        }
        $out .= '</div>';
        $out .= '<div class="card-context">';
        if ($sch) {
            $schCat = (string) ($sch['region_category'] ?? '');
            $out .= '<div class="card-sch">';
            $out .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 3 2 8l10 5 10-5-10-5Z"/><path d="M6 10v5c0 2 3 4 6 4s6-2 6-4v-5"/></svg>';
            if ($schCat !== '') {
                // Regional-wise scholarship category label with a stable per-region style.
                $catLower = strtolower(trim($schCat));
                $regionMap = [
                    'europe' => 'europe',
                    'russia & eurasia' => 'russia-eurasia',
                    'east asia' => 'east-asia',
                    'southeast asia' => 'southeast-asia',
                    'south asia' => 'south-asia',
                    'central asia' => 'central-asia',
                    'middle east' => 'middle-east',
                    'china' => 'china',
                    'united states' => 'united-states',
                    'north america' => 'north-america',
                    'latin america' => 'latin-america',
                    'africa' => 'africa',
                    'oceania' => 'oceania',
                    'asia' => 'asia',
                    'other / global' => 'other-global',
                    'other' => 'other',
                ];
                $regionBase = $regionMap[$catLower] ?? (strpos($catLower, 'russia') !== false || strpos($catLower, 'eurasia') !== false ? 'russia-eurasia' : 'other-global');
                $catLabel = $schCat . ' Scholarship';
                $out .= '<span class="sch-cat sch-cat--' . htmlspecialchars($regionBase) . '" title="Regional scholarship category (regional-wise): ' . htmlspecialchars($catLabel) . '">' . htmlspecialchars($catLabel) . '</span>';
            }
            $out .= '<a href="' . htmlspecialchars($schUrl) . '" target="_blank" rel="noopener" title="' . htmlspecialchars($schNote) . '">' . htmlspecialchars($schName) . '</a>';
            $out .= '</div>';
        }
        if (trim($research) !== '') {
            $rshort = htmlspecialchars(mb_substr(preg_replace('/\s+/', ' ', trim((string)$research)), 0, 140));
            $out .= '<div class="card-research" title="' . $rshort . '">' . $rshort . (mb_strlen(trim((string)$research)) > 140 ? '…' : '') . '</div>';
            $out .= '<div class="card-tags">';
            foreach (array_slice(array_filter(array_map('trim', explode(',', $research))), 0, 5) as $tag) {
                $out .= '<span class="tag">' . htmlspecialchars($tag) . '</span>';
            }
            $out .= '</div>';
        }
        $out .= '<div class="card-meta">' . $metaSvg . '<span>' . htmlspecialchars(mb_substr($meta, 0, 80)) . '</span></div>';
        $out .= '</div>';
        $out .= '<div class="card-act" data-role="actions">';
        $out .= '<button class="btn btn-ghost btn-sm" data-act="preview"' . ($isAcc ? ' disabled' : '') . '>Preview</button>';
        $out .= '<button class="btn btn-primary btn-sm" data-act="send"' . ($isSent || !$hasMail || $isAcc || $isRej ? ' disabled' : '') . '>';
        $out .= $isSent ? 'Sent' : 'Send';
        $out .= '</button>';
        $out .= '<button class="btn btn-ghost btn-sm" data-act="previewFup"' . ($canFup ? '' : ' hidden') . '>';
        $out .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 6 6v4"/></svg>';
        $out .= 'Follow-up</button>';
        $out .= '<button class="btn btn-success btn-sm" data-act="sendFup"' . ($canFup && $hasMail ? '' : ' hidden') . '>Send follow-up</button>';
        $out .= '</div>';
        $out .= '</article>';
        if ($i + 1 >= $limit) { break; }
    }
    return $out;
}
