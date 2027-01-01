// หน้าส่งออก/นำเข้าข้อมูล — ภาพเคลื่อนไหวขณะรอ และอัปโหลด zip เป็นชิ้นเล็ก (ไม่ติดเพดานขนาดอัปโหลดของเซิร์ฟเวอร์)
(function () {
  'use strict';
  var dlg = document.getElementById('upd');
  if (!dlg || !dlg.showModal || !window.fetch) return;
  var $ = function (id) { return document.getElementById(id); };
  var busy = false, timer = 0;

  function open(title, pct) {
    var t0 = Date.now();
    dlg.classList.remove('is-ok', 'is-bad');
    $('upd-tt').textContent = title;
    $('upd-s').textContent = 'กรุณาอย่าปิดหน้านี้';
    $('upd-b').style.width = (pct || 100) + '%';
    $('upd-e').hidden = $('upd-x').hidden = true;
    clearInterval(timer);
    timer = setInterval(function () {
      var s = Math.floor((Date.now() - t0) / 1000);
      $('upd-c').textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
    }, 500);
    if (!dlg.open) dlg.showModal();
  }

  function fail(msg, title) {
    busy = false;
    clearInterval(timer);
    dlg.classList.add('is-bad');
    $('upd-tt').textContent = title || 'อัปโหลดไม่สำเร็จ';
    $('upd-s').textContent = 'กรุณาตรวจสอบข้อความด้านล่าง';
    $('upd-e').textContent = msg;
    $('upd-e').hidden = $('upd-x').hidden = false;
    $('upd-x').focus();
  }

  async function post(fields) {
    var body = new FormData();
    (fields instanceof FormData ? Array.from(fields.entries()) : Object.entries(fields)).forEach(function (x) { body.append(x[0], x[1]); });
    var r = await fetch(location.pathname, { method: 'POST', body: body, credentials: 'same-origin' });
    var j = null;
    try { j = await r.json(); } catch (e) { /* ไม่ใช่ JSON */ }
    if (!j && !r.redirected && r.status >= 500) { var g = new Error('เซิร์ฟเวอร์ตอบช้าเกินกำหนด (HTTP ' + r.status + ')'); g.timeout = true; throw g; }
    if (!j) throw new Error(r.redirected ? 'การเข้าสู่ระบบหมดอายุ กรุณาเข้าสู่ระบบใหม่' : 'เซิร์ฟเวอร์ตอบกลับไม่ถูกต้อง (HTTP ' + r.status + ')');
    if (!j.ok) throw new Error(j.error);
    return j;
  }

  async function upload(form) {
    var file = form.elements.zip.files[0];
    if (!file) return;
    var csrf = form.elements._csrf.value, size = +form.getAttribute('data-chunk') || 524288;
    var id = Array.from(crypto.getRandomValues(new Uint8Array(16)), function (b) { return b.toString(16).padStart(2, '0'); }).join('');
    busy = true;
    open('กำลังอัปโหลดไฟล์', 2);
    try {
      for (var at = 0; at < file.size; at += size) {
        for (var tries = 1; ; tries++) {
          try {
            await post({ _csrf: csrf, act: 'chunk', upload: id, offset: at, part: new File([file.slice(at, at + size)], 'part') });
            break;
          } catch (err) {
            if (tries >= 3) throw err;
            await new Promise(function (r) { setTimeout(r, 1500); });
          }
        }
        var pct = Math.min(100, Math.round((at + size) / file.size * 100));
        $('upd-b').style.width = pct + '%';
        $('upd-s').textContent = 'อัปโหลดแล้ว ' + pct + '%';
      }
      $('upd-tt').textContent = 'กำลังตรวจไฟล์';
      var res = await post({ _csrf: csrf, act: 'finish', upload: id });
      dlg.classList.add('is-ok');
      busy = false;
      location.assign(res.next);
    } catch (err) {
      fail(err.message);
    }
  }

  var wait = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };

  function step(form, act, more) {
    var d = new FormData(form);
    d.set('act', act);
    Object.keys(more || {}).forEach(function (k) { d.set(k, more[k]); });
    return post(d);
  }

  // นำเข้าเป็นช่วงสั้นๆ — คำขอเดียวที่นานเกิน ~100 วินาทีจะถูก Cloudflare ตัด (Error 524)
  async function importData(form) {
    busy = true;
    open('กำลังสำรองข้อมูลเดิม', 3);
    try {
      await step(form, 'import_backup');
      $('upd-tt').textContent = 'กำลังนำเข้าไฟล์';
      var from = 0, files = 0, skipped = 0;
      while (from !== null) {
        var s;
        for (var tries = 1; ; tries++) {   // แตกไฟล์ช่วงเดิมซ้ำได้โดยไม่เสียหาย
          try { s = (await step(form, 'import_files', { from: from })).step; break; } catch (err) {
            if (tries >= 3) throw err;
            await wait(2000);
          }
        }
        files += s.files; skipped += s.skipped; from = s.next;
        var pct = from === null ? 95 : Math.max(5, Math.round(from / s.total * 95));
        $('upd-b').style.width = pct + '%';
        $('upd-s').textContent = 'นำเข้าไฟล์แล้ว ' + files.toLocaleString() + ' ไฟล์ — กรุณาอย่าปิดหน้านี้';
      }
      $('upd-tt').textContent = 'กำลังบันทึกลงฐานข้อมูล';
      var res = await step(form, 'import_data', { files: files, skipped: skipped });
      $('upd-b').style.width = '100%';
      dlg.classList.add('is-ok');
      busy = false;
      location.assign(res.next);
    } catch (err) {
      fail(err.message, 'นำเข้าไม่สำเร็จ');
    }
  }

  // สร้างไฟล์ส่งออก — ถ้าพร็อกซีตัดการเชื่อมต่อ เซิร์ฟเวอร์ยังทำงานต่อ จึงรอจนไฟล์ปรากฏ
  async function exportData(form) {
    busy = true;
    open('กำลังสร้างไฟล์ส่งออก');
    try {
      var before = (await step(form, 'latest')).file, res;
      try {
        res = await step(form, 'export', { ajax: 1 });
      } catch (err) {
        if (!err.timeout) throw err;
        $('upd-s').textContent = 'ข้อมูลมีขนาดใหญ่ เซิร์ฟเวอร์กำลังทำงานต่อ กรุณารอ';
        for (var i = 0; i < 180; i++) {
          await wait(5000);
          res = await step(form, 'latest').catch(function () { return null; });
          if (res && res.file && res.file !== before) break;
          res = null;
        }
        if (!res) throw new Error('สร้างไฟล์ไม่เสร็จภายใน 15 นาที — ตรวจพื้นที่ดิสก์แล้วลองใหม่');
      }
      busy = false;
      location.assign(res.next);
    } catch (err) {
      fail(err.message, 'สร้างไฟล์ไม่สำเร็จ');
    }
  }

  document.addEventListener('submit', function (ev) {
    if (ev.defaultPrevented) return;
    var f = ev.target;
    if (f.hasAttribute('data-upload')) {
      ev.preventDefault();
      if (!busy) upload(f);
    } else if (f.hasAttribute('data-import') || f.hasAttribute('data-export')) {
      ev.preventDefault();
      if (!busy) (f.hasAttribute('data-import') ? importData : exportData)(f);
    } else if (f.hasAttribute('data-busy')) {
      open(f.getAttribute('data-busy'));   // ฟอร์มส่งตามปกติ หน้าต่างนี้อยู่จนกว่าหน้าใหม่จะโหลด
    }
  });
  $('upd-x').addEventListener('click', function () { location.replace(location.pathname); });
  dlg.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') ev.preventDefault(); });
  dlg.addEventListener('cancel', function (ev) { ev.preventDefault(); });
  // กลับมาด้วยปุ่มย้อนกลับ: อย่าให้หน้าต่างค้าง
  window.addEventListener('pageshow', function (ev) { if (ev.persisted && dlg.open) dlg.close(); });
  window.addEventListener('beforeunload', function (ev) { if (busy) { ev.preventDefault(); ev.returnValue = ''; } });
})();
