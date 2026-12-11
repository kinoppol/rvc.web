<?php /* หน้าต่างภาพเคลื่อนไหวขณะทำงาน — ใช้กับ assets/update.js และ assets/transfer.js */ ?>
<dialog class="upd" id="upd" aria-labelledby="upd-tt">
  <div class="upd-stage" aria-hidden="true">
    <svg class="upd-rings" viewBox="0 0 200 200">
      <circle class="trk" cx="100" cy="100" r="90"/>
      <circle class="arc a1" cx="100" cy="100" r="90" pathLength="100"/>
      <circle class="arc a2" cx="100" cy="100" r="78" pathLength="100"/>
      <g class="orb"><circle cx="100" cy="10" r="6"/></g>
    </svg>
    <div class="upd-core"><img src="<?= e(url('assets/seal.png')) ?>" alt=""></div>
    <div class="upd-pk"><i></i><i></i><i></i></div>
    <svg class="upd-mark ok" viewBox="0 0 60 60"><circle cx="30" cy="30" r="27"/><path d="M17 31l9 9 18-19" pathLength="100"/></svg>
    <svg class="upd-mark bad" viewBox="0 0 60 60"><circle cx="30" cy="30" r="27"/><path d="M20 20l20 20M40 20L20 40" pathLength="100"/></svg>
  </div>
  <h2 aria-live="polite"><span id="upd-tt">กำลังทำงาน</span><span class="upd-dots" aria-hidden="true"><i>.</i><i>.</i><i>.</i></span></h2>
  <p class="upd-s" id="upd-s">กรุณาอย่าปิดหน้านี้</p>
  <div class="upd-bar" aria-hidden="true"><b id="upd-b"></b></div>
  <ol class="upd-steps" id="upd-steps"></ol>
  <p class="upd-time">ใช้เวลา <span id="upd-c">0:00</span> นาที</p>
  <div class="upd-err" id="upd-e" role="alert" hidden></div>
  <button class="btn ghost" type="button" id="upd-x" hidden>ปิดและโหลดหน้าใหม่</button>
</dialog>
