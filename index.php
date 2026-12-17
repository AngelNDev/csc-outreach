<?php
require_once __DIR__ . '/src/config.php';
require_once __DIR__ . '/src/auth.php';
auth_require_web();
require_once __DIR__ . '/src/mailer.php';
require_once __DIR__ . '/src/directory.php';

// Counts must always reflect the current SQLite data while the DB is being updated.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($action === 'send') {
    header('Content-Type: application/json');
    $p = dir_find((string) ($_POST['id'] ?? ''));
    if (!$p) { echo json_encode(['ok'=>false,'error'=>'Not found']); exit; }
    if (empty($p['email'])) { echo json_encode(['ok'=>false,'error'=>'No email']); exit; }
    if (!empty($p['accepted']) || !empty($p['rejected'])) { echo json_encode(['ok'=>false,'error'=>'Already closed - do not contact']); exit; }
    if (count_sent_today() >= EMAIL_QUOTA) { echo json_encode(['ok'=>false,'error'=>'Email quota reached: maximum ' . EMAIL_QUOTA . ' professors can be emailed today.']); exit; }
    [$s,$b] = build_email_send($p, (string) ($p['university'] ?? ''));
    $r = send_outreach_email((string) $p['email'], $s, $b);
    if ($r['ok']) dir_update((string) ($p['id'] ?? ''), ['sent'=>true,'error'=>null,'sent_at'=>date('c')]);
    else dir_update((string) ($p['id'] ?? ''), ['error'=>$r['error'] ?? 'Failed']);
    echo json_encode($r);
    exit;
}

if ($action === 'send_followup') {
    header('Content-Type: application/json');
    $p = dir_find((string) ($_POST['id'] ?? ''));
    if (!$p) { echo json_encode(['ok'=>false,'error'=>'Not found']); exit; }
    if (empty($p['email'])) { echo json_encode(['ok'=>false,'error'=>'No email']); exit; }
    if (!empty($p['accepted']) || !empty($p['rejected'])) { echo json_encode(['ok'=>false,'error'=>'Already closed - do not contact']); exit; }
    [$s,$b] = build_followup_email($p, (string) ($p['university'] ?? ''));
    $r = send_outreach_email((string) $p['email'], $s, $b, false);
    if ($r['ok']) dir_update((string) ($p['id'] ?? ''), ['followup_sent'=>true,'error'=>null,'followup_at'=>date('c')]);
    else dir_update((string) ($p['id'] ?? ''), ['error'=>$r['error'] ?? 'Failed']);
    echo json_encode($r);
    exit;
}

if ($action === 'test_send') {
    header('Content-Type: application/json');
    $r = send_outreach_email(SMTP_USER, 'CSC Outreach 2 - Test', 'This is a test email.');
    echo json_encode($r);
    exit;
}

if ($action === 'preview') {
    header('Content-Type: application/json');
    $p = dir_find((string) ($_POST['id'] ?? ''));
    if (!$p) { echo json_encode(['ok'=>false,'error'=>'Not found']); exit; }
    [$s,$b] = build_email_send($p, (string) ($p['university'] ?? ''));
    echo json_encode(['ok'=>true,'subject'=>$s,'body'=>$b,'attachments'=>attachment_list()]);
    exit;
}

if ($action === 'preview_followup') {
    header('Content-Type: application/json');
    $p = dir_find((string) ($_POST['id'] ?? ''));
    if (!$p) { echo json_encode(['ok'=>false,'error'=>'Not found']); exit; }
    [$s,$b] = build_followup_email($p, (string) ($p['university'] ?? ''));
    echo json_encode(['ok'=>true,'subject'=>$s,'body'=>$b,'attachments'=>[]]);
    exit;
}

if ($action === 'save_settings') {
    header('Content-Type: application/json');
    $d = json_decode((string) file_get_contents('php://input'), true);
    if (is_array($d)) { save_settings($d); echo json_encode(['ok'=>true]); }
    else echo json_encode(['ok'=>false]);
    exit;
}

if ($action === 'test_smtp') {
    header('Content-Type: application/json');
    $s = load_settings();
    echo json_encode(test_smtp_connection(SMTP_USER, SMTP_PASS, (string) ($s['gmail']['smtp_host'] ?? 'smtp.gmail.com'), (int) ($s['gmail']['smtp_port'] ?? 587)));
    exit;
}

if ($action === 'quota_status') {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true] + quota_status());
    exit;
}

if ($action === 'reset_quota') {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true] + reset_quota_day());
    exit;
}

// Filter
$filter = $_GET['filter'] ?? 'all';
$search = $_GET['search'] ?? '';
$uniFilter = $_GET['uni'] ?? '';

// All dashboard numbers and the first card page come from SQLite. Loading
// the whole 470k-row dataset here used to cost ~700 MB and 4+ seconds.
$stats = dir_stats_sql();
$total = $stats['total'];
$sentCount = $stats['sentCount'];
$sentTodayCount = $stats['sentTodayCount'];
$unsentCount = $stats['unsentCount'];
$fupCount = $stats['fupCount'];
$errorCount = $stats['errorCount'];
$accCount = $stats['accCount'];
$quotaLeft = $stats['quotaLeft'];
$pct = $stats['pct'];
$universities = $stats['universities'];
$uniStats = $stats['uniStats'];

