<?php
// ตัวอย่างไฟล์ตั้งค่า — ปกติ install.php จะสร้าง config/config.php ให้อัตโนมัติ
// ถ้าต้องการตั้งค่าเอง: คัดลอกเป็น config.php แล้วแก้ค่า จากนั้นรัน install.php เพื่อสร้างตารางและผู้ดูแล
return [
    'app' => [
        'name'     => 'วิทยาลัยอาชีวศึกษาร้อยเอ็ด',
        'timezone' => 'Asia/Bangkok',
        'debug'    => false,      // true = แสดงข้อผิดพลาดบนหน้าจอ (ห้ามเปิดบนเซิร์ฟเวอร์จริง)
        'self_update' => true,    // false = ปิดปุ่มอัปเดตระบบจาก git ในหน้าจัดการ
        'base_url' => '',         // เว้นว่าง = ตรวจหาอัตโนมัติ เช่น '/rvc.web'
        // 'trusted_proxies' => ['192.168.100.1'],  // IP ของพร็อกซี/Cloudflare Tunnel ที่ให้เชื่อ CF-Connecting-IP (ไม่ระบุ = IP ภายในทั้งหมด)
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'rvc_web',
        'user' => 'rvc_web',
        'pass' => '',
    ],
    // เข้าสู่ระบบและซิงค์รายชื่อผู้ใช้ผ่าน RVC-ONE (ไม่ใส่ = ปิด) — ค่าอื่นมีค่าเริ่มต้นใน app/RvcOne.php
    // 'oa' => [
    //     'client_secret' => '',      // คัดลอกจากหน้าแก้ไขแอปใน RVC-ONE หรือใช้ตัวแปรแวดล้อม OA_CLIENT_SECRET (ต้องมีทั้งในเว็บและ cron)
    //     'sync_types'    => 'staff', // staff | student | all
    // ],
];
