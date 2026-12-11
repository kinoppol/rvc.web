<?php
declare(strict_types=1);

/* อัปเดตระบบจาก git (เฉพาะผู้ดูแลระบบ)
 * assets/update.js เรียกทีละขั้น (fetch → apply → migrate) เพื่อแสดงความคืบหน้าจริง
 * ถ้าปิด JavaScript ฟอร์มจะส่ง act=run แล้วทำทุกขั้นในคำขอเดียว */

require __DIR__ . '/_init.php';
$me = Auth::require('admin');
Csrf::verify();

$upd  = new SelfUpdate();
$why  = $upd->unavailable();
$perm = $why === null ? $upd->permissionProblem() : null;

if (is_post()) {
    $act  = input('act');
    $ajax = input('ajax') === '1';
    @set_time_limit(300);
    ignore_user_abort(true);
    session_write_close();   // ไม่ล็อก session ของผู้ดูแลระหว่างรอ git

    $stepFetch = fn(): array => $upd->fetch();
    $stepApply = function () use ($upd, $me): array {
        $from = $upd->status()['current']['hash'] ?? '?';
        $r    = $upd->apply();
        $to   = $upd->status()['current']['hash'] ?? '?';
        $msg  = $r['ok'] ? ($from === $to ? "คืนไฟล์ให้ตรงกับรุ่น {$to}" : "อัปเดตจาก {$from} เป็น {$to}") : (string) $r['error'];
        $upd->log($me['username'], $r['ok'], $msg, $r['out']);
        return $r;
    };
    $stepMigrate = function () use ($upd, $me): array {
        $m = (new Migrator(Database::pdo(), BASE_PATH . '/migrations', $me['username']))->migrate();
        if ($m['ran'] || !$m['ok']) {
            $upd->log($me['username'], $m['ok'], $m['ok'] ? 'ปรับปรุงฐานข้อมูล ' . count($m['ran']) . ' รายการ' : 'ปรับปรุงฐานข้อมูลไม่สำเร็จ — ' . $m['error'], implode("\n", $m['ran']));
        }
        return ['ok' => $m['ok'], 'error' => $m['ok'] ? null : 'ไฟล์อัปเดตแล้ว แต่ปรับปรุงฐานข้อมูลไม่สำเร็จ — ' . $m['error'], 'out' => ''];
    };

    if ($why !== null || $perm !== null) {
        $res = ['ok' => false, 'error' => $why ?? $perm, 'out' => ''];
    } elseif (($lock = $upd->lock()) === null) {
        $res = ['ok' => false, 'error' => 'มีการอัปเดตอื่นกำลังทำงานอยู่ หรือเขียนโฟลเดอร์ storage/logs/ ไม่ได้ กรุณารอสักครู่แล้วลองใหม่', 'out' => ''];
    } else {
        switch ($act) {
            case 'check':
            case 'fetch':
                $res = $stepFetch();
                break;
            case 'apply':
                $res = $stepApply();
                break;
            case 'migrate':
                $res = $stepMigrate();
                break;
            case 'run':
                $res = $stepFetch();
                if ($res['ok']) { $res = $stepApply(); }
                if ($res['ok']) { $res = $stepMigrate(); }
                break;
            default:
                $res = ['ok' => false, 'error' => 'คำสั่งไม่ถูกต้อง', 'out' => ''];
        }
        if (!$res['ok'] && in_array($act, ['check', 'fetch', 'run'], true)) {
            log_error('self_update ' . $act . ': ' . $res['error'] . ' ' . $res['out']);
        }
        if ($res['ok'] && in_array($act, ['check', 'fetch'], true)) {
            $st = $upd->status();
            $res['behind']   = count($st['behind']);
            $res['uptodate'] = !$st['behind'] && !$st['ahead'] && !$st['dirty']
                && !(new Migrator(Database::pdo(), BASE_PATH . '/migrations'))->pending();
        }
        flock($lock, LOCK_UN);
    }

    // ข้อความแจ้งผลหลังโหลดหน้าใหม่ (ขั้นย่อย fetch/apply ที่สำเร็จยังไม่ใช่ตอนจบ)
    session_start();
    if (!$res['ok']) {
        if (!$ajax) {
            flash('err', $res['error'] . ($res['out'] !== '' ? "\n" . str_limit($res['out'], 600) : ''));
        }
    } elseif ($act === 'check') {
        flash($res['behind'] ? 'info' : 'ok', $res['behind'] ? "มีรุ่นใหม่ {$res['behind']} รายการ" : 'ระบบเป็นรุ่นล่าสุดแล้ว');
    } elseif ($act === 'run' || $act === 'migrate') {
        flash('ok', 'อัปเดตระบบเรียบร้อยแล้ว');
    }

    if ($ajax) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    redirect(url('admin/update.php'));
}

$st   = $why === null ? $upd->status() : null;
$hist = $upd->history();
$can  = $why === null && $perm === null;

$warn = 'อัปเดตระบบเป็นรุ่นล่าสุดตอนนี้?';
if ($st && $st['dirty']) {
    $warn .= "\n\nไฟล์ที่ถูกแก้บนเซิร์ฟเวอร์ " . count($st['dirty']) . ' ไฟล์จะถูกเขียนทับและกู้คืนไม่ได้';
}
if ($st && $st['ahead']) {
    $warn .= "\n\nมี commit " . count($st['ahead']) . ' รายการบนเครื่องนี้ที่ยังไม่อยู่บน git กลาง จะหายไปจากระบบ';
}
$commitRows = function (array $list): void {
    foreach ($list as $c): ?>
      <tr class="row"><td><code><?= e($c['hash']) ?></code></td><td><?= e($c['subject']) ?></td>
        <td class="small mute nowrap"><?= e(thai_date(strtotime($c['date']), 'time')) ?><br><?= e($c['author']) ?></td></tr>
    <?php endforeach;
};

