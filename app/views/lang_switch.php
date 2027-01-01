<?php
/** ปุ่มเลือกภาษา — แปลทั้งหน้าด้วย Google Translate (site.js) · ภาษาที่เลือกจำไว้ในคุกกี้ googtrans ของ Google */
$langNow = preg_match('~^/[\w-]+/([\w-]+)$~', (string) ($_COOKIE['googtrans'] ?? ''), $lm) ? $lm[1] : 'th';
$langs = [
    'th' => ['ภาษาไทย', '<path fill="#a51931" d="M0 0h30v20H0z"/><path fill="#f4f5f8" d="M0 3.33h30v13.34H0z"/><path fill="#2d2a4a" d="M0 6.67h30v6.66H0z"/>'],
    'en' => ['English', '<path fill="#012169" d="M0 0h30v20H0z"/><path stroke="#fff" stroke-width="4" d="m0 0 30 20M30 0 0 20"/><path stroke="#c8102e" stroke-width="1.6" d="m0 0 30 20M30 0 0 20"/><path stroke="#fff" stroke-width="6.6" d="M15 0v20M0 10h30"/><path stroke="#c8102e" stroke-width="4" d="M15 0v20M0 10h30"/>'],
    'zh-CN' => ['中文', '<path fill="#de2910" d="M0 0h30v20H0z"/><g fill="#ffde00"><polygon points="5.00,2.00 5.67,4.07 7.85,4.07 6.09,5.35 6.76,7.43 5.00,6.15 3.24,7.43 3.91,5.35 2.15,4.07 4.33,4.07"/><polygon points="9.14,2.51 9.62,1.97 9.25,1.34 9.91,1.63 10.39,1.08 10.33,1.80 11.00,2.09 10.29,2.25 10.22,2.97 9.85,2.35"/><polygon points="11.01,4.14 11.66,3.82 11.56,3.10 12.07,3.62 12.72,3.30 12.38,3.95 12.88,4.47 12.17,4.34 11.83,4.99 11.73,4.27"/><polygon points="11.04,6.73 11.76,6.70 11.96,6.00 12.21,6.68 12.94,6.66 12.37,7.10 12.62,7.79 12.01,7.38 11.44,7.83 11.64,7.13"/><polygon points="9.22,8.38 9.90,8.63 10.35,8.06 10.32,8.79 11.00,9.05 10.30,9.24 10.26,9.96 9.87,9.36 9.16,9.55 9.62,8.98"/></g>'],
    'ja' => ['日本語', '<path fill="#fff" d="M0 0h30v20H0z"/><circle cx="15" cy="10" r="6" fill="#bc002d"/>'],
    'ko' => ['한국어', '<path fill="#fff" d="M0 0h30v20H0z"/><g transform="rotate(33.7 15 10)"><circle cx="15" cy="10" r="5" fill="#0047a0"/><path fill="#cd2e3a" d="M10 10a5 5 0 0 1 10 0 2.5 2.5 0 0 1-5 0 2.5 2.5 0 0 0-5 0z"/></g><g stroke="#111" stroke-width=".7"><g transform="translate(6.7 4.5) rotate(-56.3)"><path d="M-2 -1.25h4"/><path d="M-2 -0.25h4"/><path d="M-2 0.75h4"/></g><g transform="translate(23.3 4.5) rotate(56.3)"><path d="M-2 -1.25h1.8M.2 -1.25h1.8"/><path d="M-2 -0.25h4"/><path d="M-2 0.75h1.8M.2 0.75h1.8"/></g><g transform="translate(6.7 15.5) rotate(56.3)"><path d="M-2 -1.25h4"/><path d="M-2 -0.25h1.8M.2 -0.25h1.8"/><path d="M-2 0.75h4"/></g><g transform="translate(23.3 15.5) rotate(-56.3)"><path d="M-2 -1.25h1.8M.2 -1.25h1.8"/><path d="M-2 -0.25h1.8M.2 -0.25h1.8"/><path d="M-2 0.75h1.8M.2 0.75h1.8"/></g></g>'],
];
$langNow = isset($langs[$langNow]) ? $langNow : 'th';
?>
<span class="langs notranslate" translate="no" role="group" aria-label="ภาษา / Language" data-lang-now="<?= e($langNow) ?>">
  <?php foreach ($langs as $code => [$name, $flag]): ?><button type="button" data-lang="<?= e($code) ?>" lang="<?= e($code) ?>" title="<?= e($name) ?>" aria-label="<?= e($name) ?>" aria-pressed="<?= $code === $langNow ? 'true' : 'false' ?>"><svg viewBox="0 0 30 20" aria-hidden="true"><?= $flag ?></svg></button><?php endforeach; ?>
</span>