$counts = dir_counts_scope($filter, $search, $uniFilter, 'all', 'all');
$tabAll = $counts['all'];
$tabUnsent = $counts['unsent'];
$tabSent = $counts['sent'];
$tabFup = $counts['fup'];
$tabError = $counts['error'];
$tabAccepted = $counts['accepted'];
$sendTargets = $counts['send'];
$fupTargets = $counts['send_followup'];

$settings = load_settings();
$PAGE_SIZE = DIR_PAGE_SIZE;

$sort = (string) ($_GET['sort'] ?? '');
$visibleCards = dir_query_page($filter, $search, $uniFilter, 'all', 'all', $sort, 0, $PAGE_SIZE, $filteredCount);
$moreCount = max(0, $filteredCount - $PAGE_SIZE);

// ---------- Map data: universities -> coordinates (OpenStreetMap) ----------
$coordFile = __DIR__ . '/data/university_coords.json';
$coordData = db_kv_load('university_coords');
if (!is_array($coordData)) {
    $coordData = file_exists($coordFile) ? json_decode(file_get_contents($coordFile), true) : null;
}
$nameToCanonical = is_array($coordData['byName'] ?? null) ? $coordData['byName'] : [];

// Index uniStats by canonical name upfront for O(1) group collation
$canonStats = [];
foreach ($uniStats as $raw => $st) {
    $canon = $nameToCanonical[$raw] ?? $raw;
    if (!isset($canonStats[$canon])) $canonStats[$canon] = [];
    $canonStats[$canon][] = ['n' => $raw, 'total' => $st['total'], 'sent' => $st['sent'], 'acc' => $st['acc']];
}

$mapGroups = [];
$uniGroupIndex = [];
if (is_array($coordData['groups'] ?? null)) {
    foreach ($coordData['groups'] as $g) {
        if ($g['lat'] === null || $g['lon'] === null) continue;
        $canon = $g['canonical'] ?? '';
        $members = $canonStats[$canon] ?? [];
        // Keep universities with no professors yet (e.g. newly added admission portals)
        // so they still appear on the map and in the country/region filters.
        if (!is_array($members)) $members = [];

        $gTotal = 0; $gSent = 0; $gAcc = 0;
        foreach ($members as $m) {
            $gTotal += $m['total'];
            $gSent += $m['sent'];
            $gAcc += $m['acc'];
        }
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
        $idx = count($mapGroups) - 1;
        foreach ($members as $m) $uniGroupIndex[$m['n']] = $idx;
    }
}
$mappedGroups = count($mapGroups);
$mappedUnis = count($uniGroupIndex);

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CSC Outreach — Faculty Atlas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/leaflet/leaflet.css">
    <script>
    try {
        var _t = localStorage.getItem('csc-theme');
        if (_t) document.documentElement.setAttribute('data-theme', _t);
        if (localStorage.getItem('csc-map') === '0') document.documentElement.classList.add('no-map');
    } catch (e) {}
    </script>
    <link rel="stylesheet" href="assets/app.css?v=18">
    <link rel="stylesheet" href="assets/desktop.css?v=1">
</head>
<body>
<div class="side-backdrop" id="sideBackdrop"></div>
<div class="map-backdrop" id="mapBackdrop"></div>