admin_header('อัปเดตระบบ', 'update', 'ผู้ดูแลระบบ › อัปเดตระบบ');
?>
<link rel="stylesheet" href="<?= e(url('assets/update.css')) ?>?v=1">
<div class="head">
  <div><h1>อัปเดตระบบ</h1><p>ดึงโปรแกรมรุ่นล่าสุดจาก git มาติดตั้ง แล้วปรับปรุงฐานข้อมูลให้อัตโนมัติ</p></div>
  <?php if ($can): ?>
  <div class="acts">
    <form method="post" data-update="check"><?= Csrf::field() ?><input type="hidden" name="act" value="check">
      <button class="btn ghost big" type="submit">ตรวจอัปเดต</button></form>
    <form method="post" data-update="run" data-confirm="<?= e($warn) ?>"><?= Csrf::field() ?><input type="hidden" name="act" value="run">
      <button class="btn big" type="submit"><?= icon('upd') ?> อัปเดตตอนนี้</button></form>
  </div>
  <?php endif; ?>
</div>

<?php if ($why !== null): ?>
  <div class="msg warn"><?= e($why) ?></div>
  <section class="card"><h2>อัปเดตด้วยตนเองบนเซิร์ฟเวอร์</h2>
    <pre class="upd-out">git -C <?= e(escapeshellarg(BASE_PATH)) ?> pull</pre>
    <p class="hint">จากนั้นเปิดเมนู <a href="<?= e(url('admin/migrations.php')) ?>">Migrations</a> เพื่อปรับปรุงฐานข้อมูล</p></section>
<?php else: ?>
  <?php if ($perm !== null): ?><div class="msg warn"><?= e($perm) ?></div><?php endif; ?>
  <div class="cols">
    <div class="wide">
      <section class="tbl">
        <div class="ttl">รุ่นใหม่ที่ยังไม่ได้ติดตั้ง <span class="mute small" style="font-weight:400">จากการตรวจครั้งล่าสุด</span></div>
        <div class="tw"><table><thead><tr><th>รุ่น</th><th>รายละเอียด</th><th>เมื่อ / โดย</th></tr></thead><tbody>
          <?php if (!$st['behind']): ?><tr><td colspan="3" class="empty">ไม่มีรุ่นใหม่ — กด "ตรวจอัปเดต" เพื่อตรวจอีกครั้ง</td></tr><?php endif; ?>
          <?php $commitRows($st['behind']); ?>
        </tbody></table></div>
      </section>
      <?php if ($st['ahead']): ?>
      <section class="tbl">
        <div class="ttl">มีเฉพาะบนเครื่องนี้ <span class="pill warn">จะหายไปเมื่ออัปเดต</span></div>
        <div class="tw"><table><tbody><?php $commitRows($st['ahead']); ?></tbody></table></div>
      </section>
      <?php endif; ?>
      <section class="tbl">
        <div class="ttl">ประวัติการอัปเดต</div>
        <div class="tw"><table><thead><tr><th>เวลา</th><th>รายละเอียด</th><th>ผล</th><th>โดย</th></tr></thead><tbody>
          <?php if (!$hist): ?><tr><td colspan="4" class="empty">ยังไม่มีประวัติ</td></tr><?php endif; ?>
          <?php foreach ($hist as $h): ?>
          <tr><td class="small nowrap"><?= e(thai_date($h['at'] ?? null, 'time')) ?></td>
            <td><?= e($h['message'] ?? '') ?><?php if (!empty($h['output'])): ?><details class="small"><summary>ดูผลคำสั่ง</summary><pre class="upd-out"><?= e($h['output']) ?></pre></details><?php endif; ?></td>
            <td><?= !empty($h['ok']) ? '<span class="pill ok">สำเร็จ</span>' : '<span class="pill bad">ล้มเหลว</span>' ?></td>
            <td class="small"><?= e($h['user'] ?? '') ?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
      </section>
    </div>
    <div class="narrow">
      <section class="card"><h2>รุ่นปัจจุบัน</h2>
        <?php if ($c = $st['current']): ?>
          <p style="margin:0"><code><?= e($c['hash']) ?></code> <?= e($c['subject']) ?></p>
          <p class="hint"><?= e(thai_date(strtotime($c['date']), 'time')) ?> · <?= e($c['author']) ?></p>
        <?php endif; ?>
        <p class="hint"><?= e($st['branch']) ?> → <?= e($st['upstream']) ?></p>
      </section>
      <?php if ($st['dirty']): ?>
      <section class="card"><h2>ไฟล์ที่จะถูกเขียนทับ</h2>
        <p class="small mute" style="margin-top:0">ถูกแก้ไขบนเซิร์ฟเวอร์ การแก้ไขจะหายเมื่ออัปเดต</p>
        <pre class="upd-out"><?= e(implode("\n", $st['dirty'])) ?></pre></section>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($can): ?>
  <?php require BASE_PATH . '/app/views/progress_dialog.php'; ?>
  <script src="<?= e(url('assets/update.js')) ?>?v=1" defer></script>
  <?php endif; ?>
<?php endif; ?>
<?php admin_footer();
