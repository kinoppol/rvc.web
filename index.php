<?php
declare(strict_types=1);

/* หน้าแรก — ตามดีไซน์ Main.dc.html / Mobile.dc.html */

require __DIR__ . '/app/bootstrap.php';

$cats = public_categories();
$cat = array_key_exists(input('cat'), $cats) ? input('cat') : (isset($cats['hot']) && latest_news(1, 'hot') ? 'hot' : 'pr');   // แท็บแรก: ฮอตอัพเดต (ถ้าเปิดแสดงและมีข่าว)
$news = latest_news(5, $cat);
$lead = $news[0] ?? null;
$rest = array_slice($news, 1);
$notice = latest_news(1, 'pr')[0] ?? null;
$groups = departments_by_group();
$gallery = latest_news(5, 'activity', null, true);
$deptCount = array_sum(array_map('count', $groups));
$director = Settings::get('director_name', '[ชื่อ–สกุล]');
// กล่องสารจากผู้อำนวยการแสดงเฉพาะเมื่อหน้า "สารจากผู้อำนวยการ" เผยแพร่อยู่
$showDirector = (bool) Database::value("SELECT is_published FROM pages WHERE slug = 'director-message'");
$applyUrl = Settings::get('apply_url') ?: page_url('curriculum');
$arches = require BASE_PATH . '/app/views/hero_arches.php';
$slides = active_slides();

