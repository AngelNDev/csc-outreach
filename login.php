<?php
require_once __DIR__ . '/src/config.php';
require_once __DIR__ . '/src/auth.php';

auth_start_session();
if (auth_logged_in()) {
    header('Location: index.php');
    exit;
}

$error = '';
$next = (string) ($_GET['next'] ?? $_POST['next'] ?? 'index.php');
if (!preg_match('/^[a-zA-Z0-9_\/\.\-?=&%]*$/', $next) || str_starts_with($next, '//')) {
    $next = 'index.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $token = (string) ($_POST['csrf'] ?? '');
    if (!auth_csrf_check($token)) {
        $error = 'Security check failed. Please refresh and try again.';
    } elseif (auth_login($username, $password)) {
        header('Location: ' . $next);
        exit;
    } else {
        $error = 'Invalid username or password.';
    }
}

$csrf = auth_csrf_token();
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in - CSC Outreach</title>
  <style>
    :root { --bg:#f6f7fb; --surface:#fff; --border:#dce2ee; --text:#172033; --muted:#667085; --primary:#2f6b4f; --danger:#b42318; --danger-bg:#fdecec; }
    * { box-sizing: border-box; }
    body { margin:0; min-height:100vh; display:grid; place-items:center; padding:24px; font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background:linear-gradient(180deg,#f3f7f5 0%, var(--bg) 100%); color:var(--text); }
    .card { width:100%; max-width:420px; background:var(--surface); border:1px solid var(--border); border-radius:16px; padding:28px; box-shadow:0 8px 24px rgba(23,32,51,.06); }
    .brand { display:flex; align-items:center; gap:12px; margin-bottom:20px; }
    .logo { width:42px; height:42px; border-radius:12px; background:#e8f2ec; color:var(--primary); display:grid; place-items:center; font-weight:800; }
    h1 { margin:0; font-size:22px; line-height:1.2; }
    p.sub { margin:6px 0 0; color:var(--muted); font-size:13px; }
    label { display:block; margin:14px 0 6px; font-size:13px; font-weight:600; }
    input { width:100%; padding:12px 13px; border:1px solid var(--border); border-radius:10px; font:inherit; color:var(--text); background:#fff; }
    input:focus { outline:none; border-color:var(--primary); box-shadow:0 0 0 3px rgba(47,107,79,.10); }
    .btn { margin-top:20px; width:100%; padding:12px 14px; border:0; border-radius:10px; background:var(--primary); color:#fff; font:inherit; font-weight:700; cursor:pointer; }
    .btn:hover { filter:brightness(.97); }
    .err { margin-top:14px; padding:10px 12px; border-radius:10px; background:var(--danger-bg); color:var(--danger); font-size:13px; border:1px solid #f3c7c7; }
    .meta { margin-top:18px; font-size:12px; color:var(--muted); text-align:center; }
  </style>
</head>
<body>
  <main class="card">
    <div class="brand">
      <div class="logo">CSC</div>
      <div>
        <h1>Sign in</h1>
        <p class="sub">CSC Outreach dashboard</p>
      </div>
    </div>
    <?php if ($error): ?>
      <div class="err" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <form method="post" action="login.php" autocomplete="on">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="next" value="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">
      <label for="username">Username</label>
      <input id="username" name="username" type="text" autocomplete="username" required autofocus>
      <label for="password">Password</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
      <button class="btn" type="submit">Sign in</button>
    </form>
    <div class="meta">Protected access</div>
  </main>
</body>
</html>