<div class="app">
    <aside class="side" id="side">
        <div class="side-hd">
            <div class="logo" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9.2"/><path d="M3 12h18M12 2.8c2.5 2.7 3.8 5.9 3.8 9.2S14.5 18.5 12 21.2C9.5 18.5 8.2 15.3 8.2 12S9.5 5.5 12 2.8Z"/></svg>
            </div>
            <div class="side-hd-t">
                <h1>CSC Outreach</h1>
                <small>Faculty Atlas</small>
            </div>
            <button class="side-x" type="button" onclick="toggleSide()" aria-label="Close menu">&times;</button>
        </div>

        <div class="side-prog">
            <div class="side-prog-top"><span>Outreach progress</span><b><?= $pct ?>%</b></div>
            <div class="side-prog-track"><i style="width:<?= $pct ?>%"></i></div>
            <div class="side-prog-sub"><?= $sentCount ?> emailed · <?= $accCount ?> accepted · <?= $errorCount ?> failed</div>
        </div>

        <div class="side-sec side-sec--stats"><span>Overview</span></div>
        <div class="side-st">
            <div class="st"><div class="st-n" id="statTotal"><?= $total ?></div><div class="st-l">Professors</div></div>
            <div class="st"><div class="st-n st-g" id="statSent"><?= $sentCount ?></div><div class="st-l">Emailed</div></div>
            <div class="st"><div class="st-n st-a" id="statPending"><?= $unsentCount ?></div><div class="st-l">Pending</div></div>
            <div class="st"><div class="st-n st-v" id="statFup"><?= $fupCount ?></div><div class="st-l">Follow-ups</div></div>
                        <div class="st"><div class="st-n st-u" id="statUnis"><?= count($universities) ?></div><div class="st-l">Universities</div></div>
                        <div class="st"><div class="st-n st-m" id="statPinned"><?= $mappedUnis ?></div><div class="st-l">Pinned on map</div></div>
            <div class="st st-quota" title="<?= $sentTodayCount ?> of <?= EMAIL_QUOTA ?> sent today (day <?= htmlspecialchars(quota_day()) ?> · <?= htmlspecialchars(APP_TIMEZONE) ?>)"><div class="st-n st-q" id="statQuota"><?= $quotaLeft ?></div><div class="st-l">Quota left today</div></div>
        </div>

        <div class="side-search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="text" id="uniSearch" placeholder="Filter universities…" autocomplete="off">
        </div>

        <?php if ($uniFilter !== ''):
            $selTl = admission_timeline_for_university($uniFilter);
            $selInfo = university_info($uniFilter);
            $selPlace = trim(((string)($selInfo['city'] ?? '')) . (($selInfo['city'] ?? '') !== '' && ($selInfo['country'] ?? '') !== '' ? ', ' : '') . ((string)($selInfo['country'] ?? '')));
        ?>
        <div class="side-uni-detail" id="uniDetail">
            <div class="side-sec"><span>Selected university</span></div>
            <div class="sud-card">
                <div class="sud-name"><?= htmlspecialchars($uniFilter) ?></div>
                <?php if ($selPlace !== ''): ?><div class="sud-place"><?= htmlspecialchars($selPlace) ?></div><?php endif; ?>
                <div class="sud-block">
                    <div class="sud-lbl">Admission timeline (Master's)</div>
                    <div class="sud-txt"><?= nl2br(htmlspecialchars((string)($selTl['masters'] ?? ''))) ?></div>
                    <?php if (!empty($selTl['intake'])): ?><div class="sud-meta"><b>Intake:</b> <?= htmlspecialchars((string)$selTl['intake']) ?></div><?php endif; ?>
                    <?php if (!empty($selTl['source'])): ?><div class="sud-meta sud-src"><b>Source:</b> <?= htmlspecialchars((string)$selTl['source']) ?></div><?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="side-sec"><span>Universities</span><span class="side-count"><?= count($universities) ?></span></div>
        <nav class="side-ul" id="uniList">
            <a class="su <?= $uniFilter===''?'a':'' ?>" data-uni="" href="?filter=<?= $filter ?><?= $search?'&search='.urlencode($search):'' ?>">
                <span class="su-top"><b>All universities</b><span class="su-n"><?= $sentCount ?>/<?= $total ?></span></span>
                <span class="su-bar"><i style="width:<?= $pct ?>%"></i></span>
            </a>
            <?php foreach ($universities as $uname => $uinfo): $upct = $uinfo['total']>0?round($uinfo['sent']/$uinfo['total']*100):0; $ucountry = (string) (university_info($uname)['country'] ?? ''); $uregion = (string) dir_region_for_country($ucountry); ?>
            <a class="su <?= $uniFilter===$uname?'a':'' ?>" data-uni="<?= htmlspecialchars($uname) ?>" data-country="<?= htmlspecialchars($ucountry) ?>" data-region="<?= htmlspecialchars($uregion) ?>" href="?filter=<?= $filter ?><?= $search?'&search='.urlencode($search):'' ?>&uni=<?= urlencode($uname) ?>">
                <span class="su-top"><b><?= htmlspecialchars($uname) ?></b><span class="su-n"><?= $uinfo['sent'] ?>/<?= $uinfo['total'] ?></span></span>
                <?php if ($ucountry !== ''): ?><span class="su-country"><?= htmlspecialchars($ucountry) ?></span><?php endif; ?>
                <span class="su-bar"><i style="width:<?= $upct ?>%"></i></span>
            </a>
            <?php endforeach; ?>
            <div class="su-none" id="uniNone" hidden>No universities match that filter.</div>
        </nav>

        <div class="side-ft">
            <button class="btn btn-ghost btn-sm" onclick="showSettings()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.9 1.2V21a2 2 0 1 1-4 0v-.1A1.7 1.7 0 0 0 7 19.4a1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0-1.2-2.9H1a2 2 0 1 1 0-4h.1A1.7 1.7 0 0 0 2.6 7a1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1A1.7 1.7 0 0 0 7 2.6h.1A1.7 1.7 0 0 0 9 1V1a2 2 0 1 1 4 0v.1A1.7 1.7 0 0 0 15 2.6a1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0 1.2 2.9H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 3Z"/></svg>
                Settings
            </button>
            <a class="btn btn-ghost btn-sm" href="logout.php" title="Sign out">Logout</a>
            <button class="btn btn-ghost btn-sm btn-icon" id="themeBtn" onclick="toggleTheme()" title="Toggle theme" aria-label="Toggle theme"></button>
        </div>
    </aside>

    <div class="main">
        <div class="bar">
            <button class="btn btn-ghost btn-icon hamb" type="button" onclick="toggleSide()" aria-label="Open menu">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
            </button>

            <form class="search" method="GET" id="searchForm" onsubmit="return false;">
                <?php if ($uniFilter): ?><input type="hidden" name="uni" value="<?= htmlspecialchars($uniFilter) ?>"><?php endif; ?>
                <input type="hidden" name="filter" value="<?= $filter ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="text" id="searchInput" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search professor, university, email…">
                <?php if ($search): ?><button type="button" class="search-clear" id="searchClear" title="Clear search" aria-label="Clear search">&times;</button><?php endif; ?>
                <span class="kbd">/</span>
            </form>

            <div class="ft" role="tablist">
                <a href="?filter=all<?= $uniFilter?'&uni='.urlencode($uniFilter):'' ?><?= $search?'&search='.urlencode($search):'' ?>" class="<?= $filter==='all'?'on':'' ?>">All <span class="cnt"><?= $tabAll ?></span></a>
                <a href="?filter=unsent<?= $uniFilter?'&uni='.urlencode($uniFilter):'' ?><?= $search?'&search='.urlencode($search):'' ?>" class="<?= $filter==='unsent'?'on':'' ?>">Not sent <span class="cnt"><?= $tabUnsent ?></span></a>
                <a href="?filter=sent<?= $uniFilter?'&uni='.urlencode($uniFilter):'' ?><?= $search?'&search='.urlencode($search):'' ?>" class="<?= $filter==='sent'?'on':'' ?>">Sent <span class="cnt"><?= $tabSent ?></span></a>
                <a href="?filter=followup<?= $uniFilter?'&uni='.urlencode($uniFilter):'' ?><?= $search?'&search='.urlencode($search):'' ?>" class="<?= $filter==='followup'?'on':'' ?>">Follow-up <span class="cnt"><?= $tabFup ?></span></a>
                <a href="?filter=error<?= $uniFilter?'&uni='.urlencode($uniFilter):'' ?><?= $search?'&search='.urlencode($search):'' ?>" class="<?= $filter==='error'?'on':'' ?>">Errors <span class="cnt"><?= $tabError ?></span></a>
                <a href="?filter=accepted<?= $uniFilter?'&uni='.urlencode($uniFilter):'' ?><?= $search?'&search='.urlencode($search):'' ?>" class="<?= $filter==='accepted'?'on':'' ?>">Accepted <span class="cnt"><?= $tabAccepted ?></span></a>
            </div>

            <div class="bar-r">
                <button class="btn btn-ghost btn-icon" type="button" id="helpBtn" onclick="showHelp()" title="Keyboard shortcuts (?)" aria-label="Help">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
                </button>
                <a class="btn btn-ghost" href="#" onclick="openProvenance();return false;" title="AI vs human writing analysis of your documents">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M8 15h3M8 11h2"/></svg>
                    Provenance
                </a>
                <button class="btn btn-ghost btn-icon" type="button" id="mapToggleBtn" onclick="toggleMap()" title="Show / hide map" aria-label="Show or hide map">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m1 6 7-3 8 3 7-3v15l-7 3-8-3-7 3Z"/><path d="M8 3v15M16 6v15"/></svg>
                </button>
                <button class="btn btn-ghost" type="button" onclick="testSend()" title="Send a test email to yourself">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                    Test
                </button>
                <button class="btn btn-soft" type="button" id="sendAllBtn" onclick="sendAllOneByOne()" <?= $sendTargets?'':'disabled' ?>>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                    Send unsent <span class="btn-n"><?= $sendTargets ?></span>
                </button>
                <button class="btn btn-success" type="button" id="sendFupAllBtn" onclick="sendAllFollowups()" <?= $fupTargets?'':'disabled' ?>>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 6 6v4"/></svg>
                    Follow-ups <span class="btn-n"><?= $fupTargets ?></span>
                </button>
                <button class="btn btn-danger" type="button" id="stopBtn" onclick="stopBatch()" style="display:none">Stop</button>
            </div>
        </div>

        <div class="content">
            <?php if (!cred_ready()): ?>
            <div class="warn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                Gmail credentials are not configured. Check <code>php_credential.txt</code> or open Settings.
            </div>
            <?php endif; ?>

            <?php
                $quotaPct = EMAIL_QUOTA > 0 ? min(100, (int)round($sentTodayCount / EMAIL_QUOTA * 100)) : 0;
                $successRate = $total > 0 ? (int)round(($sentCount + $accCount) / $total * 100) : 0;
                $mappedPct = $total > 0 ? (int)round(($mappedUnis / max(1, count($universities))) * 100) : 0;
            ?>
            <section class="insights" aria-label="Dashboard insights">
                <div class="insights-hero">
                    <div class="insights-copy">
                        <span class="eyebrow">Outreach Command Center</span>
                        <h2>Run smarter, faster outreach</h2>
                        <p>Track progress, prioritize follow-ups, and manage verified faculty contacts from one powerful workspace.</p>
                    </div>
                    <div class="insights-actions">
                        <button class="btn btn-ghost btn-sm" type="button" id="resetQuotaBtn" onclick="resetTodayQuota()" title="Clear today's send counter so the full daily quota is available again">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
                            Reset today's quota
                        </button>
                        <button class="btn btn-soft btn-sm" type="button" onclick="copyVisibleEmails()" title="Copy emails from currently visible cards">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                            Copy visible emails
                        </button>
                        <button class="btn btn-ghost btn-sm" type="button" onclick="exportVisibleCSV()" title="Export currently visible records as CSV">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/></svg>
                            Export CSV
                        </button>
                        <a class="btn btn-ghost btn-sm" href="?filter=followup">Focus: Follow-ups <span class="btn-n"><?= $tabFup ?></span></a>
                        <a class="btn btn-ghost btn-sm" href="?filter=unsent">Focus: Not sent <span class="btn-n"><?= $tabUnsent ?></span></a>
                    </div>
                </div>
                <div class="kpi-grid">
                    <div class="kpi"><div class="kpi-top"><span class="kpi-label">Outreach progress</span><b><?= $pct ?>%</b></div><div class="kpi-track"><i style="width:<?= $pct ?>%"></i></div><div class="kpi-sub"><?= $sentCount ?> emailed · <?= $accCount ?> accepted</div></div>
                    <div class="kpi"><div class="kpi-top"><span class="kpi-label">Today's quota</span><b><?= $sentTodayCount ?>/<?= EMAIL_QUOTA ?></b></div><div class="kpi-track kpi-track--amber"><i style="width:<?= $quotaPct ?>%"></i></div><div class="kpi-sub"><?= $quotaLeft ?> slots left today · <?= htmlspecialchars(quota_day()) ?> (<?= htmlspecialchars(APP_TIMEZONE) ?>)</div></div>
                    <div class="kpi"><div class="kpi-top"><span class="kpi-label">Pending</span><b><?= $tabUnsent ?></b></div><div class="kpi-sub">Ready to contact</div></div>
                    <div class="kpi"><div class="kpi-top"><span class="kpi-label">Follow-ups due</span><b><?= $tabFup ?></b></div><div class="kpi-sub">Sent once, no follow-up</div></div>
                    <div class="kpi"><div class="kpi-top"><span class="kpi-label">Accepted</span><b><?= $accCount ?></b></div><div class="kpi-sub">Positive responses</div></div>
                    <div class="kpi"><div class="kpi-top"><span class="kpi-label">Errors</span><b><?= $errorCount ?></b></div><div class="kpi-sub">Need attention</div></div>
                </div>
            </section>

            <div class="subbar">
                <div class="subbar-l">
                    <h2 class="page-title">Directory</h2>
                    <p class="page-sub" id="pageSub">Showing <b id="showCount"><?= $filteredCount ?></b> of <b id="totalCount"><?= $total ?></b> professors across <b id="uniCount"><?= count($universities) ?></b> universities</p>
                </div>
                <div class="subbar-r">
                    <div class="chips">
                        <?php if ($uniFilter): ?><span class="chip"><?= htmlspecialchars($uniFilter) ?><a href="?filter=<?= $filter ?>&search=<?= urlencode($search) ?>" aria-label="Clear university">&times;</a></span><?php endif; ?>
                        <?php if ($search): ?><span class="chip">“<?= htmlspecialchars($search) ?>”<a href="?filter=<?= $filter ?><?= $uniFilter?'&uni='.urlencode($uniFilter):'' ?>" aria-label="Clear search">&times;</a></span><?php endif; ?>
                        <?php if ($filter !== 'all'): ?><span class="chip"><?= htmlspecialchars(ucfirst($filter)) ?><a href="?filter=all<?= $uniFilter?'&uni='.urlencode($uniFilter):'' ?><?= $search?'&search='.urlencode($search):'' ?>" aria-label="Clear status">&times;</a></span><?php endif; ?>
                    </div>
                    <label class="sort">
                        <span>Sort</span>
                        <select id="sortSel">
                            <option value="name-asc">Name A–Z</option>
                            <option value="name-desc">Name Z–A</option>
                            <option value="uni">University</option>
                            <option value="status">Status</option>
                        </select>
                    </label>
                    <div class="view-switch" id="viewSwitch" role="group" aria-label="Record view">
                        <button class="view-btn on" type="button" data-view="grid" title="Grid view" aria-label="Grid view">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                        </button>
                        <button class="view-btn" type="button" data-view="list" title="List view" aria-label="List view">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/></svg>
                        </button>
                    </div>
                </div>
            </div>

            <?php if (empty($visibleCards)): ?>
            <div class="empty" id="emptyState">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                <h3>No professors found</h3>
                <p>Try a different search term or clear the active filters.</p>
                <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap;margin-top:8px">
                    <a href="?" class="btn btn-ghost btn-sm" style="display:inline-flex">Clear all filters</a>
                    <?php if ($search): ?><a href="?filter=<?= $filter ?><?= $uniFilter?'&uni='.urlencode($uniFilter):'' ?>" class="btn btn-ghost btn-sm" style="display:inline-flex">Clear search only</a><?php endif; ?>
                    <?php if ($uniFilter): ?><a href="?filter=<?= $filter ?><?= $search?'&search='.urlencode($search):'' ?>" class="btn btn-ghost btn-sm" style="display:inline-flex">Clear university filter</a><?php endif; ?>
                </div>
            </div>
            <?php else: ?>
            <div class="grid" id="grid" data-total="<?= (int) $filteredCount ?>">
                <?= dir_cards_html($visibleCards, $PAGE_SIZE, dir_pinnable_unis()) ?>
            </div>
            <?php endif; ?>

            <!-- Lazy-load trigger: more professors are fetched as this nears the viewport.
                 These stay in the DOM even when the initial result set is empty, so a later
                 region/country/search filter can activate them. -->
            <div id="loadSentinel" class="load-sentinel" aria-hidden="true" hidden></div>

            <div class="more-wrap" id="moreWrap" hidden>
                <button class="btn btn-ghost" id="moreBtn" type="button" onclick="showMore()">
                    Load more professors (<span id="moreRest"><?= (int) $moreCount ?></span> remaining)
                </button>
                <span class="more-status" id="loadStatus" aria-live="polite"></span>
            </div>
        </div>
    </div>

    <aside class="map-panel" id="mapPanel">
        <div class="mp-hd">
            <div class="mp-title">
                <span class="mp-eyebrow">Atlas</span>
                <h2>University map</h2>
                <p><b><?= $mappedUnis ?></b> universities pinned · <b><?= $mappedGroups ?></b> locations</p>
            </div>
            <button class="mp-x" type="button" onclick="toggleMap()" title="Hide map" aria-label="Hide map">&times;</button>
        </div>
        <section class="uni-hero" id="uniHero" hidden aria-live="polite">
            <div class="uni-hero-stage">
                <img class="uni-hero-img" id="uniHeroImg" alt="" src="" loading="lazy">
                <div class="uni-hero-veil"></div>
                <div class="uni-hero-cap">
                    <span class="uni-hero-eyebrow">University photo</span>
                    <div class="uni-hero-name" id="uniHeroName"></div>
                    <div class="uni-hero-place" id="uniHeroPlace"></div>
                </div>
                <span class="uni-hero-source" id="uniHeroSource"></span>
            </div>
            <div class="uni-hero-bar">
                <span class="uni-hero-label">Photos</span>
                <a class="uni-hero-google" id="uniHeroGoogle" href="#" target="_blank" rel="noopener" title="Open Google Images for this university">Google Images ↗</a>
            </div>
            <div class="uni-gal" id="uniGal"></div>
        </section>
        <div class="map" id="map"></div>
        <div class="mp-ft mp-ft--legend">
            <div class="legend">
                <span class="lg"><i class="lg-p"></i>Pending</span>
                <span class="lg"><i class="lg-i"></i>In progress</span>
                <span class="lg"><i class="lg-d"></i>Complete</span>
                <span class="lg"><i class="lg-a"></i>Accepted</span>
            </div>
        </div>
        <div class="mp-tools">
            <div class="seg" id="mapSeg" role="group" aria-label="Filter map by region">
                <button type="button" class="seg-b on" data-region="all">All</button>
                <button type="button" class="seg-b" data-region="china">China</button>
                <button type="button" class="seg-b" data-region="europe">Europe</button>
                <button type="button" class="seg-b" data-region="russia">Russia</button>
                <button type="button" class="seg-b" data-region="asia">Asia</button>
                <button type="button" class="seg-b" data-region="central-asia">Central Asia</button>
                <button type="button" class="seg-b" data-region="us">United States</button>
            </div>
            <div class="country-strip">
                <div class="seg map-countries" id="mapCountries" role="group" aria-label="Filter map by country">
                    <span class="seg-label">Countries</span>
                </div>
                <button class="country-next" id="countryNext" type="button" title="Show more countries" aria-label="Show more countries">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                </button>
            </div>
            <div class="map-search-wrap" id="mapSearchWrap">
                <label class="sr-only" for="regionCountrySearch">Search region or country</label>
                <input class="map-search" id="regionCountrySearch" type="search" placeholder="Search region or country…" autocomplete="off" spellcheck="false" aria-label="Search region or country" aria-expanded="false" aria-controls="regionCountrySuggest">
                <div class="map-search-suggest" id="regionCountrySuggest" role="listbox" aria-label="Region and country suggestions" hidden></div>
            </div>
            <button class="btn btn-ghost btn-sm" type="button" onclick="fitMap()" title="Fit all pins in view">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3H5a2 2 0 0 0-2 2v3M16 3h3a2 2 0 0 1 2 2v3M21 16v3a2 2 0 0 1-2 2h-3M3 16v3a2 2 0 0 0 2 2h3"/></svg>
                Fit
            </button>
        </div>
        <div class="mp-ft mp-ft--note">
            <p class="mp-note">Click a pin to see universities and filter. Map data © OpenStreetMap contributors.</p>
        </div>
    </aside>
</div>

<!-- Preview Modal -->
<div class="modal-bg" id="prevModal">
    <div class="modal">
        <div class="mh">
            <div><h3>Email preview</h3><span class="sub">Initial outreach message</span></div>
            <button class="mx" data-close="prevModal" aria-label="Close">&times;</button>
        </div>
        <div class="mb">
            <div class="lbl">Subject</div>
            <div class="subj" id="prevSubj"></div>
            <div class="lbl">Attachments</div>
            <div class="attach" id="prevAttach"></div>
            <div class="lbl" style="margin-top:14px">Message</div>
            <pre id="prevBody"></pre>
        </div>
        <div class="mf">
            <button class="btn btn-ghost" data-close="prevModal">Close</button>
            <button class="btn btn-primary" id="prevSendBtn">Send now</button>
        </div>
    </div>
</div>

<!-- Follow-up Preview Modal -->
<div class="modal-bg" id="fupModal">
    <div class="modal">
        <div class="mh">
            <div><h3>Follow-up preview</h3><span class="sub">Second touch message</span></div>
            <button class="mx" data-close="fupModal" aria-label="Close">&times;</button>
        </div>
        <div class="mb">
            <div class="lbl">Subject</div>
            <div class="subj" id="fupSubj"></div>
            <div class="lbl">Attachments</div>
            <div class="attach" id="fupAttach"></div>
            <div class="lbl" style="margin-top:14px">Message</div>
            <pre id="fupBody"></pre>
        </div>
        <div class="mf">
            <button class="btn btn-ghost" data-close="fupModal">Close</button>
            <button class="btn btn-success" id="fupSendBtn">Send follow-up</button>
        </div>
    </div>
</div>

<!-- Confirm Modal -->
<div class="modal-bg" id="cfmModal">
    <div class="modal modal-sm">
        <div class="mh"><h3 id="cfmTitle">Are you sure?</h3><button class="mx" data-close="cfmModal" aria-label="Close">&times;</button></div>
        <div class="mb"><p class="cfm-msg" id="cfmMsg"></p></div>
        <div class="mf">
            <button class="btn btn-ghost" id="cfmCancel">Cancel</button>
            <button class="btn btn-primary" id="cfmOk">Confirm</button>
        </div>
    </div>
</div>

<!-- Settings Modal -->
<div class="modal-bg" id="setModal">
    <div class="modal">
        <div class="mh">
            <div><h3>Settings</h3><span class="sub">SMTP delivery &amp; identity</span></div>
            <button class="mx" data-close="setModal" aria-label="Close">&times;</button>
        </div>
        <div class="mb">
            <div class="fg"><label class="fl" for="setHost">SMTP host</label><input class="fi" id="setHost" value="<?= htmlspecialchars($settings['gmail']['smtp_host']??'smtp.gmail.com') ?>"></div>
            <div class="fg"><label class="fl" for="setPort">SMTP port</label><input class="fi" id="setPort" type="number" value="<?= $settings['gmail']['smtp_port']??587 ?>"></div>
            <div class="fg"><label class="fl" for="setName">From name</label><input class="fi" id="setName" value="<?= htmlspecialchars($settings['gmail']['from_name']??'Noman Hafeez') ?>"></div>
            <div class="fg"><label class="fl" for="setQuota">Daily email quota</label><input class="fi" id="setQuota" type="number" min="1" value="<?= (int)($settings['quota']['limit']??EMAIL_QUOTA) ?>"></div>
            <div class="fg"><label class="fl" for="setTz">Quota day timezone</label><input class="fi" id="setTz" value="<?= htmlspecialchars($settings['timezone']??APP_TIMEZONE) ?>" placeholder="Asia/Karachi"><small class="fl-hint">The day counter (and quota) rolls over at midnight in this timezone. Current quota day: <?= htmlspecialchars(quota_day()) ?> (<?= htmlspecialchars(APP_TIMEZONE) ?>).</small></div>
            <div class="fg"><label class="fl">Sender account (active)</label><input class="fi" value="<?= htmlspecialchars(SMTP_USER) ?>" readonly style="opacity:.65"></div>
        </div>
        <div class="mf">
            <button class="btn btn-ghost" id="smtpBtn" onclick="testSmtp()">Test SMTP</button>
            <button class="btn btn-primary" id="saveBtn" onclick="saveSet()">Save changes</button>
        </div>
    </div>
</div>

<!-- Provenance (Writing AI-vs-Human) embedded view -->
<div class="modal-bg" id="provModal">
    <div class="modal modal-xl">
        <div class="mh">
            <div><h3>Writing Provenance</h3><span class="sub">AI vs human analysis of your documents</span></div>
            <button class="mx" data-close="provModal" aria-label="Close">&times;</button>
        </div>
        <div class="mb" style="padding:0;overflow:hidden">
            <iframe id="provFrame" src="about:blank" style="width:100%;height:78vh;border:0;background:var(--surface)" loading="lazy"></iframe>
        </div>
    </div>
</div>

<!-- Help Modal -->
<div class="modal-bg" id="helpModal">
    <div class="modal modal-sm">
        <div class="mh"><h3>Keyboard shortcuts</h3><button class="mx" data-close="helpModal" aria-label="Close">&times;</button></div>
        <div class="mb">
            <div style="display:grid;gap:10px;font-size:12.5px">
                <div style="display:flex;justify-content:space-between;gap:12px"><span><kbd>/</kbd> Focus search</span><span style="color:var(--muted)">Search professors, universities, emails, research</span></div>
                <div style="display:flex;justify-content:space-between;gap:12px"><span><kbd>m</kbd> Toggle map</span><span style="color:var(--muted)">Show/hide university atlas</span></div>
                <div style="display:flex;justify-content:space-between;gap:12px"><span><kbd>?</kbd> Show this help</span><span style="color:var(--muted)">Shortcuts & tips</span></div>
                <div style="display:flex;justify-content:space-between;gap:12px"><span><kbd>Esc</kbd> Close modal</span><span style="color:var(--muted)">Dismiss dialogs</span></div>
            </div>
            <div style="margin-top:14px;display:grid;gap:8px;font-size:12.5px">
                <div class="lbl" style="margin-bottom:2px">Power features</div>
                <div>• <b>Copy visible emails</b> / <b>Export CSV</b>: quickly grab or export the records currently shown.</div>
                <div>• <b>Focus: Follow-ups / Not sent</b>: jump to high-priority outreach queues.</div>
                <div>• <b>Map atlas</b>: filter by region/country and click pins to focus a university.</div>
                <div>• <b>Grid/List view</b> + <b>Sort</b>: switch layouts and reorder by name, university, or status.</div>
                <div>• <b>Preview, Send, Follow-up</b>: review messages, send individually or in batches, and track status.</div>
            </div>
            <p style="margin-top:12px;font-size:11.5px;color:var(--muted)">Tip: use “Show more” to load additional professors before exporting/copying if you want more records included.</p>
        </div>
        <div class="mf"><button class="btn btn-ghost" data-close="helpModal">Close</button></div>
    </div>
</div>

<div id="toasts"></div>

<!-- Back to top -->
<button class="back-to-top" id="backToTop" type="button" onclick="window.scrollTo({top:0,behavior:'smooth'})" aria-label="Back to top" title="Back to top">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m18 15-6-6-6 6"/></svg>
</button>

<!-- Batch Progress Bar -->
<div class="batch-wrap" id="batchBar" style="display:none" role="status" aria-live="polite" aria-label="Batch sending progress">
    <div class="batch-head">
        <div class="batch-icowrap" aria-hidden="true">
            <span class="batch-pulse"></span>
            <svg class="batch-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
        </div>
        <div class="batch-meta">
            <div class="batch-title-row">
                <span class="bar-text" id="batchText">Sending…</span>
                <span class="batch-pill" id="batchPill">Live</span>
            </div>
            <div class="batch-sub" id="batchStats">Preparing…</div>
        </div>
        <div class="batch-ring" id="batchPct">0%</div>
        <button class="batch-stop" type="button" onclick="stopBatch()" aria-label="Stop sending" title="Stop sending">
            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="6" y="6" width="12" height="12" rx="2.5"/></svg>
        </button>
        <button class="batch-close" type="button" onclick="dismissBatchBar()" aria-label="Dismiss" title="Dismiss">&times;</button>
    </div>
    <div class="batch-track"><div class="batch-fill" id="batchFill" style="width:0%"></div></div>
    <div class="batch-counts" aria-hidden="true">
        <span class="batch-chip batch-chip--ok" id="batchSent"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>0 sent</span>
        <span class="batch-chip batch-chip--fail" id="batchFail"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>0 failed</span>
        <span class="batch-chip batch-chip--left" id="batchLeft">0 left</span>
    </div>
    <div class="batch-log-wrap">
        <div class="batch-log-hd"><span>Activity</span><span class="batch-log-count" id="batchLogCount">0</span></div>
        <div class="batch-log" id="batchLog"></div>
    </div>
</div>

<script>
var UNI_GEO = <?= json_encode($mapGroups, $jsonFlags) ?>;
var TOTAL_UNIVERSITIES = <?= count($universities) ?>;
var ADM_TIMELINES = <?= json_encode(load_admission_timelines(), $jsonFlags) ?>;
var CURRENT_UNI = <?= json_encode($uniFilter, $jsonFlags) ?>;
var CURRENT_FILTER = <?= json_encode($filter, $jsonFlags) ?>;
var CURRENT_SEARCH = <?= json_encode($search, $jsonFlags) ?>;
var PAGE_SIZE = <?= (int)$PAGE_SIZE ?>;
var SMTP_USER_JS = <?= json_encode(SMTP_USER, $jsonFlags) ?>;
var EMAIL_QUOTA = <?= (int)EMAIL_QUOTA ?>;
var SENT_COUNT = <?= (int)$sentTodayCount ?>;
</script>
<script src="assets/leaflet/leaflet.js"></script>
<script src="assets/region_filter.js?v=3"></script>
<script src="assets/app.js?v=31"></script>
</body>
</html>


