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

  function fail(msg) {
    busy = false;
    clearInterval(timer);
    dlg.classList.add('is-bad');
    $('upd-tt').textContent = 'อัปโหลดไม่สำเร็จ';
    $('upd-s').textContent = 'กรุณาตรวจสอบข้อความด้านล่าง';
    $('upd-e').textContent = msg;
    $('upd-e').hidden = $('upd-x').hidden = false;
    $('upd-x').focus();
  }

  async function post(fields) {
    var body = new FormData();
    Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
    var r = await fetch(location.pathname, { method: 'POST', body: body, credentials: 'same-origin' });
    var j = null;
    try { j = await r.json(); } catch (e) { /* ไม่ใช่ JSON */ }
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

  document.addEventListener('submit', function (ev) {
    if (ev.defaultPrevented) return;
    var f = ev.target;
    if (f.hasAttribute('data-upload')) {
      ev.preventDefault();
      if (!busy) upload(f);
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
