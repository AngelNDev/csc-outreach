<?php
declare(strict_types=1);

/**
 * The embedded SQLite dataset holds ~470k professor records. Rendering the
 * dashboard requires well over PHP's default 512M, so raise the limit at
 * runtime as well (run.bat also passes -d memory_limit=1024M). Only ever
 * raise it; an explicitly unlimited/ larger limit is left untouched.
 */
if (function_exists('ini_set')) {
    $cscMemLimit = trim((string) ini_get('memory_limit'));
    if ($cscMemLimit !== '' && $cscMemLimit !== '-1'
        && preg_match('/^(\d+(?:\.\d+)?)\s*([kmg])?$/i', $cscMemLimit, $cscMemMatch)) {
        $cscMemFactor = ['k' => 1024, 'm' => 1048576, 'g' => 1073741824];
        $cscMemBytes = (float) $cscMemMatch[1] * ($cscMemFactor[strtolower($cscMemMatch[2] ?? 'm')] ?? 1);
        if ($cscMemBytes < 1024 * 1048576) @ini_set('memory_limit', '1024M');
    }
}
@set_time_limit(0);

define('APP_NAME', 'CSC Outreach 2');
define('APP_DIR', __DIR__ . '/..');

$credFile = APP_DIR . '/php_credential.txt';
$GLOBALS['CRED'] = ['email' => '', 'password' => ''];

if (file_exists($credFile)) {
    $txt = file_get_contents($credFile);
    foreach (explode("\n", $txt) as $line) {
        $line = trim($line);
        if (preg_match('/gmail\s*email\s*[:=]\s*(\S+)/i', $line, $m)) {
            $GLOBALS['CRED']['email'] = trim($m[1], ',');
        }
        if (preg_match('/app\s+password\s*[:=]\s*(.+)$/i', $line, $m)) {
            $GLOBALS['CRED']['password'] = trim($m[1]);
        }
    }
    $GLOBALS['CRED']['password'] = preg_replace('/\s+/', '', $GLOBALS['CRED']['password']);
}

foreach (['CSC_SMTP_EMAIL' => 'email', 'CSC_SMTP_PASS' => 'password'] as $env => $key) {
    if (getenv($env)) $GLOBALS['CRED'][$key] = getenv($env);
}

define('DATA_DIR', APP_DIR . '/data');
// SQLite-only build: no professors.json mirror. Kept for backwards-compatible
// call sites only; no file is ever written to it.
define('DATASET_FILE', DATA_DIR . '/professors.json');
define('APP_DB', DATA_DIR . '/app.db');
define('ATTACHMENTS_DIR', APP_DIR . '/csc_email_attachments');

// Embedded SQLite database; import/export shim keeps the app fully functional without MySQL.
require_once __DIR__ . '/database.php';
db(); // ensure SQLite schema exists (SQLite is the sole data store)

require_once __DIR__ . '/settings.php';
$appSettings = load_settings();

// Day boundary for the daily email quota follows the operator's timezone, not
// the server's. Without this the quota keeps counting yesterday's sends after
// the local midnight and blocks sending until the server's day rolls over.
$appTz = trim((string) ($appSettings['timezone'] ?? 'Asia/Karachi'));
if ($appTz === '' || !in_array($appTz, timezone_identifiers_list(), true)) {
    $appTz = 'Asia/Karachi';
}
define('APP_TIMEZONE', $appTz);
date_default_timezone_set(APP_TIMEZONE);

// Primary sender only.
if (empty($GLOBALS['CRED']['email']) && !empty($appSettings['gmail']['email'])) {
    $GLOBALS['CRED']['email'] = $appSettings['gmail']['email'];
}
if (empty($GLOBALS['CRED']['password']) && !empty($appSettings['gmail']['password'])) {
    $GLOBALS['CRED']['password'] = preg_replace('/\s+/', '', (string)$appSettings['gmail']['password']);
}

define('SMTP_HOST', $appSettings['gmail']['smtp_host'] ?? 'smtp.gmail.com');
define('SMTP_PORT', (int) ($appSettings['gmail']['smtp_port'] ?? 587));
define('SMTP_USER', $GLOBALS['CRED']['email']);
define('SMTP_PASS', $GLOBALS['CRED']['password']);
define('FROM_EMAIL', $GLOBALS['CRED']['email']);
define('FROM_NAME', $appSettings['gmail']['from_name'] ?? 'Noman Hafeez');
define('EMAIL_QUOTA', (int) ($appSettings['quota']['limit'] ?? 250));
define('SENDER_ACCOUNT', 'primary');
define('SEND_QUOTA', EMAIL_QUOTA);
define('MAIL_QUOTA', EMAIL_QUOTA);

function cred_ready(): bool {
    return !empty(SMTP_USER) && !empty(SMTP_PASS);
}