$pageTitle  = '';
$nav        = 'home';
$popupWhere = 'home';
require BASE_PATH . '/app/views/header.php';
?>
<script>/* ฉากเปิดตราวิทยาลัย: แสดงครั้งแรกที่เข้าเว็บ และทุกครั้งที่รีเฟรช — ข้ามเมื่อกลับมาหน้าแรกจากการคลิกลิงก์หรือปุ่มย้อนกลับ */try{var n=performance.getEntriesByType&&performance.getEntriesByType('navigation')[0],r=n?n.type==='reload':!!performance.navigation&&performance.navigation.type===1;if(!r&&sessionStorage.getItem('rvc-intro'))document.documentElement.classList.add('no-intro');sessionStorage.setItem('rvc-intro','1')}catch(e){}</script>
<section class="hero<?= $slides ? ' has-slides' : '' ?>"<?= $slides ? ' aria-roledescription="carousel" aria-label="ภาพเด่นหน้าแรก"' : '' ?>>
  <div class="hero-track" id="hero-track">
  <div class="hero-slide is-on" data-slide="0"<?= $slides ? ' role="group" aria-roledescription="slide" aria-label="1 จาก ' . (count($slides) + 1) . '"' : '' ?>>
  <div class="wrap hero-in">
    <div class="hero-text">
      <div class="aff"><?= e(Settings::get('affiliation')) ?></div>
      <div class="rule" aria-hidden="true"></div>
      <h1 class="hd" style="--n:<?= max(1, mb_strlen((string) preg_replace('/\p{M}/u', '', Settings::get('site_name')))) /* จำนวนตัวอักษรไม่นับสระ/วรรณยุกต์บน-ล่าง ใช้คำนวณขนาดให้พอดีบรรทัดเดียว */ ?>"><?= e(Settings::get('site_name')) ?></h1>
      <p class="lead"><?= e(Settings::get('hero_lead')) ?></p>
      <div class="cta">
        <a class="btn-gold" href="<?= e($applyUrl) ?>"<?= Settings::get('apply_url') ? ' target="_blank" rel="noopener"' : '' ?>><?= e(Settings::get('apply_label', 'สมัครเรียน')) ?><span aria-hidden="true">→</span></a>
        <a class="btn-outline" href="<?= e(page_url('about')) ?>">รู้จักวิทยาลัย</a>
      </div>
    </div>
    <div class="hexes" role="group" aria-label="ภาพวิทยาลัย">
      <svg class="hex-bg" viewBox="0 0 250 202.07" aria-hidden="true" focusable="false">
        <defs><clipPath id="hex" clipPathUnits="objectBoundingBox"><path d="M0.435 0.0325Q0.5 0 0.565 0.0325L0.935 0.2175Q1 0.25 1 0.315L1 0.685Q1 0.75 0.935 0.7825L0.565 0.9675Q0.5 1 0.435 0.9675L0.065 0.7825Q0 0.75 0 0.685L0 0.315Q0 0.25 0.065 0.2175Z"/></clipPath></defs>
        <path class="l" d="M243.825 6.4569Q250 2.8917 256.175 6.4569L291.325 26.7507Q297.5 30.3159 297.5 37.4461L297.5 78.0339Q297.5 85.1641 291.325 88.7293L256.175 109.023Q250 112.588 243.825 109.023L208.675 88.7293Q202.5 85.1641 202.5 78.0339L202.5 37.4461Q202.5 30.3159 208.675 26.7507ZM-6.175 93.0569Q0 89.4917 6.175 93.0569L41.325 113.351Q47.5 116.916 47.5 124.046L47.5 164.634Q47.5 171.764 41.325 175.329L6.175 195.623Q0 199.188 -6.175 195.623L-41.325 175.329Q-47.5 171.764 -47.5 164.634L-47.5 124.046Q-47.5 116.916 -41.325 113.351ZM293.825 93.0569Q300 89.4917 306.175 93.0569L341.325 113.351Q347.5 116.916 347.5 124.046L347.5 164.634Q347.5 171.764 341.325 175.329L306.175 195.623Q300 199.188 293.825 195.623L258.675 175.329Q252.5 171.764 252.5 164.634L252.5 124.046Q252.5 116.916 258.675 113.351ZM93.825 -80.1531Q100 -83.7183 106.175 -80.1531L141.325 -59.8593Q147.5 -56.2941 147.5 -49.1639L147.5 -8.5761Q147.5 -1.4459 141.325 2.1193L106.175 22.4131Q100 25.9783 93.825 22.4131L58.675 2.1193Q52.5 -1.4459 52.5 -8.5761L52.5 -49.1639Q52.5 -56.2941 58.675 -59.8593ZM193.825 -80.1531Q200 -83.7183 206.175 -80.1531L241.325 -59.8593Q247.5 -56.2941 247.5 -49.1639L247.5 -8.5761Q247.5 -1.4459 241.325 2.1193L206.175 22.4131Q200 25.9783 193.825 22.4131L158.675 2.1193Q152.5 -1.4459 152.5 -8.5761L152.5 -49.1639Q152.5 -56.2941 158.675 -59.8593ZM43.825 179.657Q50 176.092 56.175 179.657L91.325 199.951Q97.5 203.516 97.5 210.646L97.5 251.234Q97.5 258.364 91.325 261.929L56.175 282.223Q50 285.788 43.825 282.223L8.675 261.929Q2.5 258.364 2.5 251.234L2.5 210.646Q2.5 203.516 8.675 199.951ZM143.825 179.657Q150 176.092 156.175 179.657L191.325 199.951Q197.5 203.516 197.5 210.646L197.5 251.234Q197.5 258.364 191.325 261.929L156.175 282.223Q150 285.788 143.825 282.223L108.675 261.929Q102.5 258.364 102.5 251.234L102.5 210.646Q102.5 203.516 108.675 199.951ZM243.825 179.657Q250 176.092 256.175 179.657L291.325 199.951Q297.5 203.516 297.5 210.646L297.5 251.234Q297.5 258.364 291.325 261.929L256.175 282.223Q250 285.788 243.825 282.223L208.675 261.929Q202.5 258.364 202.5 251.234L202.5 210.646Q202.5 203.516 208.675 199.951Z"/>
        <path class="g" d="M25.05 111.805Q27 110.68 28.95 111.805L40.05 118.214Q42 119.34 42 121.591L42 134.409Q42 136.66 40.05 137.786L28.95 144.195Q27 145.321 25.05 144.195L13.95 137.786Q12 136.66 12 134.409L12 121.591Q12 119.34 13.95 118.214Z"/><path class="b" d="M223.79 33.646Q226 32.3701 228.21 33.646L240.79 40.9091Q243 42.185 243 44.7369L243 59.2631Q243 61.815 240.79 63.0909L228.21 70.354Q226 71.6299 223.79 70.354L211.21 63.0909Q209 61.815 209 59.2631L209 44.7369Q209 42.185 211.21 40.9091Z"/><path class="b2" d="M11.22 96.5221Q12 96.0718 12.78 96.5221L17.22 99.0856Q18 99.5359 18 100.437L18 105.563Q18 106.464 17.22 106.914L12.78 109.478Q12 109.928 11.22 109.478L6.78 106.914Q6 106.464 6 105.563L6 100.437Q6 99.5359 6.78 99.0856Z"/><path class="g2" d="M243.155 74.9823Q244 74.4944 244.845 74.9823L249.655 77.7594Q250.5 78.2472 250.5 79.2229L250.5 84.7771Q250.5 85.7528 249.655 86.2406L244.845 89.0177Q244 89.5056 243.155 89.0177L238.345 86.2406Q237.5 85.7528 237.5 84.7771L237.5 79.2229Q237.5 78.2472 238.345 77.7594Z"/>
      </svg>
      <?php foreach ($arches as $a): $src = url('assets/hero/' . $a['file']); ?>
        <a class="hex" href="<?= e($src) ?>" data-lightbox style="--ad:<?= $a['delay'] ?>" aria-label="ดูภาพขยาย: <?= e($a['alt']) ?>"><span><img src="<?= e($src) ?>" alt="<?= e($a['alt']) ?>" style="object-position:<?= $a['pos'] ?> 50%" decoding="sync" draggable="false"></span></a>
      <?php endforeach; ?>
    </div>
  </div>
  </div>
  <?php foreach ($slides as $i => $sl): $src = upload_url($sl['image']); ?>
  <div class="hero-slide img" data-slide="<?= $i + 1 ?>" role="group" aria-roledescription="slide" aria-label="<?= $i + 2 ?> จาก <?= count($slides) + 1 ?>" aria-hidden="true">
    <span class="bg" style="background-image:url(<?= e($src) ?>)"></span>
    <?php if ($sl['link_url'] !== ''): ?><a class="hs-link" href="<?= e($sl['link_url']) ?>" tabindex="-1"><?php endif; ?>
    <img src="<?= e($src) ?>" alt="<?= e($sl['title']) ?>" loading="lazy" decoding="async">
    <?php if ($sl['link_url'] !== ''): ?></a><?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php if ($slides): ?>
  <div class="hero-ctl">
    <button type="button" class="hc-arrow prev" data-hero="prev" aria-label="ภาพก่อนหน้า"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
    <button type="button" class="hc-arrow next" data-hero="next" aria-label="ภาพถัดไป"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
    <div class="hc-bar">
      <button type="button" class="hc-play" data-hero="pause" aria-label="หยุดเลื่อนอัตโนมัติ"><svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path class="i-pause" d="M7 5h3v14H7zM14 5h3v14h-3z" fill="currentColor"/><path class="i-play" d="M8 5l11 7-11 7z" fill="currentColor"/></svg></button>
      <?php for ($i = 0; $i <= count($slides); $i++): ?><button type="button" class="hc-dot<?= $i === 0 ? ' on' : '' ?>" data-go="<?= $i ?>" aria-label="<?= $i === 0 ? 'ฉากเปิด' : e($slides[$i - 1]['title']) ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>><span></span></button><?php endfor; ?>
    </div>
  </div>
  <?php endif; ?>
  </div>
  <div class="groupbar"><div class="wrap">
    <?php foreach ($groups as $key => $depts): $g = unit_group($key); ?>
      <a class="ul" href="#dept-<?= e($key) ?>" style="border-top-color:<?= e($g['light']) ?>"><div class="hd n"><?= e($g['label']) ?></div><div class="c"><?= count($depts) ?> แผนกวิชา</div></a>
    <?php endforeach; ?>
  </div>
  </div>
  <div class="curtain" aria-hidden="true"><div class="curtain-in">
    <div class="seal-wrap"><img class="seal" src="<?= e(url('assets/seal.png')) ?>" alt=""></div>
    <div class="hd name"><?= e(Settings::get('site_name')) ?></div>
    <div class="line"></div>
    <div class="en"><?= e(Settings::get('site_name_en')) ?></div></div></div>
