<?php
/** บุคลากรของหน่วยงาน (หน้าย่อย) — ใช้ $staff จาก OrgChart::forUnit() */
?>
<section class="unit-sec" id="staff" style="--hue:<?= e($g['color']) ?>">
  <h2>ผังบุคลากร</h2>
  <?php foreach ($staff as $s): ?>
    <?php if (count($staff) > 1): ?><h3 class="og-sub"><?= e($s['name']) ?></h3><?php endif; ?>
    <?php foreach ($s['groups'] as $role => $list): ?>
      <h4 class="og-role"><?= e((string) $role) ?><span><?= count($list) ?></span></h4>
      <div class="og-cards">
        <?php foreach ($list as $m): ?><div class="og-card"><?= OrgChart::avatar($m) ?><div class="c"><b><span><?= str_replace(' ', '</span> <span>', e($m['name'])) ?></span></b><?php if ($m['rank'] !== ''): ?><small><?= e($m['rank']) ?></small><?php endif; ?></div></div><?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  <?php endforeach; ?>
  <p class="og-src">ข้อมูลจาก<a href="<?= e(OrgChart::link($staff[0]['code'])) ?>" target="_blank" rel="noopener">ระบบ RMS ของวิทยาลัย</a></p>
</section>
