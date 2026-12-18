<?php
declare(strict_types=1);

// API endpoints must always emit pure JSON - never PHP warnings as HTML.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
ini_set('display_errors', '0');
ini_set('html_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

// Everything API-related goes through output buffering so a stray warning or
// fatal error can never corrupt the JSON body. out() discards the buffer.
ob_start();

register_shutdown_function(static function (): void {
    $err = error_get_last();
    if (!$err) { return; }
    $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (!in_array($err['type'] ?? 0, $fatal, true)) { return; }
    while (ob_get_level() > 0) { @ob_end_clean(); }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Server error']);
});

require_once __DIR__ . '/src/config.php';
require_once __DIR__ . '/src/mailer.php';
require_once __DIR__ . '/src/directory.php';
require_once __DIR__ . '/src/config.php';
require_once __DIR__ . '/src/mailer.php';
require_once __DIR__ . '/src/directory.php';
require_once __DIR__ . '/src/uni_images.php';
require_once __DIR__ . '/src/auth.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Public auth endpoint for the Flutter/mobile client.
if ($action === 'login') {
    $input = read_json_body();
    $username = (string) ($input['username'] ?? $_POST['username'] ?? '');
    $password = (string) ($input['password'] ?? $_POST['password'] ?? '');
    if (!auth_login($username, $password)) {
        out(['ok' => false, 'error' => 'Invalid username or password']);
    }
    $token = auth_issue_api_token();
    out(['ok' => true, 'user' => auth_user(), 'token' => $token['token'], 'expires_at' => $token['expires_at']]);
}

if ($action === 'logout') {
    auth_logout();
    out(['ok' => true]);
}

// Public healthcheck (used by hosting platforms). No sensitive data.
if ($action === 'health') {
    out(['ok' => true, 'status' => 'up']);
}

// Public lightweight stats for healthchecks/landing status (non-sensitive counts only).
if ($action === 'stats_public') {
    $pdo = db();
    $universities = (int) $pdo->query('SELECT COUNT(DISTINCT university) FROM professors')->fetchColumn();
    $professors = (int) $pdo->query('SELECT COUNT(*) FROM professors')->fetchColumn();
    out(['ok' => true, 'universities' => $universities, 'total' => $professors]);
}

if ($action === 'me') {
    auth_require_api();
    out(['ok' => true, 'user' => auth_user()]);
}

// All other API actions require authentication (except public stats/health used by monitors).
if (!in_array($action, ['stats', 'health', 'stats_public'], true)) {
    auth_require_api();
}

function out(mixed $d): never {
    // Drop any buffered warnings so the response is always clean JSON.
    while (ob_get_level() > 0) { @ob_end_clean(); }
    http_response_code(200);
    echo json_encode($d, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(): array {
    $raw = (string) file_get_contents('php://input');
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}

switch ($action) {

case 'stats':
    // Live totals straight from SQLite - never a cached/static value.
    $pdo = db();
    $universities = (int) $pdo->query('SELECT COUNT(DISTINCT university) FROM professors')->fetchColumn();
    $professors = (int) $pdo->query('SELECT COUNT(*) FROM professors')->fetchColumn();
    out(['ok' => true, 'universities' => $universities, 'total' => $professors]);

case 'send_batch':
    $input = read_json_body();
    $ids = (is_array($input['ids'] ?? null)) ? $input['ids'] : [];
    $results = [];
    $sentToday = count_sent_today();
    $sharedMail = null;
    if (cred_ready()) {
        $sharedMail = new PHPMailer(true);
        configure_mailer($sharedMail);
        $sharedMail->SMTPKeepAlive = true;
    }
    $total = count($ids);
    $idx = 0;
    foreach ($ids as $rawId) {
        $id = (string) $rawId;
        $idx++;
        if ($sentToday >= EMAIL_QUOTA) {
            $results[$id] = ['ok' => false, 'error' => 'Email quota reached'];
            continue;
        }
        $p = dir_find($id);
        if (!$p) { $results[$id] = ['ok' => false, 'error' => 'Not found']; continue; }
        if (!empty($p['sent'])) { $results[$id] = ['ok' => true]; continue; }
        if (empty($p['email'])) { $results[$id] = ['ok' => false, 'error' => 'No email address']; continue; }
        if (!empty($p['accepted']) || !empty($p['rejected'])) { $results[$id] = ['ok' => false, 'error' => 'Already closed']; continue; }
        [$s, $b] = build_email_send($p, (string) ($p['university'] ?? ''));
        $r = send_outreach_email((string) $p['email'], $s, $b, true, $sharedMail);
        if (!$r['ok'] && $sharedMail !== null) {
            // connection may be broken; recreate for next iteration
            try { $sharedMail->smtpClose(); } catch (Throwable $ignored) {}
            $sharedMail = new PHPMailer(true);
            configure_mailer($sharedMail);
            $sharedMail->SMTPKeepAlive = true;
        }
        if ($r['ok']) {
            dir_update($id, ['sent' => true, 'error' => null, 'sent_at' => date('c')]);
            $sentToday++;
            $results[$id] = ['ok' => true];
        } else {
            dir_update($id, ['error' => $r['error'] ?? 'Failed']);
            $results[$id] = ['ok' => false, 'error' => $r['error'] ?? 'Failed'];
        }
        // Send next email immediately (no pacing delay).
    }
    if ($sharedMail !== null) {
        try { $sharedMail->smtpClose(); } catch (Throwable $ignored) {}
    }
    out(['ok' => true, 'results' => $results, 'sent_today' => $sentToday]);

case 'cards':
    $filter = (string) ($_GET['filter'] ?? 'all');
    $search = (string) ($_GET['search'] ?? '');
    $uniFilter = (string) ($_GET['uni'] ?? '');
    $sort = (string) ($_GET['sort'] ?? '');
    $region = (string) ($_GET['region'] ?? 'all');
    $country = (string) ($_GET['country'] ?? 'all');
    $offset = max(0, (int) ($_GET['offset'] ?? 0));
    $total = 0;
    $page = dir_query_page($filter, $search, $uniFilter, $region, $country, $sort, $offset, DIR_PAGE_SIZE, $total);
    $html = dir_cards_html($page, DIR_PAGE_SIZE, dir_pinnable_unis());
    out([
        'ok' => true,
        'html' => $html,
        'more' => $total > ($offset + count($page)),
        'total' => $total,
        'loaded' => count($page),
    ]);

case 'professors':
    // JSON endpoint for the Flutter/mobile client (same filters as `cards`).
    $filter = (string) ($_GET['filter'] ?? 'all');
    $search = (string) ($_GET['search'] ?? '');
    $uniFilter = (string) ($_GET['uni'] ?? '');
    $sort = (string) ($_GET['sort'] ?? '');
    $region = (string) ($_GET['region'] ?? 'all');
    $country = (string) ($_GET['country'] ?? 'all');
    $offset = max(0, (int) ($_GET['offset'] ?? 0));
    $limit = max(1, min(200, (int) ($_GET['limit'] ?? DIR_PAGE_SIZE)));
    $total = 0;
    $page = dir_query_page($filter, $search, $uniFilter, $region, $country, $sort, $offset, $limit, $total);
    $items = [];
    foreach ($page as $p) {
        $items[] = [
            'id' => (string) ($p['id'] ?? ''),
            'university' => (string) ($p['university'] ?? ''),
            'professor' => (string) ($p['professor'] ?? ''),
            'position' => (string) ($p['position'] ?? ''),
            'research' => (string) ($p['research'] ?? ''),
            'email' => (string) ($p['email'] ?? ''),
            'email_unverified' => !empty($p['email_unverified']),
            'sent' => !empty($p['sent']),
            'followup_sent' => !empty($p['followup_sent']),
            'rejected' => !empty($p['rejected']),
            'accepted' => !empty($p['accepted']),
            'error' => $p['error'] ?? null,
            'sent_at' => $p['sent_at'] ?? null,
            'followup_at' => $p['followup_at'] ?? null,
            'country' => (string) ($p['country'] ?? ''),
            'profile' => (string) ($p['profile'] ?? ''),
            'source' => (string) ($p['source'] ?? ''),
            'status' => (string) ($p['status'] ?? ''),
        ];
    }
    out([
        'ok' => true,
        'items' => $items,
        'more' => $total > ($offset + count($page)),
        'total' => $total,
        'loaded' => count($page),
        'offset' => $offset,
    ]);

case 'map_groups':
    $coordData = db_kv_load('university_coords');
    if (!is_array($coordData)) {
        $coordFile = __DIR__ . '/data/university_coords.json';
        $coordData = file_exists($coordFile) ? json_decode((string)@file_get_contents($coordFile), true) : null;
    }
    $nameToCanonical = is_array($coordData['byName'] ?? null) ? $coordData['byName'] : [];
    $stats = dir_stats_sql();
    $uniStats = $stats['uniStats'];
    $canonStats = [];
    foreach ($uniStats as $raw => $st) {
        $canon = $nameToCanonical[$raw] ?? $raw;
        if (!isset($canonStats[$canon])) $canonStats[$canon] = [];
        $canonStats[$canon][] = ['n' => $raw, 'total' => (int)$st['total'], 'sent' => (int)$st['sent'], 'acc' => (int)$st['acc']];
    }
    $mapGroups = [];
    if (is_array($coordData['groups'] ?? null)) {
        foreach ($coordData['groups'] as $g) {
            if (($g['lat'] ?? null) === null || ($g['lon'] ?? null) === null) continue;
            $canon = $g['canonical'] ?? '';
            $members = $canonStats[$canon] ?? [];
            if (!is_array($members)) $members = [];
            $gTotal = 0; $gSent = 0; $gAcc = 0;
            foreach ($members as $m) { $gTotal += $m['total']; $gSent += $m['sent']; $gAcc += $m['acc']; }
            usort($members, fn($a, $b) => strcmp($a['n'], $b['n']));
            $mapGroups[] = [
                'c' => $canon,
                'lat' => (float)$g['lat'],
                'lon' => (float)$g['lon'],
                'city' => $g['city'] ?? '',
                'country' => $g['country'] ?? '',
                'total' => $gTotal,
                'sent' => $gSent,
                'acc' => $gAcc,
                'names' => $members,
            ];
        }
    }
    out(['ok' => true, 'groups' => $mapGroups]);

case 'universities':
    $names = dir_uni_names();
    sort($names, SORT_NATURAL | SORT_FLAG_CASE);
    $outList = [];
    foreach ($names as $n) {
        $outList[] = ['name' => (string) $n];
    }
    out(['ok' => true, 'universities' => $outList, 'total' => count($outList)]);

case 'update_status':
    $input = read_json_body();
    $id = (string) ($input['id'] ?? $_POST['id'] ?? '');
    $status = (string) ($input['status'] ?? $_POST['status'] ?? '');
    $p = dir_find($id);
    if (!$p) out(['ok' => false, 'error' => 'Not found']);
    $patch = [];
    if ($status === 'accepted') {
        $patch = ['accepted' => true, 'rejected' => false, 'error' => null];
    } elseif ($status === 'rejected') {
        $patch = ['rejected' => true, 'accepted' => false, 'error' => null];
    } elseif ($status === 'reset') {
        $patch = ['accepted' => false, 'rejected' => false];
    } else {
        out(['ok' => false, 'error' => 'Invalid status']);
    }
    dir_update($id, $patch);
    out(['ok' => true, 'id' => $id, 'status' => $status]);

case 'uni_photos':
    $uni = (string) ($_GET['uni'] ?? '');
    out([
        'ok' => true,
        'uni' => $uni,
        'photos' => uni_photos($uni, 5),
    ]);

case 'preview':
    $p = dir_find((string) ($_POST['id'] ?? $_GET['id'] ?? (read_json_body()['id'] ?? '')));
    if (!$p) out(['ok'=>false,'error'=>'Not found']);
    [$s,$b] = build_email_send($p, (string) ($p['university'] ?? ''));
    out(['ok'=>true,'subject'=>$s,'body'=>$b,'attachments'=>attachment_list()]);

case 'preview_followup':
    $p = dir_find((string) ($_POST['id'] ?? $_GET['id'] ?? (read_json_body()['id'] ?? '')));
    if (!$p) out(['ok'=>false,'error'=>'Not found']);
    [$s,$b] = build_followup_email($p, (string) ($p['university'] ?? ''));
    out(['ok'=>true,'subject'=>$s,'body'=>$b,'attachments'=>[]]);

case 'send':
    $p = dir_find((string) ($_POST['id'] ?? (read_json_body()['id'] ?? '')));
    if (!$p) out(['ok'=>false,'error'=>'Not found']);
    if (empty($p['email'])) out(['ok'=>false,'error'=>'No email address']);
    if (!empty($p['accepted']) || !empty($p['rejected'])) out(['ok'=>false,'error'=>'Already closed - do not contact']);
    if (count_sent_today() >= EMAIL_QUOTA) out(['ok'=>false,'error'=>'Email quota reached: maximum ' . EMAIL_QUOTA . ' professors can be emailed today.']);
    [$s,$b] = build_email_send($p, (string) ($p['university'] ?? ''));
    $r = send_outreach_email((string) $p['email'], $s, $b);
    if ($r['ok']) dir_update((string) ($p['id'] ?? ''), ['sent'=>true,'error'=>null,'sent_at'=>date('c')]);
    else dir_update((string) ($p['id'] ?? ''), ['error'=>$r['error'] ?? 'Failed']);
    out($r);

case 'send_followup':
    $p = dir_find((string) ($_POST['id'] ?? (read_json_body()['id'] ?? '')));
    if (!$p) out(['ok'=>false,'error'=>'Not found']);
    if (empty($p['email'])) out(['ok'=>false,'error'=>'No email address']);
    if (!empty($p['accepted']) || !empty($p['rejected'])) out(['ok'=>false,'error'=>'Already closed - do not contact']);
    [$s,$b] = build_followup_email($p, (string) ($p['university'] ?? ''));
    $r = send_outreach_email((string) $p['email'], $s, $b, false);
    if ($r['ok']) dir_update((string) ($p['id'] ?? ''), ['followup_sent'=>true,'error'=>null,'followup_at'=>date('c')]);
    else dir_update((string) ($p['id'] ?? ''), ['error'=>$r['error'] ?? 'Failed']);
    out($r);

case 'send_targets':
    $kind = 'send';
    $search = (string) ($_GET['search'] ?? '');
    $uni = (string) ($_GET['uni'] ?? '');
    $region = (string) ($_GET['region'] ?? 'all');
    $country = (string) ($_GET['country'] ?? 'all');
    // Count/targets for "send unsent" must not be limited by the current status tab filter.
    out([
        'ok' => true,
        'kind' => $kind,
        'targets' => dir_targets_sql('send', $search, $uni, $region, $country),
    ]);

case 'send_followup_targets':
    $search = (string) ($_GET['search'] ?? '');
    $uni = (string) ($_GET['uni'] ?? '');
    $region = (string) ($_GET['region'] ?? 'all');
    $country = (string) ($_GET['country'] ?? 'all');
    // Count/targets for follow-ups must not be limited by the current status tab filter.
    out([
        'ok' => true,
        'kind' => 'send_followup',
        'targets' => dir_targets_sql('send_followup', $search, $uni, $region, $country),
    ]);

case 'send_counts':
    $search = (string) ($_GET['search'] ?? '');
    $uni = (string) ($_GET['uni'] ?? '');
    $region = (string) ($_GET['region'] ?? 'all');
    $country = (string) ($_GET['country'] ?? 'all');
    // Always compute action counts from the full (region/country/search/uni-scoped) pool,
    // independent of the active status tab, so "Send unsent"/"Follow-ups" never become 0
    // just because the current view filter excludes those targets.
    $counts = dir_counts_scope('all', $search, $uni, $region, $country);
    out([
        'ok' => true,
        'send' => $counts['send'],
        'send_followup' => $counts['send_followup'],
    ]);

case 'quota_status':
    out(['ok' => true] + quota_status());

case 'reset_quota':
    out(['ok' => true] + reset_quota_day());

case 'test_send':
    $r = send_outreach_email(SMTP_USER, 'CSC Outreach 2 - Test', 'This is a test email from CSC Outreach 2.');
    out($r);

case 'settings':
    out(['ok'=>true,'settings'=>load_settings()]);

case 'save_settings':
    $d = json_decode((string) file_get_contents('php://input'), true);
    if (is_array($d)) { save_settings($d); out(['ok'=>true]); }
    out(['ok'=>false]);

case 'test_smtp':
    $s = load_settings();
    out(test_smtp_connection(SMTP_USER, SMTP_PASS, (string) ($s['gmail']['smtp_host'] ?? 'smtp.gmail.com'), (int) ($s['gmail']['smtp_port'] ?? 587)));

default:
    out(['ok'=>false,'error'=>'Unknown action']);
}





