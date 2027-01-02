<?php
declare(strict_types=1);

/* หน้าเว็บเนื้อหาคงที่ (ประวัติ วิสัยทัศน์ ติดต่อ ฯลฯ) */

require __DIR__ . '/app/bootstrap.php';

$p = Database::one('SELECT * FROM pages WHERE slug = ?', [input('p')]);
if (!$p || (!$p['is_published'] && !Auth::user())) {
    abort(404, 'ไม่พบหน้านี้');
}
$navMap = ['about' => 'about', 'history' => 'about', 'vision' => 'about', 'structure' => 'about', 'executives' => 'about',
    'director-message' => 'about', 'curriculum' => 'curriculum', 'contact' => 'contact'];
$others = Database::all("SELECT slug, title FROM pages WHERE is_published = 1 AND slug IN ('about','history','vision','structure','executives','director-message') ORDER BY FIELD(slug,'about','history','vision','structure','executives','director-message')");

foreach (LegacySite::sidebarPages() as $o) {   // หน้าข้อมูลพื้นฐานที่นำเข้าจากเว็บเดิม
    if (!in_array($o['slug'], array_column($others, 'slug'), true) && $o['slug'] !== 'contact') {
        $others[] = $o;
        $navMap[$o['slug']] ??= 'about';
    }
}

// โครงสร้างการบริหาร และแผนภูมิการบริหาร: ใช้ข้อมูลล่าสุดจาก RMS แทนรูปภาพ (ถ้ายังไม่มีข้อมูล RMS จะแสดงรูปในเนื้อหาตามเดิม)
$org = in_array($p['slug'], ['structure', 'org-chart2'], true) ? OrgChart::all() : [];
if ($org) {
    $orgPages  = OrgChart::pages();
    $p['body'] = trim((string) preg_replace('~^!\[[^\]\n]*\]\([^)\n]*\)[ \t]*\r?$~mu', '', (string) $p['body']));
}

// ทำเนียบผู้บริหาร ผู้บริหารระดับสูง คณะกรรมการวิทยาลัย คณะกรรมการบริหารสถานศึกษา: แสดงเป็นการ์ดรูปคู่ชื่อ
$people = in_array($p['slug'], ['executives', 'chart1', 'chart2', 'chart3'], true);

$pageTitle  = $p['title'];
$nav        = $navMap[$p['slug']] ?? '';
$popupWhere = 'site';
require BASE_PATH . '/app/views/header.php';
?>
<div class="page-h"><div class="wrap">
  <div class="crumb"><a href="<?= e(url()) ?>">หน้าแรก</a>›<span><?= e($p['title']) ?></span></div>
  <h1 class="hd"><?= e($p['title']) ?></h1>
</div></div>
<?php if ($org): ?><div class="wrap" style="padding-top:40px"><?php require BASE_PATH . '/app/views/org_chart.php'; ?></div><?php endif; ?>
<div class="wrap layout">
  <?php if (!$org || $p['body'] !== '' || !$p['is_published']): ?>
  <article class="main-col article">
    <?php if (!$p['is_published']): ?><div class="draft-banner">ตัวอย่าง — หน้านี้ยังไม่เผยแพร่</div><?php endif; ?>
    <?php if ($p['slug'] === 'director-message' && ($ph = Settings::get('director_photo')) !== ''): $dn = Settings::get('director_name'); ?>
      <figure class="director-fig">
        <img src="<?= e(upload_url($ph)) ?>" alt="<?= e(trim('ผู้อำนวยการ ' . $dn)) ?>" decoding="async">
        <figcaption><?php if ($dn !== ''): ?><b><?= e($dn) ?></b><br><?php endif; ?>ผู้อำนวยการ<?= e(Settings::get('site_name')) ?></figcaption>
      </figure>
    <?php endif; ?>
    <?php if ($p['body'] !== '' || !$org): ?><div class="prose page-body pg-<?= e($p['slug']) ?><?= $people ? ' pg-people' : '' ?>"><?= $people ? people_cards(text_to_html((string) $p['body'])) : text_to_html((string) $p['body']) ?></div><?php endif; ?>
    <?php if ($p['slug'] === 'contact'): ?>
      <div class="box" style="margin-top:24px"><h3><?= e(Settings::get('site_name')) ?></h3>
        <p style="margin:0;line-height:1.9;color:var(--mute)"><?= nl2br(e(Settings::get('address', '[ที่อยู่วิทยาลัย]')), false) ?>
          <?php if ($ph = Settings::get('phone')): ?><br>โทร <?= e($ph) ?><?php endif; ?>
          <?php if ($em = Settings::get('email')): ?><br><a href="mailto:<?= e($em) ?>"><?= e($em) ?></a><?php endif; ?></p></div>
    <?php endif; ?>
  </article>
  <?php endif; ?>
  <?php if (isset($navMap[$p['slug']]) && $navMap[$p['slug']] === 'about' && $others): ?>
  <aside><div class="box"><h3>เกี่ยวกับวิทยาลัย</h3>
    <?php foreach ($others as $o): ?><a class="row" href="<?= e(page_url($o['slug'])) ?>" <?= $o['slug'] === $p['slug'] ? 'aria-current="page" style="font-weight:700;color:var(--navy)"' : '' ?>><?= e($o['title']) ?></a><?php endforeach; ?>
  </div></aside>
  <?php endif; ?>
</div>
<?php require BASE_PATH . '/app/views/footer.php';
