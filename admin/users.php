<?php
declare(strict_types=1);

/* ผู้ใช้และสิทธิ์ — ผู้ดูแลระบบ (ทุกเมนู) / ผู้เขียนข่าว (ข่าวและป๊อปอัพของหน่วยงานตน) */

require __DIR__ . '/_init.php';
$me = Auth::require('admin');
Csrf::verify();

$id  = input_int('id');
$act = input('act');
$old = $id ? Database::one('SELECT * FROM users WHERE id = ?', [$id]) : null;
if ($id && !$old) {
    abort(404, 'ไม่พบผู้ใช้นี้');
}
$oa = RvcOne::ready();   // มีตารางรายชื่อจาก RVC-ONE แล้ว
$adminCount = fn() => (int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1");

if (is_post()) {
    if ($act === 'oa_sync') {
        session_write_close();   // รอบแรกอาจนานหลายนาที ไม่ให้หน้าอื่นของผู้ใช้ค้างรอ session
        ignore_user_abort(true);
        set_time_limit(0);
        $f = ['ok', ''];
        try {
            $r = $oa ? RvcOne::sync(input('full') === '1') : throw new RuntimeException('ต้องติดตั้ง migration ที่รออยู่ก่อน');
            $f = $r === null ? ['err', 'มีรอบซิงค์อื่นกำลังทำงานอยู่']
                : ['ok', "ซิงค์แล้ว: เพิ่ม {$r['added']} · อัปเดต {$r['updated']} · ระงับ {$r['suspended']} · ปิดบัญชีเว็บ {$r['disabled']}"];
        } catch (RuntimeException $ex) {
            $f = ['err', $ex->getMessage()];
        }
        Auth::startSession();
        flash(...$f);
        redirect(url('admin/users.php'));
    }
    if ($act === 'appoint') {
        $ids  = array_slice(array_unique(array_filter(array_map('intval', array_filter(is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [], 'is_string')), fn ($v) => $v > 0)), 0, 100);
        $role = input('role');
        $unit = input_int('unit_id') ?: null;
        $back = url('admin/users.php', ['act' => 'appoint', 'q' => input('q'), 'page' => input_int('page') ?: null]);
        if (!$oa || !$ids || !array_key_exists($role, Auth::ROLES) || ($unit && !Database::value('SELECT 1 FROM units WHERE id = ?', [$unit]))) {
            flash('err', !$ids ? 'เลือกบุคคลอย่างน้อย 1 คน' : 'เลือกบทบาทและหน่วยงานให้ถูกต้อง');
            redirect($back);
        }
        // เฉพาะผู้ที่ยังใช้งานอยู่ใน RVC-ONE ไม่ใช่นักเรียน และยังไม่มีบัญชีเว็บ
        $people = Database::all("SELECT o.* FROM oa_users o LEFT JOIN users x ON x.oa_user_id = o.id
            WHERE o.status = 'active' AND o.user_type <> 'student' AND x.id IS NULL AND o.id IN (" . implode(',', $ids) . ')');
        $done = [];
        foreach ($people as $p) {
            $name = $base = 'oa' . $p['id'];
            for ($i = 2; Database::value('SELECT id FROM users WHERE username = ?', [$name]); $i++) {
                $name = $base . '-' . $i;
            }
            $full = mb_substr(trim($p['first_name'] . ' ' . $p['last_name']), 0, 120);
            try {
                Database::insert('users', ['username' => $name, 'display_name' => $full, 'role' => $role, 'unit_id' => $unit, 'is_active' => 1,
                    'oa_user_id' => (int) $p['id'], 'password_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);
                $done[] = $full;
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23000') {   // ถูกแต่งตั้งพร้อมกันจากอีกหน้าหนึ่ง = ข้าม
                    throw $ex;
                }
            }
        }
        $skip = count($ids) - count($done);
        flash($done ? 'ok' : 'err', ($done ? 'แต่งตั้งเป็น' . Auth::ROLES[$role] . ' ' . count($done) . ' คน: ' . implode(', ', $done) : 'ไม่ได้แต่งตั้งใคร')
            . ($skip ? " · ข้าม $skip คนที่มีบัญชีแล้วหรือถูกระงับ" : ''));
        redirect($back);
    }
    if ($act === 'delete' && $old) {
        if ((int) $old['id'] === (int) $me['id']) {
            flash('err', 'ลบบัญชีของตัวเองไม่ได้');
        } elseif ($old['role'] === 'admin' && $adminCount() <= 1) {
            flash('err', 'ต้องมีผู้ดูแลระบบอย่างน้อย 1 คน');
        } else {
            Database::delete('users', $id);
            flash('ok', 'ลบผู้ใช้ "' . $old['username'] . '" แล้ว');
        }
        redirect(url('admin/users.php'));
    }
    $data = [
        'username'     => input('username'),
        'display_name' => mb_substr(input('display_name'), 0, 120),
        'role'         => array_key_exists(input('role'), Auth::ROLES) ? input('role') : 'editor',
        'unit_id'      => input_int('unit_id') ?: null,
        'is_active'    => (int) !empty($_POST['is_active']),
    ];
    $pass = (string) ($_POST['password'] ?? '');
    $errors = [];
    if ($oa) {
        $data['oa_user_id'] = input_int('oa_user_id') ?: null;
        if ($data['oa_user_id'] && $data['oa_user_id'] !== (int) ($old['oa_user_id'] ?? 0)) {
            $person = Database::one("SELECT * FROM oa_users WHERE id = ? AND status = 'active'", [$data['oa_user_id']]);
            if (!$person) {
                $errors[] = 'ไม่พบบุคคลนี้ในรายชื่อ RVC-ONE ที่ใช้งานอยู่';
            } elseif (Database::value('SELECT id FROM users WHERE oa_user_id = ? AND id <> ?', [$data['oa_user_id'], $id])) {
                $errors[] = 'บุคคลนี้ผูกกับบัญชีอื่นอยู่แล้ว';
            } elseif ($data['display_name'] === '') {
                $data['display_name'] = mb_substr(trim($person['first_name'] . ' ' . $person['last_name']), 0, 120);
            }
        }
    }
    // บัญชีใหม่ที่ผูก RVC-ONE ไม่ต้องมีรหัสผ่าน (เข้าผ่าน RVC-ONE อย่างเดียว)
    $ssoOnly = !$old && $pass === '' && !empty($data['oa_user_id']);
    if (!preg_match('/^[A-Za-z0-9_.\-]{3,60}$/', $data['username'])) {
        $errors[] = 'ชื่อผู้ใช้ต้องยาว 3–60 ตัว ใช้ได้เฉพาะ a-z, 0-9, _ . -';
    } elseif (Database::value('SELECT id FROM users WHERE username = ? AND id <> ?', [$data['username'], $id])) {
        $errors[] = 'ชื่อผู้ใช้นี้ถูกใช้แล้ว';
    }
    if ((!$old && !$ssoOnly) || $pass !== '') {
        if (mb_strlen($pass) < 8 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) {
            $errors[] = 'รหัสผ่านต้องยาวอย่างน้อย 8 ตัว และมีทั้งตัวอักษรและตัวเลข';
        } elseif ($pass !== (string) ($_POST['password_confirm'] ?? '')) {
            $errors[] = 'รหัสผ่านและยืนยันรหัสผ่านไม่ตรงกัน';
        }
    }
    if ($old && $old['role'] === 'admin' && ($data['role'] !== 'admin' || !$data['is_active']) && $adminCount() <= 1) {
        $errors[] = 'ต้องมีผู้ดูแลระบบที่ใช้งานได้อย่างน้อย 1 คน';
    }
    if ($old && (int) $old['id'] === (int) $me['id'] && (!$data['is_active'] || $data['role'] !== 'admin')) {
        $errors[] = 'ไม่สามารถลดสิทธิ์หรือปิดบัญชีของตัวเองได้';
    }
    if ($errors) {
        flash('err', implode("\n", $errors));
        redirect(url('admin/users.php', ['act' => $id ? 'edit' : 'new', 'id' => $id ?: null]));
    }
    if ($pass !== '' || $ssoOnly) {
        $data['password_hash'] = password_hash($ssoOnly ? bin2hex(random_bytes(32)) : $pass, PASSWORD_DEFAULT);
    }
    $old ? Database::update('users', $data, $id) : ($id = Database::insert('users', $data));
    flash('ok', 'บันทึกผู้ใช้ "' . $data['username'] . '" แล้ว');
    redirect(url('admin/users.php'));
}

$units = Database::all("SELECT id, name, kind FROM units ORDER BY FIELD(kind,'department','division','work'), sort, name");

if ($act === 'new' || $old) {
    $u = $old ?? ['id' => 0, 'username' => '', 'display_name' => '', 'role' => 'editor', 'unit_id' => null, 'is_active' => 1];
    $people = $oa ? Database::all("SELECT o.* FROM oa_users o LEFT JOIN users x ON x.oa_user_id = o.id
        WHERE o.id = ? OR (o.status = 'active' AND o.user_type <> 'student' AND x.id IS NULL) ORDER BY o.first_name, o.last_name", [(int) ($u['oa_user_id'] ?? 0)]) : [];
    admin_header($u['id'] ? 'แก้ไขผู้ใช้' : 'เพิ่มผู้ใช้', 'users');
    ?>
    <form method="post" autocomplete="off">
    <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
    <div class="head">
      <div><a class="back" href="<?= e(url('admin/users.php')) ?>">‹ กลับไปรายการผู้ใช้</a><h1><?= $u['id'] ? e($u['username']) : 'เพิ่มผู้ใช้' ?></h1></div>
      <div class="acts"><button class="btn" type="submit">บันทึก</button></div>
    </div>
    <div class="cols">
      <section class="card wide" style="display:block">
        <div class="grid2">
          <div><label class="f" for="un">ชื่อผู้ใช้</label><input id="un" name="username" value="<?= e($u['username']) ?>" pattern="[A-Za-z0-9_.\-]{3,60}" required></div>
          <div><label class="f" for="dn">ชื่อที่แสดง</label><input id="dn" name="display_name" value="<?= e($u['display_name']) ?>"></div>
        </div>
        <div class="grid2">
          <div><label class="f" for="pw">รหัสผ่าน<?= $u['id'] ? ' <span class="opt">(เว้นว่างถ้าไม่เปลี่ยน)</span>' : '' ?></label><input id="pw" type="password" name="password" autocomplete="new-password" <?= $u['id'] || $people ? '' : 'required' ?>></div>
          <div><label class="f" for="pc">ยืนยันรหัสผ่าน</label><input id="pc" type="password" name="password_confirm" autocomplete="new-password"></div>
        </div>
        <p class="hint">อย่างน้อย 8 ตัว มีทั้งตัวอักษรและตัวเลข<?= !$u['id'] && $people ? ' · เว้นว่างได้ถ้าเลือกบุคคลจาก RVC-ONE ด้านล่าง' : '' ?></p>
        <?php if ($people || !empty($u['oa_user_id'])): ?>
        <label class="f" for="oa">บัญชี RVC-ONE <span class="opt">(ไม่บังคับ)</span></label>
        <select id="oa" name="oa_user_id"><option value="">— ไม่ผูก —</option>
        <?php if (!empty($u['oa_user_id']) && !in_array((int) $u['oa_user_id'], array_map('intval', array_column($people, 'id')), true)): ?><option value="<?= (int) $u['oa_user_id'] ?>" selected>รหัส <?= (int) $u['oa_user_id'] ?> (ไม่อยู่ในรายชื่อ)</option><?php endif; ?>
        <?php foreach ($people as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) ($u['oa_user_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e(trim($p['first_name'] . ' ' . $p['last_name']) . ($p['department'] !== '' ? ' · ' . $p['department'] : '') . ($p['status'] === 'suspended' ? ' (ถูกระงับ)' : '')) ?></option><?php endforeach; ?></select>
        <p class="hint">ผู้ที่เลือกจะลงชื่อเข้าใช้ผ่าน RVC-ONE ด้วยบัญชีนี้ได้ และบัญชีจะถูกปิดเมื่อ RVC-ONE ระงับผู้ใช้</p>
        <?php endif; ?>
      </section>
      <aside class="narrow"><section class="card">
        <label class="f" for="ro">สิทธิ์</label>
        <select id="ro" name="role"><?php foreach (Auth::ROLES as $k => $v): ?><option value="<?= $k ?>" <?= $u['role'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
        <div class="hint">ผู้เขียนข่าว: เขียนข่าวของหน่วยงานตน (ต้องรออนุมัติ) และตั้งป๊อปอัพได้</div>
        <label class="f" for="ut">หน่วยงานที่ดูแล</label>
        <select id="ut" name="unit_id"><option value="">— ไม่ระบุ —</option><?php foreach ($units as $un): ?><option value="<?= (int) $un['id'] ?>" <?= (int) $u['unit_id'] === (int) $un['id'] ? 'selected' : '' ?>><?= e(unit_title($un)) ?></option><?php endforeach; ?></select>
        <label class="chk top"><input type="checkbox" name="is_active" value="1" <?= $u['is_active'] ? 'checked' : '' ?>> เปิดใช้งานบัญชี</label>
        <?php if ($u['id'] && (int) $u['id'] !== (int) $me['id']): ?><p style="margin:12px 0 0"><button class="linkbtn danger" type="submit" form="del-form">ลบผู้ใช้นี้</button></p><?php endif; ?>
      </section></aside>
    </div>
    </form>
    <?php if ($u['id']): ?><form id="del-form" method="post" data-confirm="ลบผู้ใช้นี้?"><?= Csrf::field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"></form><?php endif;
    admin_footer();
    exit;
}

if ($act === 'appoint' && $oa) {
    $q      = input('q');
    $where  = "o.status = 'active' AND o.user_type <> 'student'";
    $params = [];
    foreach (array_slice(preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5) as $word) {
        $where   .= " AND CONCAT_WS(' ', o.first_name, o.last_name, o.department, o.position) LIKE ?";
        $params[] = '%' . addcslashes($word, '%_\\') . '%';
    }
    $pg     = paginate((int) Database::value("SELECT COUNT(*) FROM oa_users o WHERE $where", $params), 50, input_int('page', 1));
    $people = Database::all("SELECT o.*, x.id AS uid, x.role, x.is_active FROM oa_users o LEFT JOIN users x ON x.oa_user_id = o.id
        WHERE $where ORDER BY o.first_name, o.last_name, o.id LIMIT {$pg['limit']} OFFSET {$pg['offset']}", $params);
    admin_header('แต่งตั้งผู้ใช้จาก RVC-ONE', 'users');
    ?>
    <div class="head">
      <div><a class="back" href="<?= e(url('admin/users.php')) ?>">‹ กลับไปรายการผู้ใช้</a><h1>แต่งตั้งผู้ใช้จาก RVC-ONE</h1>
        <p>เลือกบุคคล กำหนดบทบาท แล้วผู้นั้นเข้าสู่ระบบผ่าน RVC-ONE ได้ทันทีโดยไม่ต้องตั้งรหัสผ่าน</p></div>
    </div>
    <div class="msg info"><span>ผู้ที่มีบัญชีเว็บแบบใช้รหัสผ่านอยู่แล้ว ให้แก้ไขบัญชีเดิมแล้วเลือก «บัญชี RVC-ONE» แทน เพื่อไม่ให้มีสองบัญชี</span></div>
    <section class="tbl">
      <form class="bar" method="get"><input type="hidden" name="act" value="appoint">
        <label for="q" class="sr">ค้นหาบุคคล</label><input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="ค้นหาชื่อ แผนก หรือตำแหน่ง">
        <button class="btn ghost" type="submit">ค้นหา</button>
      </form>
      <form method="post" data-confirm="แต่งตั้งผู้ที่เลือกตามบทบาทที่กำหนด?">
        <?= Csrf::field() ?><input type="hidden" name="act" value="appoint"><input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="page" value="<?= $pg['page'] ?>">
        <div class="bar">
          <label for="ro">บทบาท</label>
          <select id="ro" name="role" required><option value="">— เลือก —</option><?php foreach (Auth::ROLES as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select>
          <label for="ut">หน่วยงานที่ดูแล</label>
          <select id="ut" name="unit_id" style="max-width:280px"><option value="">— ไม่ระบุ —</option><?php foreach ($units as $un): ?><option value="<?= (int) $un['id'] ?>"><?= e(unit_title($un)) ?></option><?php endforeach; ?></select>
          <button class="btn" type="submit">แต่งตั้งผู้ที่เลือก</button>
        </div>
        <div class="tw"><table style="min-width:640px">
          <thead><tr><th style="width:44px"><span class="sr">เลือก</span></th><th>ชื่อ</th><th>แผนก / ตำแหน่ง</th><th>บทบาทในเว็บ</th><th></th></tr></thead>
          <tbody>
          <?php if (!$people): ?><tr><td colspan="5" class="empty"><?= $q !== '' ? 'ไม่พบบุคคลที่ค้นหา' : 'ยังไม่มีรายชื่อ — กลับไปกด «ซิงค์ตอนนี้» ก่อน' ?></td></tr><?php endif; ?>
          <?php foreach ($people as $p): $full = trim($p['first_name'] . ' ' . $p['last_name']); ?>
            <tr class="row"><td><?php if (!$p['uid']): ?><input type="checkbox" id="p<?= (int) $p['id'] ?>" name="ids[]" value="<?= (int) $p['id'] ?>" style="width:18px;height:18px"><?php endif; ?></td>
              <td><label for="p<?= (int) $p['id'] ?>"><b><?= e($full) ?></b></label></td>
              <td class="mute"><?= e(implode(' · ', array_filter([$p['department'], $p['position']], fn ($v) => $v !== '')) ?: '—') ?></td>
              <td><?= $p['uid'] ? '<span class="pill ok">' . e(Auth::ROLES[$p['role']] ?? $p['role']) . '</span>' . ($p['is_active'] ? '' : ' <span class="pill mute">ปิดใช้งาน</span>') : '<span class="mute">ยังไม่แต่งตั้ง</span>' ?></td>
              <td class="r"><?php if ($p['uid']): ?><a class="btn sm ghost" href="<?= e(url('admin/users.php', ['act' => 'edit', 'id' => $p['uid']])) ?>">เปลี่ยนบทบาท</a><?php endif; ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </form>
      <?php if ($pg['pages'] > 1): ?>
        <nav class="pager" aria-label="หน้า"><?php for ($i = 1; $i <= $pg['pages']; $i++): ?>
          <?php if ($i === $pg['page']): ?><span class="on"><?= $i ?></span><?php else: ?><a href="<?= e(url('admin/users.php', ['act' => 'appoint', 'q' => $q, 'page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
        <?php endfor; ?></nav>
      <?php endif; ?>
    </section>
    <?php
    admin_footer();
    exit;
}

$rows = Database::all('SELECT s.*, u.name AS unit_name, u.kind FROM users s LEFT JOIN units u ON u.id = s.unit_id ORDER BY s.role, s.username');
admin_header('ผู้ใช้และสิทธิ์', 'users');
?>
<div class="head">
  <div><h1>ผู้ใช้และสิทธิ์</h1><p>กำหนดผู้ดูแลแต่ละหน่วยงานให้เขียนข่าวของตนเองได้</p></div>
  <a class="btn big" href="<?= e(url('admin/users.php', ['act' => 'new'])) ?>">+ เพิ่มผู้ใช้</a>
</div>
<?php if (RvcOne::ssoEnabled()): $last = RvcOne::lastResult(); ?>
<section class="card" style="margin-bottom:20px">
  <b>รายชื่อจาก RVC-ONE</b>
  <p class="hint"><?= number_format((int) Database::value("SELECT COUNT(*) FROM oa_users WHERE status = 'active'")) ?> คนที่ใช้งานอยู่ ·
    <?php if ($last['running']): ?>กำลังซิงค์<?php elseif (!isset($last['ok'])): ?>ยังไม่เคยซิงค์<?php else: ?>ซิงค์ล่าสุด <?= e(thai_date($last['started_at'], 'time')) ?> <?= $last['ok'] ? 'สำเร็จ' : 'ไม่สำเร็จ: ' . e($last['error'] ?? '') ?><?php endif; ?></p>
  <?php if (!empty($last['kept_admin'])): ?><div class="msg warn">ผู้ดูแลคนเดียวที่เหลือถูกระงับใน RVC-ONE แต่บัญชีเว็บยังเปิดอยู่</div><?php endif; ?>
  <form method="post"><?= Csrf::field() ?><input type="hidden" name="act" value="oa_sync">
    <a class="btn sm" href="<?= e(url('admin/users.php', ['act' => 'appoint'])) ?>">แต่งตั้งผู้ใช้จากรายชื่อ</a>
    <button class="btn sm ghost" type="submit">ซิงค์ตอนนี้</button> <button class="btn sm ghost" type="submit" name="full" value="1">ดึงทั้งหมดใหม่</button></form>
</section>
<?php else: ?>
<div class="msg info"><span>ยังไม่ได้เปิดใช้การเข้าสู่ระบบและซิงค์รายชื่อผ่าน RVC-ONE — <a href="<?= e(url('admin/sso.php')) ?>">ตั้งค่าการเชื่อมต่อ</a></span></div>
<?php endif; ?>
<section class="tbl"><div class="tw"><table style="min-width:640px">
  <thead><tr><th>ผู้ใช้</th><th>สิทธิ์</th><th>หน่วยงาน</th><th>เข้าระบบล่าสุด</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $u): ?>
    <tr class="row"><td><b><?= e($u['display_name'] ?: $u['username']) ?></b><?= (int) $u['id'] === (int) $me['id'] ? ' <span class="pill info">คุณ</span>' : '' ?><?= $u['is_active'] ? '' : ' <span class="pill mute">ปิดใช้งาน</span>' ?><?= !empty($u['oa_user_id']) ? ' <span class="pill ok">RVC-ONE</span>' : '' ?>
      <?php if ($u['display_name'] !== ''): ?><div class="small mute"><?= e($u['username']) ?></div><?php endif; ?></td>
      <td><?= e(Auth::ROLES[$u['role']] ?? $u['role']) ?></td><td class="mute"><?= $u['unit_name'] ? e(unit_title(['name' => $u['unit_name'], 'kind' => $u['kind']])) : '—' ?></td>
      <td class="small mute"><?= e(thai_date($u['last_login_at'], 'time')) ?></td>
      <td class="r"><a class="btn sm ghost" href="<?= e(url('admin/users.php', ['act' => 'edit', 'id' => $u['id']])) ?>">แก้ไข</a></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div></section>
<?php admin_footer();
