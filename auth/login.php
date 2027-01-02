<?php
declare(strict_types=1);

/* เริ่มเข้าสู่ระบบผ่าน RVC-ONE — ใช้เป็น "URL เริ่ม SSO ของแอป" ใน RVC-ONE ด้วย */
require dirname(__DIR__) . '/app/bootstrap.php';

header('Cache-Control: no-store');
if (Auth::user()) {
    redirect(url('admin/index.php'));
}
if (!RvcOne::ssoEnabled()) {
    flash('err', 'ยังไม่ได้เปิดใช้การเข้าสู่ระบบผ่าน RVC-ONE');
    redirect(url('admin/login.php'));
}
$next = $_SESSION['after_login'] ?? null;
redirect(RvcOne::begin(is_string($next) ? $next : null));
