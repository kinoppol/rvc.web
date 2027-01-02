<?php
/** ผังองค์กรทั้งวิทยาลัย (หน้าหน่วยงาน และหน้าโครงสร้าง/แผนภูมิการบริหาร) — ใช้ $org จาก OrgChart::all() และ $orgPages [รหัส RMS => url หน้าย่อย] */
$person = fn (array $m, string $cls = ''): string => '<div class="og-p ' . $cls . '">' . OrgChart::avatar($m) . '<div><b>' . e($m['name']) . '</b><small>' . e($m['role']) . '</small></div></div>';
$hues = ['2' => '#1f5aa6', '3' => '#b0442a', '4' => '#0e7a5a', '5' => '#5b3bb0'];
?>
<div class="og">
  <?php if ($dr = $org['director']): ?>
    <div class="og-root"><?= OrgChart::avatar($dr) ?><div class="r"><?= e($dr['role']) ?></div><b class="hd"><?= e($dr['name']) ?></b><small><?= e($dr['rank']) ?></small></div>
  <?php endif; ?>
  <div class="og-cols">
    <?php foreach ($org['divisions'] as $id => $d): ?>
      <section class="og-col" style="--hue:<?= $hues[$id] ?? '#1f5aa6' ?>">
        <div class="og-div">
          <h3 class="hd"><?php if (isset($orgPages[$id])): ?><a href="<?= e($orgPages[$id]) ?>"><?= e($d['name']) ?></a><?php else: ?><?= e($d['name']) ?><?php endif; ?></h3>
          <?php foreach ($d['members'] as $i => $m): ?><?= $person($m, $i ? '' : 'lead') ?><?php endforeach; ?>
        </div>
        <div class="og-units">
          <?php foreach ($d['units'] as $uid): $u = $org['units'][$uid]; if (!$u['members']) { continue; } ?>
            <details class="og-u">
              <summary><span><?= e($u['name']) ?></span><span class="n"><?= count($u['members']) ?> คน</span></summary>
              <div class="og-l">
                <?php foreach (OrgChart::ordered($u['members']) as $m): ?><?= $person($m) ?><?php endforeach; ?>
                <?php if (isset($orgPages[$uid])): ?><a class="og-go" href="<?= e($orgPages[$uid]) ?>">ไปหน้าหน่วยงาน →</a><?php endif; ?>
              </div>
            </details>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>
  <p class="og-src">กดชื่อหน่วยงานเพื่อดูรายชื่อบุคลากร · ข้อมูลจาก<a href="<?= e(OrgChart::link()) ?>" target="_blank" rel="noopener">ระบบ RMS ของวิทยาลัย</a></p>
</div>
