<?php
declare(strict_types=1);

/* เชื่อมต่อ Claude — สร้าง/ยกเลิกรหัสเชื่อมต่อของตนเอง ดาวน์โหลดส่วนขยาย และดูบันทึกการแก้ไข (ผู้ดูแลเห็นของทุกคน) */

require __DIR__ . '/_init.php';
$me = Auth::require();
Csrf::verify();
$isAdmin = Auth::isAdmin();
$self = url('admin/mcp.php');

if (!Mcp::ready()) {
    admin_header('เชื่อมต่อ Claude', 'mcp');
    echo '<div class="head"><div><h1>เชื่อมต่อ Claude</h1></div></div><div class="msg warn">ยังไม่ได้สร้างตารางสำหรับการเชื่อมต่อ — ผู้ดูแลระบบต้องติดตั้ง migration ที่รออยู่ในเมนู Migrations ก่อน</div>';
    admin_footer();
    exit;
}

const MCP_DAYS = [90 => '90 วัน', 365 => '1 ปี', 0 => 'ไม่หมดอายุ'];

if (is_post()) {
    $act = input('act');
    if ($act === 'create') {
        $name = input('name');
        $days = input_int('days', 90);
        if ($name === '') {
            flash('err', 'กรุณาตั้งชื่ออุปกรณ์');
        } elseif ((int) Database::value('SELECT COUNT(*) FROM mcp_tokens WHERE user_id = ?', [$me['id']]) >= 20) {
            flash('err', 'มีรหัสเชื่อมต่อครบ 20 รหัสแล้ว ยกเลิกรหัสที่ไม่ใช้ก่อน');
        } else {
            $_SESSION['_mcp_new'] = Mcp::issue((int) $me['id'], $name, input('scope'), isset(MCP_DAYS[$days]) ? $days : 90);
        }
    } elseif ($act === 'revoke') {
        $n = Database::run('DELETE FROM mcp_tokens WHERE id = ?' . ($isAdmin ? '' : ' AND user_id = ' . (int) $me['id']), [input_int('id')])->rowCount();
        flash($n ? 'ok' : 'err', $n ? 'ยกเลิกรหัสเชื่อมต่อแล้ว' : 'ไม่พบรหัสเชื่อมต่อนี้');
    }
    redirect($self);
}

if (input('download') === '1') {
    if (!class_exists('ZipArchive')) {
        abort(500, 'เซิร์ฟเวอร์ยังไม่ได้เปิดส่วนขยาย zip ของ PHP');
    }
    $f = Mcp::bundle();
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($f));
    header('Content-Disposition: attachment; filename="rvc-web.mcpb"');
    header('Cache-Control: no-store');
    readfile($f);
    unlink($f);
    exit;
}

$new = $_SESSION['_mcp_new'] ?? null;
unset($_SESSION['_mcp_new']);
$mine   = $isAdmin ? '' : ' WHERE x.user_id = ' . (int) $me['id'];
$tokens = Database::all("SELECT x.*, u.username FROM mcp_tokens x LEFT JOIN users u ON u.id = x.user_id{$mine} ORDER BY x.id DESC");
$logs   = Database::all("SELECT x.*, u.username FROM mcp_log x LEFT JOIN users u ON u.id = x.user_id{$mine} ORDER BY x.id DESC LIMIT 30");
$site   = Mcp::origin() . base_url();
$secure = str_starts_with($site, 'https://') || preg_match('~^http://(localhost|127\.0\.0\.1)([:/]|$)~', $site);

header('Cache-Control: no-store');
admin_header('เชื่อมต่อ Claude', 'mcp');
?>
<div class="head"><div><h1>เชื่อมต่อ Claude</h1><p>สั่ง Claude Desktop ให้เขียนข่าว แก้หน้าเว็บ และจัดการเนื้อหาอื่นได้ด้วยสิทธิ์ของบัญชีคุณ</p></div></div>
<?php if (!$secure): ?><div class="msg warn">เปิดหน้านี้ผ่าน https:// ก่อนดาวน์โหลดส่วนขยาย — ส่วนขยายไม่ส่งรหัสเชื่อมต่อผ่าน http:// ที่ไม่เข้ารหัส</div><?php endif; ?>
<?php if ($new): ?>
<section class="card" style="margin-bottom:20px;border-color:var(--blue)">
  <h2>รหัสเชื่อมต่อใหม่ของคุณ</h2>
  <p>คัดลอกไว้ตอนนี้ ระบบจะไม่แสดงรหัสนี้อีก และห้ามส่งให้ผู้อื่น</p>
  <label class="sr" for="tk">รหัสเชื่อมต่อ</label>
  <div style="display:flex;gap:8px;flex-wrap:wrap"><input id="tk" value="<?= e($new) ?>" readonly style="flex:1 1 320px;font-family:monospace" onfocus="this.select()">
    <button class="btn" type="button" id="cp">คัดลอก</button></div>
  <script>document.getElementById('cp').onclick = function () { var i = document.getElementById('tk'), b = this; i.select();
    (navigator.clipboard ? navigator.clipboard.writeText(i.value) : Promise.resolve(document.execCommand('copy'))).then(function () { b.textContent = 'คัดลอกแล้ว'; }); };</script>
