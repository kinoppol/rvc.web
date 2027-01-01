<?php
declare(strict_types=1);

/* ส่งออก/นำเข้าข้อมูลเว็บไซต์เป็นไฟล์ zip (เฉพาะผู้ดูแลระบบ) */

require __DIR__ . '/_init.php';
$me = Auth::require('admin');
Csrf::verify();
@set_time_limit(0);

$self = url('admin/transfer.php');
$json = function (array $d): never {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
$sets = fn(): array => array_values(array_filter((array) ($_POST['sets'] ?? []), 'is_string'));

/** ตรวจไฟล์ที่อัปโหลดแล้วย้ายเข้าคลัง — คืนชื่อไฟล์ */
$accept = function (string $tmp): string {
    try {
        SiteTransfer::inspect($tmp);
    } catch (Throwable $ex) {
        @unlink($tmp);
        throw $ex;
    }
    $name = SiteTransfer::newName('upload');
    if (!@rename($tmp, SiteTransfer::dir() . '/' . $name)) {
        throw new RuntimeException('บันทึกไฟล์ไม่สำเร็จ');
    }
    return $name;
};

if (is_post()) {
    $act  = input('act');
    $ajax = in_array($act, ['chunk', 'finish', 'latest', 'import_backup', 'import_files', 'import_data'], true) || input('ajax') === '1';
    $extra = [];
    $name = input('file');
    $path = SiteTransfer::path($name);
    $next = $self;
    ignore_user_abort(true);
    session_write_close();
    $flash = ['ok', ''];
    try {
        if (empty($_POST['sets']) && in_array($act, ['export', 'import', 'import_backup', 'import_files', 'import_data'], true)) {
            throw new RuntimeException('กรุณาเลือกข้อมูลอย่างน้อย 1 รายการ');
        }
        switch ($act) {
            case 'export':
                $f = SiteTransfer::export($sets(), $me['username']);
                $flash[1] = 'สร้างไฟล์ส่งออกแล้ว — กดดาวน์โหลดในรายการด้านล่าง';
                $next = url('admin/transfer.php', ['new' => $f]);
                break;

            case 'latest':   // ไฟล์ส่งออกล่าสุด — ใช้เมื่อพร็อกซีตัดการเชื่อมต่อก่อนสร้างไฟล์เสร็จ
                $x = array_values(array_filter(SiteTransfer::files(), fn($f) => $f['kind'] === 'export'))[0]['name'] ?? '';
                $extra = ['file' => $x];
                $next = url('admin/transfer.php', ['new' => $x]);
                break;

            // นำเข้าเป็นช่วง: สำรอง → แตกไฟล์ (เรียกซ้ำ) → เขียนฐานข้อมูล
            case 'import_backup':
            case 'import_files':
            case 'import_data':
                if (!$path) {
                    throw new RuntimeException('ไม่พบไฟล์');
                }
                if (input('confirm') !== 'IMPORT') {
                    throw new RuntimeException('พิมพ์ IMPORT เพื่อยืนยันการนำเข้า');
                }
                if ($act === 'import_backup') {
                    $extra = ['backup' => SiteTransfer::export(array_keys(SiteTransfer::SETS), $me['username'], 'backup', false)];
                } elseif ($act === 'import_files') {
                    $extra = ['step' => SiteTransfer::extractStep($path, $sets(), input_int('from'))];
                } else {
                    $r = SiteTransfer::import($path, $sets(), $me, false);
                    log_error("นำเข้าข้อมูล {$name} โดย {$me['username']}: " . json_encode($r));
                    session_start();
                    flash('ok', 'นำเข้าข้อมูลเรียบร้อย ' . number_format(array_sum($r['rows'])) . ' รายการ และไฟล์ ' . number_format(input_int('files')) . ' ไฟล์'
                        . (input_int('skipped') ? "\nข้ามไฟล์ที่ไม่ใช่รูปหรือเอกสาร " . input_int('skipped') . ' ไฟล์' : '') . "\nสำรองข้อมูลเดิมไว้ในรายการด้านล่าง");
                    session_write_close();
                }
                break;

            case 'chunk':   // ชิ้นส่วนของไฟล์ที่อัปโหลด เรียงตาม offset
            case 'finish':
                $id = input('upload');
                if (!preg_match('/^[0-9a-f]{32}$/', $id)) {
                    throw new RuntimeException('รหัสการอัปโหลดไม่ถูกต้อง');
                }
                $part = SiteTransfer::dir() . "/u{$me['id']}-{$id}.part";
                if ($act === 'finish') {
                    if (!is_file($part)) {
                        throw new RuntimeException('ไม่พบไฟล์ที่อัปโหลด');
                    }
                    $next = url('admin/transfer.php', ['import' => $accept($part)]);
                    break;
                }
                $off = input_int('offset', -1);
                $up  = $_FILES['part'] ?? null;
                if (!$up || $up['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'])) {
                    throw new RuntimeException('รับข้อมูลไม่สำเร็จ (รหัส ' . ($up['error'] ?? '-') . ')');
                }
                clearstatcache();
                $have = is_file($part) ? filesize($part) : 0;
                if ($off < 0 || $off > $have) {
                    throw new RuntimeException('ลำดับข้อมูลไม่ถูกต้อง กรุณาอัปโหลดใหม่');
                }
                $h = @fopen($part, 'c+b');
                if (!$h || fseek($h, $off) !== 0 || fwrite($h, (string) file_get_contents($up['tmp_name'])) !== (int) $up['size']) {
                    throw new RuntimeException('เขียนไฟล์ไม่ได้ — พื้นที่ดิสก์อาจไม่พอ');
                }
                fclose($h);
                break;

            case 'upload':  // สำรองเมื่อปิด JavaScript
                $up = $_FILES['zip'] ?? null;
                if (!$up || $up['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('อัปโหลดไม่สำเร็จ — ไฟล์อาจใหญ่เกิน ' . ini_get('upload_max_filesize'));
                }
                $tmp = SiteTransfer::dir() . '/' . bin2hex(random_bytes(8)) . '.part';
                if (!move_uploaded_file($up['tmp_name'], $tmp)) {
                    throw new RuntimeException('บันทึกไฟล์ไม่สำเร็จ');
                }
                $next = url('admin/transfer.php', ['import' => $accept($tmp)]);
                break;

            case 'import':
                if (!$path) {
                    throw new RuntimeException('ไม่พบไฟล์');
                }
                $next = url('admin/transfer.php', ['import' => $name]);
                if (input('confirm') !== 'IMPORT') {
                    throw new RuntimeException('พิมพ์ IMPORT เพื่อยืนยันการนำเข้า');
                }
                $bak = SiteTransfer::export(array_keys(SiteTransfer::SETS), $me['username'], 'backup', false);
                try {
                    $r = SiteTransfer::import($path, $sets(), $me);
                } catch (Throwable $ex) {
                    throw new RuntimeException($ex->getMessage() . ' — ฐานข้อมูลไม่ถูกเปลี่ยนแปลง (ไฟล์สำรอง ' . $bak . ')', 0, $ex);
                }
                log_error("นำเข้าข้อมูล {$name} โดย {$me['username']}: " . json_encode($r));
                $flash[1] = 'นำเข้าข้อมูลเรียบร้อย ' . number_format(array_sum($r['rows'])) . ' รายการ และไฟล์ ' . number_format($r['files']) . ' ไฟล์'
                    . ($r['skipped'] ? "\nข้ามไฟล์ที่ไม่ใช่รูปหรือเอกสาร {$r['skipped']} ไฟล์" : '') . "\nสำรองข้อมูลเดิมไว้ที่ {$bak}";
                $next = $self;
                break;

            case 'delete':
                if ($path && @unlink($path)) {
                    $flash[1] = "ลบ {$name} แล้ว";
                } else {
                    throw new RuntimeException('ลบไฟล์ไม่สำเร็จ');
                }
                break;

            default:
                throw new RuntimeException('คำสั่งไม่ถูกต้อง');
        }
    } catch (Throwable $ex) {
        log_error('transfer ' . $act . ': ' . $ex->getMessage());
        if ($ajax) {
            $json(['ok' => false, 'error' => $ex->getMessage()]);
        }
        $flash = ['err', $ex->getMessage()];
    }
    if ($ajax) {
        $json(['ok' => true, 'next' => $next] + $extra);
    }
    session_start();
    flash(...$flash);
    redirect($next);
}

if (($dl = input('download')) !== '') {
    $path = SiteTransfer::path($dl) ?? abort(404, 'ไม่พบไฟล์');
    session_write_close();
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: attachment; filename="rvc-' . $dl . '"');
    header('Cache-Control: no-store');
    readfile($path);
    exit;
}

$hasZip = class_exists('ZipArchive');
$files  = [];
$dirErr = null;
try {
    SiteTransfer::cleanParts();
    $files = SiteTransfer::files();
} catch (Throwable $ex) {
    $dirErr = $ex->getMessage();
}
$kinds = ['export' => ['ส่งออก', 'info'], 'backup' => ['สำรองก่อนนำเข้า', 'mute'], 'upload' => ['อัปโหลดเข้ามา', 'ok']];
$chunk = max(65536, min(786432, (int) (min(array_filter([Requirements::iniBytes((string) ini_get('upload_max_filesize')), Requirements::iniBytes((string) ini_get('post_max_size')) - 65536, 786432], fn($v) => $v > 0)))));

/** รายการให้เลือกชุดข้อมูล */
$pick = function (array $keys, ?array $man = null): void {
    foreach ($keys as $k):
        [$label, [$table]] = SiteTransfer::SETS[$k];
        $n = $man ? ($k === 'files' ? $man['files'] . ' ไฟล์' : number_format($man['counts'][$table] ?? 0) . ' รายการ') : ''; ?>
      <label class="chk"><input type="checkbox" name="sets[]" value="<?= e($k) ?>" <?= $k === 'users' ? '' : 'checked' ?>>
        <span><?= e($label) ?><?= $n !== '' ? ' <span class="mute">' . e($n) . '</span>' : '' ?><?= $k === 'users' ? '<br><span class="small mute">เพิ่มหรืออัปเดตตามชื่อผู้ใช้ ไม่ลบบัญชีที่มีอยู่</span>' : '' ?></span></label>
    <?php endforeach;
};

$imp = input('import');
$man = null;
if ($imp !== '') {
    try {
        $man = SiteTransfer::inspect(SiteTransfer::path($imp) ?? throw new RuntimeException('ไม่พบไฟล์'));
    } catch (Throwable $ex) {
        flash('err', $ex->getMessage());
        redirect($self);
    }
}

admin_header('ส่งออก/นำเข้าข้อมูล', 'transfer', 'ผู้ดูแลระบบ › ส่งออก/นำเข้าข้อมูล');
?>
<link rel="stylesheet" href="<?= e(url('assets/update.css')) ?>?v=1">
<?php if ($man): ?>
<div class="head"><div><a class="back" href="<?= e($self) ?>">‹ กลับ</a><h1>ตรวจก่อนนำเข้า</h1>
  <p><?= e($man['site']) ?> · ส่งออกเมื่อ <?= e(thai_date($man['created_at'], 'time')) ?> โดย <?= e($man['by']) ?></p></div></div>
<div class="msg warn">ข้อมูลในชุดที่เลือกบนเว็บไซต์นี้จะถูกแทนที่ทั้งหมดด้วยข้อมูลในไฟล์ ระบบจะสำรองข้อมูลในฐานข้อมูลให้ก่อน ส่วนไฟล์เดิมใน uploads/ จะไม่ถูกลบ</div>
<section class="card" style="max-width:640px">
  <form method="post" data-import><?= Csrf::field() ?><input type="hidden" name="act" value="import"><input type="hidden" name="file" value="<?= e($imp) ?>">
    <h2>เลือกข้อมูลที่จะนำเข้า</h2>
    <?php $pick($man['sets'], $man); ?>
    <label class="f" for="cf">พิมพ์ <code>IMPORT</code> เพื่อยืนยัน</label>
    <input id="cf" name="confirm" autocomplete="off" pattern="IMPORT" required>
    <button class="btn danger block" type="submit">นำเข้าและแทนที่ข้อมูล</button>
  </form>
</section>
<?php else: ?>
<div class="head"><div><h1>ส่งออก/นำเข้าข้อมูล</h1><p>ย้ายข้อมูลเว็บไซต์ไปยังเซิร์ฟเวอร์จริงด้วยไฟล์ zip</p></div></div>
<?php if (!$hasZip): ?><div class="msg err">เซิร์ฟเวอร์ยังไม่ได้เปิดส่วนขยาย zip ของ PHP จึงยังใช้หน้านี้ไม่ได้</div><?php endif; ?>
<?php if ($dirErr): ?><div class="msg err"><?= e($dirErr) ?></div><?php endif; ?>
<?php if (($new = input('new')) !== '' && SiteTransfer::path($new)): ?>
  <div class="msg info">ไฟล์พร้อมแล้ว <a class="btn sm" href="<?= e(url('admin/transfer.php', ['download' => $new])) ?>">ดาวน์โหลด zip</a></div>
<?php endif; ?>
<div class="grid2" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr));margin-bottom:20px">
  <section class="card">
    <h2><span class="num">1</span> ส่งออกจากเครื่องนี้</h2>
    <form method="post" data-export><?= Csrf::field() ?><input type="hidden" name="act" value="export">
      <?php $pick(array_keys(SiteTransfer::SETS)); ?>
      <p class="hint">ไม่รวม API key ของผู้ช่วย AI และ token Facebook ต้องตั้งใหม่บนเครื่องปลายทาง</p>
      <button class="btn block" type="submit" <?= $hasZip ? '' : 'disabled' ?>>สร้างไฟล์ zip</button>
    </form>
  </section>
  <section class="card" style="margin-top:0">
    <h2><span class="num">2</span> นำเข้าที่เครื่องปลายทาง</h2>
    <form method="post" enctype="multipart/form-data" data-upload data-chunk="<?= $chunk ?>"><?= Csrf::field() ?><input type="hidden" name="act" value="upload">
      <div class="drop"><input type="file" name="zip" accept=".zip,application/zip" aria-label="ไฟล์ zip ที่ส่งออก" required></div>
      <p class="hint">ยังไม่เปลี่ยนข้อมูลทันที ระบบจะแสดงรายการในไฟล์ให้เลือกและยืนยันก่อน</p>
      <button class="btn block" type="submit" <?= $hasZip ? '' : 'disabled' ?>>อัปโหลดและตรวจไฟล์</button>
    </form>
  </section>
