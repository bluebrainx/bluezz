<?php
declare(strict_types=1);

/* ==========================================================
   그룹 공통 상단 (인트로 / 갤러리 페이지)
========================================================== */

function yt_layout_css(): string {
    return <<<'CSS'
:root{
  --bg:#f6f7f9;--panel:#fff;--text:#16181d;--muted:#6c727f;--line:#e5e7eb;
  --accent:#ff0033;--soft:#fff0f3;--shadow:0 14px 40px rgba(17,24,39,.10);
  --radius:18px;--content-width:1280px;
}
*{box-sizing:border-box}
html,body{margin:0;min-height:100%;font-family:Pretendard,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Noto Sans KR",Arial,sans-serif;color:var(--text);background:var(--bg)}
button{font:inherit;cursor:pointer}a{color:inherit}
.topbar{position:sticky;top:0;z-index:30;background:rgba(255,255,255,.94);backdrop-filter:blur(12px);border-bottom:1px solid var(--line)}
.topbar-inner{max-width:var(--content-width);margin:0 auto;padding:14px 20px;display:flex;align-items:center;justify-content:space-between;gap:18px}
.brand-wrap{display:flex;align-items:center;gap:12px;min-width:0;text-decoration:none;color:var(--text)}
.brand-icon{flex:0 0 auto;width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:var(--accent);color:#fff;font-weight:900;box-shadow:0 8px 18px rgba(255,0,51,.25)}
.brand-text{min-width:0}
.brand-text h1{margin:0;font-size:18px;letter-spacing:-.02em;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.brand-text p{margin:2px 0 0;font-size:13px;font-weight:700;color:#3a3f47;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.top-actions{display:flex;gap:8px;flex:0 0 auto}
.admin-link{border:1px solid var(--line);background:#fff;border-radius:10px;padding:9px 12px;text-decoration:none;font-size:12px;font-weight:800;color:var(--text)}
.admin-link:hover{background:#f3f4f6}
.badge-box{flex:0 0 auto;white-space:nowrap;border:1px solid var(--line);background:#fff;border-radius:10px;padding:7px 12px;font-size:12px;font-weight:800;line-height:1.35;text-align:center;color:#555c66}
.gallery-tabs-wrap{border-top:1px solid #f0f1f3;overflow-x:auto;scrollbar-width:none}
.gallery-tabs-wrap + .gallery-tabs-wrap{border-top:1px dashed #eceef1}
.gallery-tabs-wrap::-webkit-scrollbar{display:none}
.gallery-tabs{max-width:var(--content-width);margin:0 auto;padding:9px 20px;display:flex;gap:8px;min-width:max-content}
.gallery-tab{display:inline-flex;text-decoration:none;border:1px solid var(--line);background:#fff;color:#777f8b;border-radius:999px;padding:8px 13px;font-size:12px;font-weight:800;white-space:nowrap}
.gallery-tab:hover{border-color:#b8bec7;color:#16181d}
.gallery-tab.active{background:var(--soft);border-color:#ff9bac;color:#b00022}
.gallery-tab .lock{margin-left:4px;font-size:10px;opacity:.7}
.content{max-width:var(--content-width);margin:0 auto;padding:30px 20px 60px}
.status-card{border:1px solid var(--line);background:var(--panel);border-radius:var(--radius);padding:22px;box-shadow:0 8px 24px rgba(17,24,39,.04);color:var(--muted);text-align:center}
.status-card.private{color:#4b5563;border-color:#d1d5db;background:#fff}
.private-lock{width:46px;height:46px;margin:0 auto 10px;border-radius:14px;background:#f3f4f6;display:grid;place-items:center;font-size:20px}
.private-title{font-weight:900;color:#252a31;margin-bottom:5px}
.footer-line{height:1px;background:var(--line);margin-top:40px}
@media(max-width:520px){
  .content,.topbar-inner,.gallery-tabs{padding-left:14px;padding-right:14px}
  .topbar-inner{gap:10px}
  .top-actions{gap:6px}
  .admin-link{padding:8px 10px}
  .badge-box{padding:6px 10px;font-size:11px}
}
CSS;
}

/*
 * $tabRows : [ [갤러리, ...], [갤러리, ...] ]  (now 그룹은 2줄)
 */
function yt_render_topbar(string $groupKey, array $groupCfg, array $tabRows, string $currentFolder = ''): void {
    $title = (string)($groupCfg['title'] ?? $groupKey);
    $subtitle = (string)($groupCfg['subtitle'] ?? '');
    $badge = (string)($groupCfg['badge'] ?? '');
    ?>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand-wrap" href="../<?= yt_h($groupKey) ?>/" aria-label="<?= yt_h($title) ?> 처음으로">
      <div class="brand-icon">▶</div>
      <div class="brand-text">
        <h1><?= yt_h($title) ?></h1>
        <?php if ($subtitle !== ''): ?><p><?= yt_h($subtitle) ?></p><?php endif; ?>
      </div>
    </a>
    <?php if ($groupKey === 'exhibit'): ?>
      <?php if ($badge !== ''): ?><div class="badge-box"><?= nl2br(yt_h($badge)) ?></div><?php endif; ?>
    <?php else: ?>
      <div class="top-actions">
        <a class="admin-link" href="/">BLUEzz</a>
        <a class="admin-link" href="../admin/">Admin</a>
      </div>
    <?php endif; ?>
  </div>

  <?php foreach ($tabRows as $row): if (!$row) continue; ?>
  <div class="gallery-tabs-wrap">
    <nav class="gallery-tabs" aria-label="갤러리 선택">
      <?php foreach ($row as $g): ?>
        <a class="gallery-tab <?= $g['folder'] === $currentFolder ? 'active' : '' ?>" href="../<?= yt_h($g['folder']) ?>/"><?= yt_h($g['name']) ?><?php if ($g['visibility'] === 'private'): ?><span class="lock">🔒</span><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
  <?php endforeach; ?>
</header>
    <?php
}

/* now 그룹은 수업용 / 수업 공용 2줄, 나머지는 1줄 */
function yt_tab_rows(string $groupKey, array $groupGalleries): array {
    if ($groupKey !== 'now') return [$groupGalleries];
    return [
        array_values(array_filter($groupGalleries, fn($g) => $g['section'] !== 'common')),
        array_values(array_filter($groupGalleries, fn($g) => $g['section'] === 'common')),
    ];
}

/* 비공개 / 접근 불가 안내 */
function yt_render_private_card(string $text = '이 페이지는 관리자만 확인할 수 있습니다.'): void {
    ?>
    <section class="status-card private">
      <div class="private-lock">🔒</div>
      <div class="private-title">비공개 페이지입니다.</div>
      <div><?= yt_h($text) ?></div>
    </section>
    <?php
}
