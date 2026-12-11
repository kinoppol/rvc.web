<?php
declare(strict_types=1);

/**
 * ปรับแผนกวิชาให้ตรงกับเว็บไซต์เดิม (www.rvc.ac.th — เมนูแผนกวิชา และหน้า /curriculum/grade-2, grade-3, grade-4)
 *
 * - แผนกเดิมคง id/slug ไว้ ข่าวและผู้ใช้ที่ผูกอยู่จึงไม่หาย · คำแนะนำที่แก้ไว้แล้วจะไม่ถูกเขียนทับ
 * - แผนกที่ไม่มีจริงถูกซ่อน (ไม่ลบ) เปิดกลับได้จากระบบจัดการ › เว็บไซต์ย่อยหน่วยงาน
 */
return new class {
    public string $description = 'ปรับแผนกวิชาและหลักสูตรที่เปิดสอนให้ตรงกับเว็บไซต์เดิม';

    private const BACHELOR = 'จัดการเรียนการสอนระบบทวิภาคีร่วมกับสถานประกอบการ เป็นหลักสูตรของสถาบันการอาชีวศึกษาภาคตะวันออกเฉียงเหนือ 3 รับผู้กำลังศึกษาหรือสำเร็จการศึกษาระดับ ปวส. ตรงตามสาขาที่เปิดรับ';

    /** [slug, ชื่อ, ชื่ออังกฤษ, กลุ่ม, ปวช., ปวส., ป.ตรี] — null = ไม่เปิดระดับนั้น */
    private const DEPARTMENTS = [
        ['accounting', 'การบัญชี', 'DEPARTMENT OF ACCOUNTING', 'biz', 'การบัญชี', 'การบัญชี', null],
        ['marketing', 'การตลาด', 'DEPARTMENT OF MARKETING', 'biz', 'การตลาด', 'การตลาด', null],
        ['retail', 'ธุรกิจค้าปลีก', 'DEPARTMENT OF RETAIL BUSINESS', 'biz', null, 'การจัดการธุรกิจค้าปลีก', null],
        ['logistics', 'การจัดการโลจิสติกส์', 'DEPARTMENT OF LOGISTICS MANAGEMENT', 'biz', null, 'การจัดการโลจิสติกส์และซัพพลายเชน', null],
        ['digital-business-technology', 'เทคโนโลยีธุรกิจดิจิทัล', 'DEPARTMENT OF DIGITAL BUSINESS TECHNOLOGY', 'biz', 'คอมพิวเตอร์ธุรกิจ', 'เทคโนโลยีธุรกิจดิจิทัล', null],
        ['food-nutrition', 'อาหารและโภชนาการ', 'DEPARTMENT OF FOOD AND NUTRITION', 'home', 'อาหารและโภชนาการ', 'อาหารและโภชนาการ', null],
        ['home-economics', 'คหกรรมศาสตร์', 'DEPARTMENT OF HOME ECONOMICS', 'home', 'คหกรรมศาสตร์', 'การบริหารงานคหกรรมศาสตร์', null],
        ['fashion-textile', 'แฟชั่นและสิ่งทอ', 'DEPARTMENT OF FASHION AND TEXTILES', 'home', 'แฟชั่นและสิ่งทอ', 'เทคโนโลยีแฟชั่นและสิ่งทอ', null],
        ['fine-arts', 'วิจิตรศิลป์', 'DEPARTMENT OF FINE ARTS', 'art', 'วิจิตรศิลป์', null, null],
        ['design', 'ออกแบบ', 'DEPARTMENT OF DESIGN', 'art', 'การออกแบบ', 'การออกแบบ', null],
        ['computer-graphics', 'คอมพิวเตอร์กราฟิก', 'DEPARTMENT OF COMPUTER GRAPHICS', 'art', 'คอมพิวเตอร์กราฟิก', 'ดิจิทัลกราฟิก', null],
        ['hotel', 'การโรงแรม', 'DEPARTMENT OF HOTEL', 'tour', 'การโรงแรม', 'การโรงแรม', null],
        ['tourism', 'การท่องเที่ยว', 'DEPARTMENT OF TOURISM', 'tour', 'การท่องเที่ยว', 'การท่องเที่ยว', null],
        ['information-technology', 'เทคโนโลยีสารสนเทศ', 'DEPARTMENT OF INFORMATION TECHNOLOGY', 'it', null, 'เทคโนโลยีสารสนเทศ', null],
        ['general-education', 'สามัญสัมพันธ์', 'DEPARTMENT OF GENERAL EDUCATION', 'gen', null, null, null],
        ['bachelor-accounting', 'ภาควิชาการบัญชี', 'BACHELOR OF TECHNOLOGY IN ACCOUNTING', 'bac', null, null, 'การบัญชี'],
        ['bachelor-marketing', 'ภาควิชาการตลาด', 'BACHELOR OF TECHNOLOGY IN MARKETING', 'bac', null, null, 'การตลาด'],
        ['bachelor-business-computer', 'ภาควิชาคอมพิวเตอร์ธุรกิจ', 'BACHELOR OF TECHNOLOGY IN BUSINESS COMPUTER', 'bac', null, null, 'คอมพิวเตอร์ธุรกิจ'],
    ];

    /** แผนกในข้อมูลตั้งต้นที่ไม่มีในวิทยาลัย */
    private const NOT_EXIST = ['digital-office', 'beauty-business'];

    private const CURRICULUM = <<<'TXT'
        ## ระดับประกาศนียบัตรวิชาชีพ (ปวช.)
        รับผู้กำลังศึกษาหรือสำเร็จการศึกษาชั้นมัธยมศึกษาปีที่ 3 หรือเทียบเท่า

        - คหกรรม: แฟชั่นและสิ่งทอ, คหกรรมศาสตร์, อาหารและโภชนาการ
        - ศิลปกรรม: วิจิตรศิลป์, การออกแบบ, คอมพิวเตอร์กราฟิก
        - บริหารธุรกิจ: การบัญชี, การตลาด, คอมพิวเตอร์ธุรกิจ
        - อุตสาหกรรมการท่องเที่ยว: การโรงแรม, การท่องเที่ยว

        ## ระดับประกาศนียบัตรวิชาชีพชั้นสูง (ปวส.)
        รับผู้กำลังศึกษาหรือสำเร็จการศึกษาชั้นมัธยมศึกษาปีที่ 6 หรือเทียบเท่า

        - คหกรรม: เทคโนโลยีแฟชั่นและสิ่งทอ, อาหารและโภชนาการ, การบริหารงานคหกรรมศาสตร์
        - ศิลปกรรม: การออกแบบ, ดิจิทัลกราฟิก
        - บริหารธุรกิจ: การบัญชี, การตลาด, การจัดการธุรกิจค้าปลีก, การจัดการโลจิสติกส์และซัพพลายเชน, เทคโนโลยีธุรกิจดิจิทัล
        - อุตสาหกรรมการท่องเที่ยว: การโรงแรม, การท่องเที่ยว
        - เทคโนโลยีสารสนเทศและการสื่อสาร: เทคโนโลยีสารสนเทศ

        ## ระดับปริญญาตรี
        หลักสูตรของสถาบันการอาชีวศึกษาภาคตะวันออกเฉียงเหนือ 3 จัดการเรียนการสอนระบบทวิภาคีร่วมกับสถานประกอบการ รับผู้กำลังศึกษาหรือสำเร็จการศึกษาระดับ ปวส. ตรงตามสาขาที่เปิดรับ

        - บริหารธุรกิจ: การบัญชี, การตลาด, คอมพิวเตอร์ธุรกิจ
        TXT;

    public function up(PDO $db): void
    {
        $db->exec('ALTER TABLE units ADD COLUMN IF NOT EXISTS levels VARCHAR(120) NULL AFTER contact');
        $st = $db->prepare("INSERT INTO units (slug, name, name_en, kind, group_key, intro, levels, sort) VALUES (?,?,?,'department',?,?,?,?)
            ON DUPLICATE KEY UPDATE name = VALUES(name), kind = VALUES(kind), group_key = VALUES(group_key), sort = VALUES(sort), is_active = 1,
                name_en = IF(name_en = '', VALUES(name_en), name_en),
                intro   = IF(COALESCE(TRIM(intro), '') = '', VALUES(intro), intro),
                levels  = COALESCE(levels, VALUES(levels))");
        foreach (self::DEPARTMENTS as $i => [$slug, $name, $en, $group, $voc, $high, $bach]) {
            $levels = implode(', ', array_keys(array_filter(['ปวช.' => $voc, 'ปวส.' => $high, 'ปริญญาตรี' => $bach])));
            if ($bach !== null) {
                $levels .= ', ทวิภาคี';
            }
            $st->execute([$slug, $name, $en, $group, $this->intro($voc, $high, $bach), $levels, $i + 1]);
        }
        $db->prepare('UPDATE units SET is_active = 0 WHERE slug IN (?, ?)')->execute(self::NOT_EXIST);
        $db->prepare("UPDATE pages SET body = ? WHERE slug = 'curriculum' AND body LIKE '[เนื้อหาหน้า%'")->execute([self::CURRICULUM]);
    }

    public function down(PDO $db): void
    {
        $new = ['retail', 'logistics', 'fine-arts', 'design', 'computer-graphics', 'general-education', 'bachelor-accounting', 'bachelor-marketing', 'bachelor-business-computer'];
        $db->prepare('DELETE FROM units WHERE slug IN (' . implode(',', array_fill(0, count($new), '?')) . ')')->execute($new);
        $db->exec("UPDATE units SET group_key = 'it' WHERE slug = 'digital-business-technology'");
        $db->prepare('UPDATE units SET is_active = 1 WHERE slug IN (?, ?)')->execute(self::NOT_EXIST);
        $db->exec('ALTER TABLE units DROP COLUMN IF EXISTS levels');
    }

    private function intro(?string $voc, ?string $high, ?string $bach): string
    {
        $list = [];
        if ($voc !== null) {
            $list[] = '- ประกาศนียบัตรวิชาชีพ (ปวช.) สาขา' . $this->field($voc);
        }
        if ($high !== null) {
            $list[] = '- ประกาศนียบัตรวิชาชีพชั้นสูง (ปวส.) สาขา' . $this->field($high);
        }
        if ($bach !== null) {
            return '- ปริญญาตรี สาขา' . $this->field($bach) . "\n\n" . self::BACHELOR;
        }
        return $list ? "หลักสูตรที่เปิดสอน\n\n" . implode("\n", $list) : '';
    }

    private function field(string $name): string
    {
        return 'วิชา' . $name;
    }
};