</section>

<?php if ($notice): ?>
<div class="notice"><div class="wrap">
  <span class="tag hd">ประกาศ</span>
  <a class="item ul" href="<?= e(news_url($notice)) ?>"><span class="d"><?= e(thai_date($notice['published_at'], 'short')) ?></span><?= e($notice['title']) ?></a>
  <a class="all" href="<?= e(url('news.php', ['cat' => 'pr'])) ?>">ประกาศทั้งหมด →</a>
</div></div>
<?php endif; ?>

<section id="news" class="sec">
  <div class="wrap">
    <div class="sec-h">
      <h2 class="hd">ข่าวสาร</h2>
      <nav class="tabs" aria-label="หมวดข่าว">
        <?php foreach ($cats as $k => $label): ?>
          <a href="<?= e(url('', ['cat' => $k])) ?>#news" class="<?= trim(($k === $cat ? 'on' : '') . ($k === 'hot' ? ' hot' : '')) ?>" <?= $k === $cat ? 'aria-current="true"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>
    </div>
    <?php if (!$lead): ?>
      <p class="empty">ยังไม่มีข่าวในหมวด<?= e(NEWS_CATEGORIES[$cat]) ?></p>
    <?php else: [$tag, $color, $tint] = news_tag($lead); ?>
    <div class="news-lead-wrap">
      <a class="news-lead ph" href="<?= e(news_url($lead)) ?>">
        <div class="cover"<?= news_cover_attr($lead, $tint) ?>></div>
        <div class="meta" style="color:<?= e($color) ?>"><?= e($tag) ?> <span>· <?= e(thai_date($lead['published_at'], 'short')) ?></span></div>
        <h3 class="hd cap"><?= e($lead['title']) ?></h3>
        <?php if ($lead['excerpt']): ?><p><?= e(str_limit($lead['excerpt'], 160)) ?></p><?php endif; ?>
      </a>
      <div class="news-side">
        <?php foreach ($rest as $n): [$tag, $color, $tint] = news_tag($n); ?>
          <a class="news-row ph" href="<?= e(news_url($n)) ?>">
            <div class="th"<?= news_cover_attr($n, $tint) ?>></div>
            <div><div class="m"><span style="color:<?= e($color) ?>;font-weight:600"><?= e($tag) ?></span> · <?= e(thai_date($n['published_at'], 'short')) ?></div>
            <div class="t cap"><?= e($n['title']) ?></div></div>
          </a>
        <?php endforeach; ?>
        <a class="morelink" href="<?= e(url('news.php', ['cat' => $cat])) ?>">ข่าวทั้งหมดในหมวดนี้ →</a>
      </div>
    </div>
    <?php endif; ?>
  </div>
  <?php if (Facebook::due()): ?><span hidden data-fb-sync="<?= e(url('fb_sync.php')) ?>"></span><?php endif; ?>