</div>
<section class="tbl">
  <div class="ttl">ไฟล์ที่เก็บไว้ในเครื่องนี้</div>
  <div class="tw"><table><thead><tr><th>ไฟล์</th><th>ชนิด</th><th>ขนาด</th><th>เมื่อ</th><th class="r"></th></tr></thead><tbody>
    <?php if (!$files): ?><tr><td colspan="5" class="empty">ยังไม่มีไฟล์</td></tr><?php endif; ?>
    <?php foreach ($files as $f): [$kl, $kc] = $kinds[$f['kind']]; ?>
    <tr class="row"><td><code><?= e($f['name']) ?></code></td><td><span class="pill <?= $kc ?>"><?= e($kl) ?></span></td>
      <td class="nowrap"><?= e(SiteTransfer::size($f['bytes'])) ?></td><td class="small mute nowrap"><?= e(thai_date($f['at'], 'time')) ?></td>
      <td class="r"><div class="acts-cell">
        <a class="btn sm ghost" href="<?= e(url('admin/transfer.php', ['download' => $f['name']])) ?>">ดาวน์โหลด</a>
        <a class="btn sm ghost" href="<?= e(url('admin/transfer.php', ['import' => $f['name']])) ?>">นำเข้า</a>
        <form method="post" data-confirm="ลบไฟล์ <?= e($f['name']) ?>?"><?= Csrf::field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="file" value="<?= e($f['name']) ?>">
          <button class="linkbtn danger" type="submit">ลบ</button></form>
      </div></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>
<?php require BASE_PATH . '/app/views/progress_dialog.php'; ?>
<script src="<?= e(url('assets/transfer.js')) ?>?v=2" defer></script>
<?php admin_footer();
