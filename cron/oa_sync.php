<?php
declare(strict_types=1);

// ซิงค์รายชื่อผู้ใช้จาก RVC-ONE — ตั้ง cron ด้วยบัญชีเดียวกับเว็บ เช่น ทุกชั่วโมง:
//   17 * * * * php /path/to/web/cron/oa_sync.php
// ปกติดึงเฉพาะที่เปลี่ยนตั้งแต่รอบก่อน · ใส่ --full เพื่อดึงทั้งหมดใหม่
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('NO_SESSION', true);
require dirname(__DIR__) . '/app/bootstrap.php';

set_time_limit(0);
if (!RvcOne::ready()) {
    fwrite(STDERR, "ยังไม่ได้ติดตั้ง migration ของ RVC-ONE\n");
    exit(1);
}
try {
    $r = RvcOne::sync(in_array('--full', $argv, true));
} catch (RuntimeException $ex) {
    fwrite(STDERR, 'ผิดพลาด: ' . $ex->getMessage() . "\n");
    exit(1);
}
if ($r === null) {
    echo "มีรอบซิงค์อื่นกำลังทำงานอยู่\n";
    exit(0);
}
printf("%s: ได้รับ %d · เพิ่ม %d · อัปเดต %d · ระงับ %d · ปิดบัญชีเว็บ %d (%d วินาที)\n",
    $r['mode'], $r['received'], $r['added'], $r['updated'], $r['suspended'], $r['disabled'], $r['seconds']);
if ($r['kept_admin']) {
    echo "คำเตือน: ผู้ดูแลคนเดียวที่เหลือถูกระงับใน RVC-ONE แต่ยังไม่ปิดบัญชีเว็บ\n";
}
