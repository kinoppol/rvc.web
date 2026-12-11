// หน้าอัปเดตระบบ — ภาพเคลื่อนไหวและความคืบหน้าจริงทีละขั้น (ถ้าใช้ไม่ได้ ฟอร์มจะส่งแบบปกติ)
(function () {
  'use strict';
  var dlg = document.getElementById('upd');
  if (!dlg || !dlg.showModal || !window.fetch) return;

  var $ = function (id) { return document.getElementById(id); };
  var MODES = {
    check: { title: 'กำลังตรวจอัปเดต', done: 'ตรวจอัปเดตเรียบร้อย', steps: [['check', 'ติดต่อเซิร์ฟเวอร์ git']] },
    run: {
      title: 'กำลังอัปเดตระบบ', done: 'อัปเดตเรียบร้อยแล้ว', steps: [
        ['fetch', 'ดาวน์โหลดรุ่นล่าสุด'],
        ['apply', 'ติดตั้งไฟล์ใหม่'],
        ['migrate', 'ปรับปรุงฐานข้อมูล']
      ]
    }
  };
  var MIN_STEP = 900;      // แสดงแต่ละขั้นอย่างน้อยเท่านี้ (ms) ให้มองทัน
  var running = false;
  var wait = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };
  var reload = function () { location.replace(location.pathname); };

  function call(act, csrf) {
    var body = new FormData();
    body.append('_csrf', csrf);
    body.append('act', act);
    body.append('ajax', '1');
    return fetch(location.pathname, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) {
      if (r.redirected) throw new Error('การเข้าสู่ระบบหมดอายุ กรุณาเข้าสู่ระบบใหม่');
      return r.text().then(function (t) {
        var j = null;
        try { j = JSON.parse(t); } catch (e) { /* ไม่ใช่ JSON */ }
        if (!j) throw new Error('เซิร์ฟเวอร์ตอบกลับไม่ถูกต้อง (HTTP ' + r.status + ') — การอัปเดตอาจยังทำงานอยู่ รอสักครู่แล้วโหลดหน้าใหม่เพื่อตรวจผล');
        if (!j.ok) throw new Error(j.error + (j.out ? '\n' + j.out : ''));
        return j;
      });
    }, function () {
      throw new Error('การเชื่อมต่อขาดหาย — การอัปเดตอาจยังทำงานอยู่ รอสักครู่แล้วโหลดหน้าใหม่เพื่อตรวจผล');
    });
  }

  async function start(mode, csrf) {
    var m = MODES[mode], t0 = Date.now(), n = m.steps.length;
    running = true;
    dlg.classList.remove('is-ok', 'is-bad');
    $('upd-tt').textContent = m.title;
    $('upd-s').textContent = 'กรุณาอย่าปิดหน้านี้';
    $('upd-e').hidden = $('upd-x').hidden = true;
    $('upd-b').style.width = '4%';
    $('upd-steps').innerHTML = '';
    var items = m.steps.map(function (s) {
      var li = document.createElement('li');
      li.textContent = s[1];
      $('upd-steps').appendChild(li);
      return li;
    });
    var tick = function () {
      var s = Math.floor((Date.now() - t0) / 1000);
      $('upd-c').textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
    };
    tick();
    var timer = setInterval(tick, 500);
    dlg.showModal();

    var i = 0, title = m.done;
    try {
      for (; i < n; i++) {
        items[i].className = 'now';
        items[i].setAttribute('aria-current', 'step');
        $('upd-b').style.width = Math.round((i + 0.6) / n * 100) + '%';
        var res = (await Promise.all([call(m.steps[i][0], csrf), wait(MIN_STEP)]))[0];
        items[i].className = 'done';
        items[i].removeAttribute('aria-current');
        $('upd-b').style.width = Math.round((i + 1) / n * 100) + '%';
        if (mode === 'run' && res.uptodate) {
          title = 'ระบบเป็นรุ่นล่าสุดแล้ว';
          for (var k = i + 1; k < n; k++) items[k].hidden = true;
          break;
        }
        if (mode === 'check') title = res.behind ? 'มีรุ่นใหม่ ' + res.behind + ' รายการ' : 'ระบบเป็นรุ่นล่าสุดแล้ว';
      }
      $('upd-b').style.width = '100%';
      $('upd-tt').textContent = title;
      $('upd-s').textContent = 'กำลังโหลดหน้าใหม่';
      dlg.classList.add('is-ok');
      clearInterval(timer);
      await wait(1600);
      running = false;
      reload();
    } catch (err) {
      clearInterval(timer);
      running = false;
      items[i].className = 'fail';
      dlg.classList.add('is-bad');
      $('upd-tt').textContent = mode === 'check' ? 'ตรวจอัปเดตไม่สำเร็จ' : 'อัปเดตไม่สำเร็จ';
      $('upd-s').textContent = 'กรุณาตรวจสอบข้อความด้านล่าง';
      $('upd-e').textContent = err.message;
      $('upd-e').hidden = $('upd-x').hidden = false;
      $('upd-x').focus();
    }
  }

  // ทำงานหลัง admin.js (กล่องยืนยัน data-confirm) เพราะสคริปต์นี้โหลดแบบ defer
  document.addEventListener('submit', function (ev) {
    var mode = ev.target.getAttribute('data-update');
    if (!mode || ev.defaultPrevented) return;
    ev.preventDefault();
    if (!running) start(mode, ev.target.elements._csrf.value);
  });
  $('upd-x').addEventListener('click', reload);
  // กัน Esc ปิดหน้าต่าง และเตือนก่อนปิดแท็บระหว่างทำงาน
  dlg.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') ev.preventDefault(); });
  dlg.addEventListener('cancel', function (ev) { ev.preventDefault(); });
  window.addEventListener('beforeunload', function (ev) { if (running) { ev.preventDefault(); ev.returnValue = ''; } });
})();
