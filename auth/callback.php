<?php
declare(strict_types=1);

/*
 * รับผลการเข้าสู่ระบบจาก RVC-ONE (redirect_uri ที่ลงทะเบียนไว้ — ห้ามย้ายไฟล์นี้)
 *   POST token_id, token_key, state · GET ?error=access_denied เมื่อผู้ใช้ไม่อนุญาต
 * ไม่ใช้ CSRF token ของเว็บเพราะมาจากโดเมนอื่น — ใช้ state และการตรวจโทเคนฝั่งเซิร์ฟเวอร์แทน
 */
define('NO_SESSION', true);   // เปิด session เมื่อเข้าสู่ระบบสำเร็จเท่านั้น
require dirname(__DIR__) . '/app/bootstrap.php';

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

function sso_stop(int $code, string $title, string $msg): never
{
    http_response_code($code);
    ?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="<?= e(url('assets/admin.css')) ?>?v=8">
</head>
<body class="login">
<main class="login-box"><div class="card">
  <h1><?= e($title) ?></h1>
  <p><?= e($msg) ?></p>
  <p><a class="btn block" href="<?= e(url('admin/login.php')) ?>">กลับไปหน้าเข้าสู่ระบบ</a></p>
  <p class="mute small" style="margin:14px 0 0"><a href="<?= e(url()) ?>">← กลับหน้าเว็บไซต์</a></p>
</div></main>
</body>
</html>
<?php
    exit;
}

$field = fn (string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';

[$state, $next] = RvcOne::takeState();
if (!RvcOne::ssoEnabled()) {
    sso_stop(503, 'ยังไม่เปิดใช้งาน', 'ยังไม่ได้เปิดใช้การเข้าสู่ระบบผ่าน RVC-ONE');
}
if (!is_post()) {
    if (input('error') === 'access_denied') {
        sso_stop(200, 'ยกเลิกการเข้าสู่ระบบ', 'คุณไม่ได้อนุญาตให้เว็บไซต์ใช้ข้อมูลจาก RVC-ONE จึงยังไม่ได้เข้าสู่ระบบ');
    }
    sso_stop(400, 'เข้าสู่ระบบไม่สำเร็จ', 'กรุณาเริ่มเข้าสู่ระบบใหม่จากหน้าเข้าสู่ระบบ');
}
if (!RvcOne::stateOk($state, $field('state'))) {
    sso_stop(400, 'คำขอหมดอายุ', 'คำขอเข้าสู่ระบบหมดอายุหรือไม่ถูกต้อง กรุณาเริ่มใหม่อีกครั้ง');
}
try {
    $user = RvcOne::verify($field('token_id'), $field('token_key'));
} catch (RuntimeException $ex) {
    log_error('SSO RVC-ONE: ' . $ex->getMessage());
    sso_stop(401, 'เข้าสู่ระบบไม่สำเร็จ', 'ตรวจสอบกับ RVC-ONE ไม่ได้ในขณะนี้ กรุณาลองใหม่ หรือเข้าด้วยชื่อผู้ใช้และรหัสผ่านของเว็บ');
}
if ($user === null) {
    sso_stop(401, 'เข้าสู่ระบบไม่สำเร็จ', 'ข้อมูลจาก RVC-ONE หมดอายุหรือไม่ถูกต้อง กรุณาเข้าสู่ระบบใหม่');
}
$uid = RvcOne::account($user);
if ($uid === null) {
    sso_stop(403, 'ยังไม่มีสิทธิ์ใช้งาน', 'ยืนยันตัวตนกับ RVC-ONE แล้ว แต่บัญชีนี้ยังไม่ได้รับสิทธิ์ในระบบจัดการเว็บไซต์ กรุณาติดต่อผู้ดูแลเว็บไซต์');
}
Auth::startSession();
Auth::login($uid);
redirect(Auth::landing($next));