</section>
<?php endif; ?>
<div class="grid2" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr));margin-bottom:20px">
  <section class="card">
    <h2><span class="num">1</span> สร้างรหัสเชื่อมต่อ</h2>
    <form method="post"><?= Csrf::field() ?><input type="hidden" name="act" value="create">
      <label class="f" for="nm">ชื่ออุปกรณ์</label><input id="nm" name="name" maxlength="80" placeholder="เช่น โน้ตบุ๊กงานประชาสัมพันธ์" required>
      <label class="f" for="sc">สิทธิ์</label>
      <select id="sc" name="scope"><?php foreach (Mcp::SCOPES as $k => $v): ?><option value="<?= e($k) ?>" <?= $k === 'write' ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
      <label class="f" for="dy">อายุ</label>
      <select id="dy" name="days"><?php foreach (MCP_DAYS as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select>
      <p class="hint"><?= $isAdmin ? 'บัญชีผู้ดูแลระบบเผยแพร่เนื้อหาได้ทันที' : 'ข่าวที่เผยแพร่ผ่าน Claude ต้องรอผู้ดูแลระบบอนุมัติเหมือนเดิม' ?></p>
      <button class="btn block" type="submit">สร้างรหัส</button>
    </form>
  </section>
  <section class="card" style="margin-top:0">
    <h2><span class="num">2</span> ติดตั้งใน Claude Desktop</h2>
    <ol style="margin:0 0 16px;padding-left:20px;line-height:1.9">
      <li>ดาวน์โหลดส่วนขยายด้านล่าง</li>
      <li>เปิด Claude Desktop ไปที่ Settings › Extensions แล้วลากไฟล์ <code>rvc-web.mcpb</code> ไปวาง</li>
      <li>กด Install วางรหัสเชื่อมต่อ และเลือกโฟลเดอร์รูปที่ให้อัปโหลดได้</li>
      <li>ลองพิมพ์ “สรุปภาพรวมเว็บไซต์วิทยาลัย”</li>
    </ol>
    <a class="btn block" href="<?= e(url('admin/mcp.php', ['download' => 1])) ?>">ดาวน์โหลดส่วนขยาย</a>
    <p class="hint">โปรแกรมอื่นที่รองรับ MCP แบบ HTTP ใช้ที่อยู่ <code style="word-break:break-all"><?= e($site) ?>/mcp.php</code> พร้อม header <code>Authorization: Bearer รหัส</code></p>
  </section>
</div>
<section class="tbl" style="margin-bottom:20px"><div class="ttl">รหัสเชื่อมต่อ<?= $isAdmin ? 'ของทุกบัญชี' : 'ของคุณ' ?></div>
  <div class="tw"><table style="min-width:640px"><thead><tr><th>อุปกรณ์</th><th>สิทธิ์</th><th>หมดอายุ</th><th>ใช้ล่าสุด</th><th></th></tr></thead><tbody>
  <?php if (!$tokens): ?><tr><td colspan="5" class="empty">ยังไม่มีรหัสเชื่อมต่อ</td></tr><?php endif; ?>
  <?php foreach ($tokens as $t): $dead = $t['expires_at'] && strtotime($t['expires_at']) <= time(); ?>
    <tr class="row"><td><b><?= e($t['name']) ?></b><div class="small mute"><?= e($t['username'] ?? 'บัญชีถูกลบแล้ว') ?></div></td>
      <td><?= e(Mcp::SCOPES[$t['scope']] ?? $t['scope']) ?></td>
      <td class="nowrap"><?= $dead ? '<span class="pill mute">หมดอายุแล้ว</span>' : ($t['expires_at'] ? e(thai_date($t['expires_at'])) : 'ไม่หมดอายุ') ?></td>
      <td class="small mute"><?= $t['last_used_at'] ? e(thai_date($t['last_used_at'], 'time')) . '<br>' . e($t['last_ip']) : 'ยังไม่เคยใช้' ?></td>
      <td class="r"><form method="post" data-confirm="ยกเลิกรหัสของ <?= e($t['name']) ?>? อุปกรณ์นี้จะเชื่อมต่อไม่ได้อีก"><?= Csrf::field() ?><input type="hidden" name="act" value="revoke"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="linkbtn danger" type="submit">ยกเลิก</button></form></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
<section class="tbl"><div class="ttl">การแก้ไขล่าสุดผ่าน Claude</div>
  <div class="tw"><table style="min-width:640px"><thead><tr><th>เมื่อ</th><th>ผู้ใช้</th><th>การแก้ไข</th></tr></thead><tbody>
  <?php if (!$logs): ?><tr><td colspan="3" class="empty">ยังไม่มีการแก้ไข</td></tr><?php endif; ?>
  <?php foreach ($logs as $l): ?>
    <tr class="row"><td class="small mute nowrap"><?= e(thai_date($l['created_at'], 'time')) ?></td>
      <td><?= e($l['username'] ?? '—') ?><div class="small mute"><?= e($l['token_name']) ?></div></td>
      <td><?= e($l['message']) ?>
      <?php if ($l['before_json']): ?><details class="small"><summary>ข้อมูลก่อนแก้ไข</summary><div style="max-height:320px;overflow:auto;white-space:pre-wrap;word-break:break-word;margin-top:8px"><?php
        foreach (array_filter((array) json_decode($l['before_json'], true), fn($v) => $v !== null && $v !== '') as $k => $v): ?><b><?= e($k) ?>:</b> <?= e((string) $v) . "\n" ?><?php endforeach; ?></div></details><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php admin_footer();
