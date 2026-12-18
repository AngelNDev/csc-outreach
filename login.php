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
        $error = 'The username or password you entered is incorrect.';
    }
}

$csrf = auth_csrf_token();
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in · CSC Outreach</title>
  <style>
    :root{
      --paper:#f6f8f6; --ink:#1a2521; --muted:#66756f; --line:#d9e2dc;
      --green:#1f5f43; --green-2:#277252; --green-soft:#edf5f1;
      --danger:#b54a42; --danger-bg:#fbf2f1;
    }
    *{box-sizing:border-box}
    html,body{margin:0;min-height:100%}
    body{
      min-height:100vh; display:grid; grid-template-columns:minmax(0,1.1fr) minmax(0,.9fr);
      font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,sans-serif;
      color:var(--ink); background:var(--paper);
      -webkit-font-smoothing:antialiased; text-rendering:optimizeLegibility;
    }
    .panel{
      padding:48px; display:flex; flex-direction:column; justify-content:space-between;
      background:
        radial-gradient(900px 420px at 10% -5%, rgba(39,114,82,.10), transparent 70%),
        linear-gradient(180deg,#f8fbf9 0%, #eef4f0 100%);
      border-right:1px solid var(--line);
      min-height:100vh;
    }
    .brand{display:flex; align-items:center; gap:14px;}
    .mark{
      width:44px; height:44px; border-radius:14px;
      background:linear-gradient(180deg,#2f7a59 0%, #1f5f43 100%);
      color:#fff; display:grid; place-items:center;
      box-shadow:0 8px 18px -10px rgba(31,95,67,.7);
    }
    .mark svg{width:20px;height:20px}
    .brand-name{font-size:14px; font-weight:800; letter-spacing:.01em; color:#17211d;}
    .brand-sub{display:block; font-size:11px; color:var(--muted); margin-top:2px; letter-spacing:.04em;}
    .hero{max-width:620px; padding:40px 0;}
    .eyebrow{display:inline-flex; align-items:center; gap:10px; font-size:11px; font-weight:800; letter-spacing:.16em; text-transform:uppercase; color:var(--green); margin-bottom:18px;}
    .eyebrow::before{content:""; width:22px; height:1px; background:#8fb3a0;}
    h1{margin:0; font-family:Fraunces,Georgia,"Times New Roman",serif; font-size:clamp(36px,4.6vw,58px); line-height:1.06; letter-spacing:-.03em; font-weight:600; color:#121a17; max-width:700px;}
    .lead{margin:18px 0 0; font-size:16px; line-height:1.8; color:#5f6f68; max-width:560px;}
    .points{display:grid; gap:14px; margin-top:34px; max-width:520px;}
    .point{display:flex; gap:12px; align-items:flex-start; font-size:14px; color:#41514b; line-height:1.65;}
    .point svg{width:18px;height:18px; color:var(--green); flex-shrink:0; margin-top:2px;}
    .panel-foot{font-size:12px; color:#74837c;}
    .auth{display:flex; align-items:center; justify-content:center; padding:48px 24px; background:#fbfcfa;}
    .card{width:100%; max-width:440px; padding:10px 0;}
    .card h2{margin:0; font-size:28px; line-height:1.15; letter-spacing:-.02em; font-weight:700; color:#121a17;}
    .card .sub{margin:10px 0 28px; font-size:14px; line-height:1.7; color:var(--muted);}
    label{display:block; margin:0 0 8px; font-size:12px; font-weight:700; color:#2b3834;}
    .field{margin-bottom:16px;}
    input{
      width:100%; height:48px; padding:0 14px; border-radius:12px; border:1px solid var(--line);
      background:#fff; color:var(--ink); font:inherit; font-size:14px;
      transition:border-color .18s ease, box-shadow .18s ease;
    }
    input:focus{outline:none; border-color:#9fc0ad; box-shadow:0 0 0 4px rgba(39,114,82,.08);}
    .btn{
      margin-top:10px; width:100%; height:48px; border:0; border-radius:12px;
      background:var(--green); color:#fff; font:inherit; font-size:14px; font-weight:700;
      cursor:pointer; box-shadow:0 10px 20px -14px rgba(31,95,67,.8);
      transition:background .18s ease, transform .18s ease;
    }
    .btn:hover{background:#194f38; transform:translateY(-1px);}
    .btn:active{transform:translateY(0);}
    .err{
      margin:0 0 18px; padding:12px 14px; border-radius:12px;
      background:var(--danger-bg); color:var(--danger); border:1px solid #f0d6d4;
      font-size:13px; line-height:1.6;
    }
    .meta{margin-top:22px; font-size:12px; color:#7a8882;}
    @media (max-width: 980px){
      body{grid-template-columns:1fr;}
      .panel{min-height:auto; padding:28px 24px; border-right:0; border-bottom:1px solid var(--line);}
      .hero{padding:28px 0 10px;}
      .auth{padding:28px 24px 40px;}
    }
  </style>
</head>
<body>
  <section class="panel" aria-label="CSC Outreach">
    <div class="brand">
      <div class="mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/></svg>
      </div>
      <div>
        <div class="brand-name">CSC Outreach</div>
        <span class="brand-sub">Research contact workspace</span>
      </div>
    </div>
    <div class="hero">
      <span class="eyebrow">Secure workspace</span>
      <h1>Professional outreach, organized in one place.</h1>
      <p class="lead">Manage faculty contacts, track responses, and follow up with clarity. Your dashboard keeps the important work visible and easy to act on.</p>
      <div class="points">
        <div class="point"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg><span>Verified contact records with status, history, and next actions.</span></div>
        <div class="point"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg><span>Fast filtering and follow-up tracking built for daily outreach.</span></div>
        <div class="point"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V7l-8-4-8 4v5c0 6 8 10 8 10Z"/></svg><span>Protected access for your workspace and sending tools.</span></div>
      </div>
    </div>
    <div class="panel-foot">CSC Outreach &middot; Private dashboard</div>
  </section>

  <main class="auth">
    <div class="card">
      <h2>Sign in</h2>
      <p class="sub">Use your workspace credentials to continue.</p>
      <?php if ($error): ?>
        <div class="err" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <form method="post" action="login.php" autocomplete="on">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="next" value="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">
        <div class="field">
          <label for="username">Username</label>
          <input id="username" name="username" type="text" autocomplete="username" required autofocus spellcheck="false">
        </div>
        <div class="field">
          <label for="password">Password</label>
          <input id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <button class="btn" type="submit">Continue to dashboard</button>
      </form>
      <div class="meta">Authorized access only.</div>
    </div>
  </main>
</body>
</html>
