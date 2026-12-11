<?php
/**
 * ภาพในซุ้มโค้ง 4 ช่องของส่วนบนหน้าแรก (เรียงจากซ้ายไปขวา) — คลิกแล้วขยายกลางจอ ไม่มีคำอธิบายใต้ภาพ
 *
 * เปลี่ยนภาพ: วางไฟล์ใหม่ใน assets/hero/ — file = ภาพแนวตั้งในซุ้ม · full = ภาพเต็มแนวนอนเมื่อคลิกขยาย
 * grow = ความกว้างเทียบกับซุ้มอื่น · alt = คำบรรยายสำหรับโปรแกรมอ่านหน้าจอ
 *
 * @return list<array{height:string, grow:string, delay:string, file:string, full:string, alt:string}>
 */
return [
    ['height' => '66%', 'grow' => '1.55', 'delay' => '.3s', 'file' => 'students-kitchen.jpg', 'full' => 'students-kitchen-wide.jpg',
        'alt' => 'นักเรียน นักศึกษาในครัวปฏิบัติการ'],
    ['height' => '95%', 'grow' => '1.65', 'delay' => '.45s', 'file' => 'royal-award.jpg', 'full' => 'royal-award-wide.jpg',
        'alt' => 'อาคารลายขิด สถานศึกษารางวัลพระราชทาน ประจำปีการศึกษา 2564'],
    ['height' => '84%', 'grow' => '1.28', 'delay' => '.6s', 'file' => 'heritage.jpg', 'full' => 'heritage-wide.jpg',
        'alt' => 'ภาพถ่ายเก่าเมื่อครั้งเป็นโรงเรียนช่างสตรีร้อยเอ็ด จุดกำเนิดของวิทยาลัย'],
    ['height' => '66%', 'grow' => '1.55', 'delay' => '.75s', 'file' => 'students-library.jpg', 'full' => 'students-library-wide.jpg',
        'alt' => 'นักเรียน นักศึกษาในห้องสมุดและห้องปฏิบัติการเครื่องดื่ม'],
];
