<?php
/**
 * ภาพในซุ้มโค้ง 4 ช่องของส่วนบนหน้าแรก (เรียงจากซ้ายไปขวา) — ไม่มีคำอธิบายใต้ภาพ
 *
 * เปลี่ยนภาพ: วางไฟล์ใหม่ใน assets/hero/ แล้วแก้ file, position (จุดที่ต้องการให้อยู่กลางซุ้ม)
 * grow = ความกว้างเทียบกับซุ้มอื่น · alt = คำบรรยายสำหรับโปรแกรมอ่านหน้าจอ
 *
 * @return list<array{height:string, grow:string, delay:string, alt:string, file:string, position:string}>
 */
return [
    ['height' => '66%',  'grow' => '1.25', 'delay' => '.3s',  'file' => 'students-library.jpg', 'position' => '50% 50%',
        'alt' => 'นักเรียน นักศึกษาในห้องสมุด'],
    ['height' => '92%',  'grow' => '1.5', 'delay' => '.45s', 'file' => 'royal-award.jpg', 'position' => '50% 50%',
        'alt' => 'อาคารลายขิด สถานศึกษารางวัลพระราชทาน ประจำปีการศึกษา 2564'],
    ['height' => '80%',  'grow' => '1', 'delay' => '.6s',  'file' => 'heritage.jpg', 'position' => '50% 50%',
        'alt' => 'ภาพถ่ายเก่าเมื่อครั้งเป็นโรงเรียนช่างสตรีร้อยเอ็ด จุดกำเนิดของวิทยาลัย'],
    ['height' => '66%',  'grow' => '1.25', 'delay' => '.75s', 'file' => 'students-kitchen.jpg', 'position' => '50% 50%',
        'alt' => 'นักเรียน นักศึกษาในครัวปฏิบัติการ'],
];
