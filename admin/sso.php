<?php
declare(strict_types=1);

/* เชื่อมต่อ RVC-ONE — ใส่ client_secret ทดสอบการเชื่อมต่อ และค่าที่ต้องกรอกฝั่ง RVC-ONE (ไม่แสดง secret ที่บันทึกไว้กลับมา) */

require __DIR__ . '/_init.php';
$me = Auth::require('admin');
Csrf::verify();
$self = url('admin/sso.php');

if (is_post()) {
    $act    = input('act');
    $locked = in_array(RvcOne::secretSource(), ['env', 'config'], true);
    if ($act === 'save' && !$locked) {
        $secret = is_string($_POST['client_secret'] ?? null) ? trim($_POST['client_secret']) : '';
        if (!preg_match('/^[\x21-\x7e]{8,300}$/', $secret)) {
            flash('err', 'client_secret ไม่ถูกต้อง — คัดลอกทั้งค่าจากหน้าแก้ไขแอปใน RVC-ONE โดยไม่มีช่องว่าง');
        } elseif (($r = RvcOne::probe($secret)) === 'invalid') {
            flash('err', 'RVC-ONE ไม่รับ client_secret นี้ (หรือแอปถูกปิดใช้งาน) จึงยังไม่ได้บันทึก');
        } else {
            RvcOne::saveSecret($secret);
            flash($r === 'ok' ? 'ok' : 'warn', $r === 'ok' ? 'บันทึกแล้ว และ RVC-ONE ยืนยันว่าใช้งานได้' : 'บันทึกแล้ว แต่ติดต่อ RVC-ONE ไม่ได้ จึงยังไม่ได้ตรวจว่าค่าถูกต้อง');
        }
    } elseif ($act === 'test' && RvcOne::configured()) {
        $r = RvcOne::probe();
        flash($r === 'ok' ? 'ok' : 'err', ['ok' => 'เชื่อมต่อ RVC-ONE ได้ และ client_secret ถูกต้อง', 'invalid' => 'RVC-ONE ไม่รับ client_secret ที่ใช้อยู่ หรือแอปถูกปิดใช้งาน', 'down' => 'ติดต่อ RVC-ONE ไม่ได้ในขณะนี้'][$r]);
    } elseif ($act === 'clear' && !$locked) {
        RvcOne::saveSecret('');
        Settings::set('login_mode', '');
        flash('ok', 'ลบ client_secret แล้ว ปุ่มเข้าสู่ระบบผ่าน RVC-ONE และการซิงค์ถูกปิด ทุกคนเข้าด้วยรหัสผ่านได้');
    } elseif ($act === 'mode') {
        if (input('login_mode') !== 'sso') {
            Settings::set('login_mode', '');
            flash('ok', 'บันทึกแล้ว เข้าสู่ระบบได้ทั้ง RVC-ONE และรหัสผ่าน');
        } elseif (Auth::ssoOnly()) {
            flash('ok', 'ใช้ RVC-ONE อย่างเดียวอยู่แล้ว');
        } elseif (!RvcOne::ssoEnabled() || RvcOne::probe() !== 'ok') {
            flash('err', 'เปิดใช้ RVC-ONE อย่างเดียวไม่ได้ เพราะทดสอบการเชื่อมต่อไม่ผ่าน');
        } elseif (!Auth::passwordOk((int) $me['id'], is_string($_POST['password'] ?? null) ? $_POST['password'] : '')) {
            flash('err', 'รหัสผ่านของคุณไม่ถูกต้อง จึงยังไม่ได้เปลี่ยน — ต้องมีผู้ดูแลระบบที่ใช้รหัสผ่านได้ไว้เข้าระบบเมื่อ RVC-ONE มีปัญหา (ตั้งรหัสผ่านได้ที่ ผู้ใช้และสิทธิ์)');
        } else {
            Settings::set('login_mode', 'sso');
            flash('ok', 'บันทึกแล้ว เข้าสู่ระบบผ่าน RVC-ONE อย่างเดียว ยกเว้นผู้ดูแลระบบ');
        }
    }
    redirect($self);
}

$source = RvcOne::secretSource();
$ready  = RvcOne::ready();
$locked = in_array($source, ['env', 'config'], true);
$only   = Auth::ssoOnly();
$noLink = $ready ? Database::all("SELECT username, display_name FROM users WHERE role <> 'admin' AND is_active = 1 AND oa_user_id IS NULL ORDER BY username") : [];
$start  = preg_replace('~callback\.php$~', 'login.php', RvcOne::redirectUri());
admin_header('เชื่อมต่อ RVC-ONE', 'sso');
?>
<div class="head">
  <div><h1>เชื่อมต่อ RVC-ONE</h1><p>ให้บุคลากรเข้าระบบจัดการด้วยบัญชี RVC-ONE และดึงรายชื่อมาผูกกับบัญชีเว็บ</p></div>
  <?= RvcOne::ssoEnabled() ? '<span class="pill ok">เปิดใช้งานแล้ว</span>' : '<span class="pill warn">ยังไม่พร้อมใช้งาน</span>' ?>