</section>

<section id="depts" class="sec alt">
  <div class="wrap">
    <div style="display:flex;flex-wrap:wrap;gap:16px 48px;align-items:baseline;margin-bottom:32px">
      <h2 class="hd h2" style="margin:0">แผนกวิชา</h2>
      <p style="margin:0;color:var(--mute);max-width:40em">เปิดสอนระดับ ปวช. ปวส. และปริญญาตรี ทั้งระบบปกติและระบบทวิภาคีร่วมกับสถานประกอบการ</p>
    </div>
    <div class="depts">
      <?php foreach ($groups as $key => $depts): $g = unit_group($key); ?>
        <div class="dept-g" id="dept-<?= e($key) ?>" style="border-top-color:<?= e($g['color']) ?>">
          <div class="hd gn" style="color:<?= e($g['color']) ?>"><?= e($g['label']) ?></div>
          <div style="margin-top:10px">
            <?php foreach ($depts as $d): ?><a class="ul" href="<?= e(unit_url($d)) ?>"><?= e($d['name']) ?><span aria-hidden="true">→</span></a><?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if ($showDirector): ?>
<section class="sec">
  <div class="wrap director">
    <figure>
      <div class="photo"<?= ($ph = Settings::get('director_photo')) ? ' data-sk' : '' ?> style="<?= $ph ? 'background-image:url(' . e(upload_url($ph)) . ')' : '' ?>" role="img" aria-label="ภาพผู้อำนวยการ"></div>
      <figcaption><?= e($director) ?><br>ผู้อำนวยการ<?= e(Settings::get('site_name')) ?></figcaption>
    </figure>
    <div class="txt">
      <h2 class="hd h2" style="margin-bottom:8px">สารจากผู้อำนวยการ</h2>
      <div class="hd quote-mark" aria-hidden="true">“</div>
      <p class="hd quote"><?= e(Settings::get('director_quote', '[ข้อความสารจากผู้อำนวยการ 2–3 บรรทัด แก้ไขได้จากระบบจัดการ]')) ?></p>
      <a class="morelink" href="<?= e(page_url('director-message')) ?>">อ่านสารฉบับเต็ม →</a>
      <div class="stats">
        <div><div class="hd v"><?= $deptCount ?></div><div class="l">แผนกวิชา</div></div>
        <div><div class="hd v"><?= e(Settings::get('stat_students', '—')) ?></div><div class="l">นักเรียน นักศึกษา</div></div>
        <div><div class="hd v"><?= e(Settings::get('stat_staff', '—')) ?></div><div class="l">ครูและบุคลากร</div></div>
        <div><div class="hd v"><?= e(Settings::get('stat_partners', '—')) ?></div><div class="l">สถานประกอบการคู่ความร่วมมือ</div></div>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($gallery): ?>
<section class="sec bt">
  <div class="wrap">
    <div class="sec-h"><h2 class="hd">ภาพกิจกรรม</h2><a class="more" href="<?= e(url('news.php', ['cat' => 'activity'])) ?>">กิจกรรมทั้งหมด →</a></div>
    <div class="gallery">
      <?php foreach ($gallery as $i => $n): ?>
        <a class="<?= $i === 0 ? 'big' : '' ?>" href="<?= e(news_url($n)) ?>" title="<?= e($n['title']) ?>"><span class="ph" data-sk style="background-image:url(<?= e(upload_url($n['cover'])) ?>)"></span><span class="cap"><?= e($n['title']) ?></span></a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>
<?php require BASE_PATH . '/app/views/footer.php';
