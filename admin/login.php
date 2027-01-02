<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

header('X-Frame-Options: DENY');
if (Auth::user()) {
    redirect(url('admin/index.php'));
}
Csrf::verify();

$ssoOnly = Auth::ssoOnly();
$local   = !$ssoOnly || input('local') === '1' || is_post();   // แสดงช่องรหัสผ่าน
$error = null;
$username = '';
if (is_post()) {
    $username = input('username');
    $next = $_SESSION['after_login'] ?? null;
    $res = Auth::attempt($username, (string) ($_POST['password'] ?? ''));
    if ($res === true) {
        redirect(Auth::landing($next));
    }
    $error = $res;
}
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>เข้าสู่ระบบ · ระบบจัดการเว็บไซต์</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anuphan:wght@500;600&family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="<?= e(url('assets/admin.css')) ?>?v=6">
<link rel="icon" type="image/png" href="<?= e(url('assets/seal.png')) ?>">
</head>
<body class="login">
<main class="login-box">
  <div class="brand"><img class="seal" src="<?= e(url('assets/seal.png')) ?>" alt="ตราสำนักงานคณะกรรมการการอาชีวศึกษา"><div class="hd"><?= e(Settings::get('site_name')) ?><br><span>ระบบจัดการเว็บไซต์</span></div></div>
  <form method="post" class="card">
    <h1><?= $ssoOnly && $local ? 'เข้าสู่ระบบสำหรับผู้ดูแลระบบ' : 'เข้าสู่ระบบ' ?></h1>
    <?php if ($error): ?><div class="msg err" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php foreach (take_flashes() as $f): ?><div class="msg <?= e($f['type']) ?>"><?= e($f['msg']) ?></div><?php endforeach; ?>
    <?php if ($local): ?>
    <?php if ($ssoOnly): ?><p class="hint">ทางเข้าสำรองเมื่อ RVC-ONE มีปัญหา ใช้ได้เฉพาะผู้ดูแลระบบ</p><input type="hidden" name="local" value="1"><?php endif; ?>
    <?= Csrf::field() ?>
    <label class="f" for="u">ชื่อผู้ใช้</label>
    <input id="u" name="username" value="<?= e($username) ?>" autocomplete="username" required autofocus>
    <label class="f" for="p">รหัสผ่าน</label>
    <input id="p" type="password" name="password" autocomplete="current-password" required>
    <button class="btn block" type="submit">เข้าสู่ระบบ</button>
    <?php endif; ?>
    <?php if (RvcOne::ssoEnabled()): ?><p style="margin:12px 0 0"><a class="btn <?= $local ? 'ghost ' : '' ?>block" href="<?= e(url('auth/login.php')) ?>">ลงชื่อเข้าใช้ผ่านระบบ RVC-ONE</a></p><?php endif; ?>
    <?php if (!$local): ?><p class="small" style="margin:14px 0 0"><a href="<?= e(url('admin/login.php', ['local' => 1])) ?>">ผู้ดูแลระบบ: เข้าด้วยชื่อผู้ใช้และรหัสผ่าน</a></p><?php endif; ?>
    <p class="mute small" style="margin:14px 0 0"><a href="<?= e(url()) ?>">← กลับหน้าเว็บไซต์</a></p>
  </form>
</main>
</body>
</html>