</div>
<?php if (!$ready): ?><div class="msg warn"><span>ต้องติดตั้งตารางข้อมูลก่อน — เปิดเมนู <a href="<?= e(url('admin/migrations.php')) ?>">Migrations</a> แล้วติดตั้งรายการที่รออยู่</span></div><?php endif; ?>
<section class="card">
  <h2 style="margin-top:0">1. ใส่ client_secret</h2>
  <?php if ($locked): ?>
    <p>ใช้ค่าจาก<?= $source === 'env' ? 'ตัวแปรแวดล้อม OA_CLIENT_SECRET' : 'ไฟล์ config/config.php' ?> บนเซิร์ฟเวอร์ — ถ้าต้องการตั้งค่าจากหน้านี้ ให้ลบค่านั้นออกก่อน</p>
  <?php else: ?>
  <form method="post" autocomplete="off">
    <?= Csrf::field() ?><input type="hidden" name="act" value="save">
    <label class="f" for="cs">client_secret<?= $source === 'admin' ? ' <span class="opt">(ตั้งค่าไว้แล้ว — วางค่าใหม่เมื่อต้องการเปลี่ยน)</span>' : '' ?></label>
    <input id="cs" type="password" name="client_secret" autocomplete="new-password" maxlength="300" spellcheck="false" required>
    <p class="hint">คัดลอกจาก RVC-ONE › หน้าแก้ไขแอป › แท็บ «การเชื่อมต่อ SSO» · ระบบทดสอบกับ RVC-ONE ก่อนบันทึก และเก็บแบบเข้ารหัส</p>
    <button class="btn" type="submit">ทดสอบและบันทึก</button>
  </form>
  <?php endif; ?>
  <?php if ($source !== ''): ?>
  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">
    <form method="post"><?= Csrf::field() ?><input type="hidden" name="act" value="test"><button class="btn sm ghost" type="submit">ทดสอบการเชื่อมต่อ</button></form>
    <?php if (!$locked): ?><form method="post" data-confirm="ลบ client_secret? ผู้ใช้จะเข้าสู่ระบบผ่าน RVC-ONE ไม่ได้จนกว่าจะใส่ใหม่"><?= Csrf::field() ?><input type="hidden" name="act" value="clear"><button class="linkbtn danger" type="submit">ลบ client_secret</button></form><?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<section class="card">
  <h2 style="margin-top:0">2. ตั้งค่าฝั่ง RVC-ONE</h2>
  <label class="f" for="v1">client_id</label><input id="v1" value="<?= e(RvcOne::clientId()) ?>" readonly onfocus="this.select()">
  <label class="f" for="v2">URL เริ่ม SSO ของแอป</label><input id="v2" value="<?= e($start) ?>" readonly onfocus="this.select()">
  <label class="f" for="v3">redirect_uri</label><input id="v3" value="<?= e(RvcOne::redirectUri()) ?>" readonly onfocus="this.select()">
  <p class="hint">และเปิดสิทธิ์ซิงค์ผู้ใช้ประเภทครูและบุคลากรให้แอปนี้</p>
</section>
<section class="card">
  <h2 style="margin-top:0">3. ดึงรายชื่อและผูกบัญชี</h2>
  <p>เปิด <a href="<?= e(url('admin/users.php')) ?>">ผู้ใช้และสิทธิ์</a> กด «ซิงค์ตอนนี้» แล้วกด «แต่งตั้งผู้ใช้จากรายชื่อ» เพื่อกำหนดบทบาท — ผู้ที่มีบัญชีเว็บอยู่แล้วให้แก้ไขบัญชีเดิมแล้วเลือก «บัญชี RVC-ONE» · ผู้ที่ยังไม่ได้แต่งตั้งจะเข้าระบบจัดการไม่ได้</p>
</section>
<section class="card">
  <h2 style="margin-top:0">4. วิธีเข้าสู่ระบบ</h2>
  <?php if (!RvcOne::ssoEnabled()): ?>
  <p>ตอนนี้เข้าด้วยชื่อผู้ใช้และรหัสผ่าน — เลือกวิธีอื่นได้เมื่อเชื่อมต่อ RVC-ONE แล้ว</p>
  <?php else: ?>
  <form method="post" autocomplete="off">
    <?= Csrf::field() ?><input type="hidden" name="act" value="mode">
    <label class="chk"><input type="radio" name="login_mode" value="both" <?= $only ? '' : 'checked' ?>> RVC-ONE หรือชื่อผู้ใช้และรหัสผ่าน</label>
    <label class="chk"><input type="radio" name="login_mode" value="sso" <?= $only ? 'checked' : '' ?>> RVC-ONE อย่างเดียว</label>
    <p class="hint">แบบ RVC-ONE อย่างเดียว ผู้ดูแลระบบยังเข้าด้วยรหัสผ่านได้จากลิงก์ในหน้าเข้าสู่ระบบ หรือเปิดตรงที่ <a href="<?= e(url('admin/login.php', ['local' => 1])) ?>"><?= e(url('admin/login.php', ['local' => 1])) ?></a> เผื่อ RVC-ONE มีปัญหา</p>
    <?php if ($noLink): ?><div class="msg warn"><span>ผู้เขียนข่าว <?= count($noLink) ?> คนยังไม่ได้ผูกบัญชี RVC-ONE และจะเข้าระบบไม่ได้ในแบบ RVC-ONE อย่างเดียว: <?= e(implode(', ', array_map(fn ($x) => $x['display_name'] ?: $x['username'], array_slice($noLink, 0, 10))) . (count($noLink) > 10 ? ' …' : '')) ?></span></div><?php endif; ?>
    <?php if (!$only): ?>
    <label class="f" for="mp">รหัสผ่านของคุณ <span class="opt">(เฉพาะเมื่อเลือก RVC-ONE อย่างเดียว)</span></label>
    <input id="mp" type="password" name="password" autocomplete="current-password">
    <p class="hint">เพื่อยืนยันว่ายังมีผู้ดูแลระบบที่เข้าด้วยรหัสผ่านได้</p>
    <?php endif; ?>
    <button class="btn" type="submit">บันทึกวิธีเข้าสู่ระบบ</button>
  </form>
  <?php endif; ?>
</section>
<?php admin_footer();
