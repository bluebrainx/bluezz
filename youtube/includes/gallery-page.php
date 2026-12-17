<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$galleryDir = $galleryDir ?? __DIR__;
$rootDir = dirname($galleryDir);
$currentFolder = basename($galleryDir);

$configFile = $galleryDir . '/config.php';
$config = is_file($configFile) ? include $configFile : [];
if (!is_array($config)) $config = [];

[$groupKey, $section] = yt_gallery_group($currentFolder, $config);
$visibility = yt_effective_visibility($config, $groupKey);

$isAdminPreview = !empty($_SESSION['admin_logged_in']);
$isPrivateBlocked = $visibility === 'private' && !$isAdminPreview;

$groups = yt_load_groups($rootDir);
$groupCfg = $groups[$groupKey];
$isExhibit = $groupKey === 'exhibit';

$groupGalleries = yt_group_galleries(yt_ordered_galleries($rootDir), $groupKey, $isAdminPreview);
$tabRows = yt_tab_rows($groupKey, $groupGalleries);

$sourceType = yt_source_type($config);
$items = $isPrivateBlocked ? [] : yt_load_items($config);

$name = (string)($config['name'] ?? 'YouTube Gallery');
$description = yt_display_description($config);
$columns = max(1, min(8, (int)($config['columns'] ?? 4)));
$rows = max(1, min(20, (int)($config['rows'] ?? 3)));
$perPage = max(1, min(200, (int)($config['perPage'] ?? 10)));
$showTitle = (bool)($config['showTitle'] ?? true);
$showDescription = (bool)($config['showDescription'] ?? true);
$showPagination = (bool)($config['showPagination'] ?? true);
$legacyInfo = (bool)($config['showVideoInfo'] ?? true);
$showDuration = (bool)($config['showDuration'] ?? $legacyInfo);
$showUploaded = (bool)($config['showUploaded'] ?? $legacyInfo);
$itemsPerPage = $sourceType === 'site' ? $perPage : max(1, $columns * $rows);
$mobileCols = (int)$groupCfg['mobileCols'] === 1 ? 1 : 2;

/* exhibit 갤러리 : 상단 제목 / 부제 / 오른쪽 상자 / 모바일 배열을 갤러리별로 */
if ($isExhibit) {
    if (($config['headerMode'] ?? 'group') === 'custom') {
        $customTitle = trim((string)($config['headerTitle'] ?? ''));
        if ($customTitle !== '') $groupCfg['title'] = $customTitle;
        $groupCfg['subtitle'] = trim((string)($config['headerSubtitle'] ?? ''));
    }
    $customBadge = trim((string)($config['headerBadge'] ?? ''));
    if ($customBadge !== '') $groupCfg['badge'] = $customBadge;
    $galleryMobileCols = (int)($config['mobileCols'] ?? 0);
    if ($galleryMobileCols === 1 || $galleryMobileCols === 2) $mobileCols = $galleryMobileCols;
}

if ($isPrivateBlocked) {
    http_response_code(403);
} else {
    /* 조회수 : 같은 브라우저 하루 1회, 관리자 제외 */
    yt_count_view($galleryDir, $currentFolder, $isAdminPreview);
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light">
<?php if ($visibility === 'private'): ?><meta name="robots" content="noindex,nofollow"><?php endif; ?>
<title><?= yt_h($name) ?> · <?= yt_h($groupCfg['title']) ?></title>
<style>
<?= yt_layout_css() ?>
:root{--grid-cols:<?= $columns ?>}
.hero{margin-bottom:24px}
.hero h2{margin:0;font-size:clamp(24px,4vw,38px);letter-spacing:-.045em}
.hero p{margin:9px 0 0;color:var(--muted);line-height:1.55}
.private-chip{display:inline-block;margin-top:8px;padding:3px 8px;border-radius:999px;background:#f3f4f6;border:1px solid #d9dde4;color:#6b7280;font-size:10px;font-weight:900;letter-spacing:.03em}

/* ---------- 유튜브 링크 : 썸네일 그리드 ---------- */
.video-grid{display:grid;grid-template-columns:repeat(var(--grid-cols),minmax(0,1fr));gap:24px 18px}
.video-card{min-width:0}
.thumb-btn{position:relative;width:100%;aspect-ratio:16/9;padding:0;border:0;border-radius:14px;overflow:hidden;background:#0d0f12;box-shadow:0 8px 22px rgba(17,24,39,.08);display:block}
.thumb-btn img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .22s ease,opacity .22s ease}
.thumb-btn:hover img{transform:scale(1.025);opacity:.90}
.video-meta{padding:12px 2px 0;min-width:0}
.video-title{margin:0;font-size:15px;line-height:1.45;letter-spacing:-.02em;font-weight:800;word-break:keep-all}
.video-desc{margin:7px 0 0;font-size:13px;line-height:1.55;color:var(--muted);display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden}

/* ---------- 사이트 링크 : 박스 ---------- */
/* 가로 간격 = 유튜브 가로 간격(18px), 세로 간격 = 1.5배(27px) */
.link-grid{display:grid;grid-template-columns:repeat(var(--grid-cols),minmax(0,1fr));column-gap:18px;row-gap:27px}
/* 가로 = 유튜브 썸네일 폭, 세로 = 썸네일 높이의 1/2 (16:9 → 32:9) */
.link-box{display:flex;flex-direction:column;justify-content:center;gap:2px;width:100%;aspect-ratio:32/9;min-height:84px;padding:10px 16px;border:1px solid var(--line);border-radius:14px;background:var(--panel);box-shadow:0 8px 22px rgba(17,24,39,.06);text-decoration:none;color:var(--text);overflow:hidden;transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease}
.link-box:hover{transform:translateY(-2px);border-color:#c9ced6;box-shadow:0 12px 28px rgba(17,24,39,.10)}
.link-box:hover .link-title{color:#b00022}
.link-num,.link-title,.link-desc{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.link-num{font-size:11px;font-weight:900;color:#b00022;letter-spacing:.04em;line-height:1.4}
.link-title{font-size:15px;font-weight:800;letter-spacing:-.015em;line-height:1.45}
.link-desc{font-size:13px;color:var(--muted);line-height:1.45}

.pagination{display:flex;justify-content:center;align-items:center;flex-wrap:wrap;gap:8px;margin-top:36px}
.page-btn{min-width:38px;height:38px;padding:0 10px;border:1px solid var(--line);background:#fff;border-radius:10px;font-weight:700}
.page-btn.active{background:var(--text);color:#fff;border-color:var(--text)}
.page-btn:disabled{opacity:.4;cursor:not-allowed}
.overlay{position:fixed;inset:0;z-index:100;background:rgba(6,8,12,.80);display:none;align-items:center;justify-content:center;padding:24px}
.overlay.open{display:flex}
.player-wrap{width:min(1100px,96vw)}
.player-head{display:flex;justify-content:space-between;align-items:center;color:#fff;margin-bottom:10px;gap:20px}
.player-head strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.player-actions{display:flex;gap:8px}
.player-link,.close-player{border:0;background:rgba(255,255,255,.12);color:#fff;border-radius:10px;padding:8px 12px;text-decoration:none;font-size:13px}
.iframe-box{width:100%;aspect-ratio:16/9;background:#000;border-radius:16px;overflow:hidden;box-shadow:var(--shadow)}
.iframe-box iframe{width:100%;height:100%;border:0;display:block}

@media(max-width:960px){.video-grid,.link-grid{grid-template-columns:repeat(min(var(--grid-cols),3),minmax(0,1fr))}}

/* ---------- 모바일 (그룹 설정 : 1열 / 2열) ---------- */
@media(max-width:760px){
  /* 사이트 링크는 항상 1열 */
  .link-grid{grid-template-columns:1fr;row-gap:14px}

  /* 2열 : 썸네일 그리드, 제목 1줄 + 정보 1줄 */
  .mcol-2 .video-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:18px 10px}
  .mcol-2 .video-meta{padding-top:8px}
  .mcol-2 .video-title{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .mcol-2 .video-desc{margin-top:3px;-webkit-line-clamp:1}

  /* 1열 : 왼쪽 썸네일 + 오른쪽 제목(최대 2줄) / 정보 1줄 */
  .mcol-1 .video-grid{grid-template-columns:1fr;gap:14px}
  .mcol-1 .video-card{display:grid;grid-template-columns:45% minmax(0,1fr);gap:12px;align-items:start}
  .mcol-1 .video-meta{padding:2px 0 0}
  .mcol-1 .video-title{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden}
  .mcol-1 .video-desc{margin-top:4px;-webkit-line-clamp:1}

  .thumb-btn{border-radius:10px}
}
</style>
</head>
<body class="mcol-<?= $mobileCols ?>">
<?php yt_render_topbar($groupKey, $groupCfg, $tabRows, $currentFolder); ?>

<main class="content">
  <?php if (!$isExhibit): ?>
  <section class="hero">
    <h2><?= yt_h($name) ?></h2>
    <?php if ($visibility === 'private' && $isAdminPreview): ?>
      <span class="private-chip">PRIVATE</span>
    <?php endif; ?>
    <p><?= yt_h($description) ?></p>
  </section>
  <?php endif; ?>

  <?php if ($isPrivateBlocked): ?>
    <?php yt_render_private_card('이 갤러리는 관리자만 확인할 수 있습니다.'); ?>
  <?php elseif (!$items): ?>
    <section class="status-card">등록된 링크가 없습니다. 관리자 설정을 확인해 주세요.</section>
  <?php else: ?>
    <?php if ($sourceType === 'site'): ?>
      <section id="itemList" class="link-grid"></section>
    <?php else: ?>
      <section id="itemList" class="video-grid"></section>
    <?php endif; ?>
    <nav id="pagination" class="pagination" aria-label="페이지 이동"></nav>
  <?php endif; ?>

  <div class="footer-line"></div>
</main>

<?php if ($sourceType === 'youtube'): ?>
<div class="overlay" id="playerOverlay" role="dialog" aria-modal="true">
  <div class="player-wrap">
    <div class="player-head">
      <strong id="playerTitle">YouTube Video</strong>
      <div class="player-actions">
        <a id="youtubeLink" class="player-link" target="_blank" rel="noopener noreferrer">YouTube에서 보기 ↗</a>
        <button class="close-player" id="closePlayerBtn" type="button">닫기 ✕</button>
      </div>
    </div>
    <div class="iframe-box" id="iframeBox"></div>
  </div>
</div>
<?php endif; ?>

<script>
const ITEMS = <?= json_encode($items, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
const SOURCE_TYPE = <?= json_encode($sourceType) ?>;
const ITEMS_PER_PAGE = <?= (int)$itemsPerPage ?>;
const SHOW_TITLE = <?= $showTitle ? 'true' : 'false' ?>;
const SHOW_DESC = <?= $showDescription ? 'true' : 'false' ?>;
const SHOW_PAGINATION = <?= $showPagination ? 'true' : 'false' ?>;
const SHOW_DURATION = <?= $showDuration ? 'true' : 'false' ?>;
const SHOW_UPLOADED = <?= $showUploaded ? 'true' : 'false' ?>;

/* 사이트 링크는 게시판처럼 최신 글(목록 맨 위 줄)이 맨 앞, 가장 큰 번호 */
const LIST = ITEMS;

let currentPage = 1;

const list = document.getElementById('itemList');
const pagination = document.getElementById('pagination');
const overlay = document.getElementById('playerOverlay');
const iframeBox = document.getElementById('iframeBox');
const playerTitle = document.getElementById('playerTitle');
const youtubeLink = document.getElementById('youtubeLink');

function esc(v=''){
  return String(v).replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
}

/* 러닝타임 : 30:31 / 1:02:03 */
function fmtDuration(sec){
  sec = Number(sec) || 0;
  if(sec <= 0) return '';
  const h = Math.floor(sec / 3600), m = Math.floor(sec % 3600 / 60), s = sec % 60;
  const pad = n => String(n).padStart(2, '0');
  return h > 0 ? `${h}:${pad(m)}:${pad(s)}` : `${m}:${pad(s)}`;
}

/* 업로드 시기 : 오늘 / 3일 전 / 2주 전 / 11개월 전 / 2년 전 */
function fmtAgo(dateStr){
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(dateStr || '');
  if(!m) return '';
  const then = new Date(+m[1], +m[2] - 1, +m[3]);
  const now = new Date();
  const days = Math.floor((new Date(now.getFullYear(), now.getMonth(), now.getDate()) - then) / 86400000);
  if(days < 1) return '오늘';
  if(days < 7) return `${days}일 전`;
  if(days < 30) return `${Math.floor(days / 7)}주 전`;
  let months = (now.getFullYear() - then.getFullYear()) * 12 + (now.getMonth() - then.getMonth());
  if(now.getDate() < then.getDate()) months--;
  months = Math.max(1, months);
  if(months < 12) return `${months}개월 전`;
  return `${Math.floor(months / 12)}년 전`;
}

/* 2행 : 러닝타임 / 업로드 / 설명 */
function videoInfo(v){
  const parts = [];
  if(SHOW_DURATION){ const d = fmtDuration(v.duration); if(d) parts.push(d); }
  if(SHOW_UPLOADED){ const a = fmtAgo(v.published);   if(a) parts.push(a); }
  if(SHOW_DESC && v.description) parts.push(v.description);
  return parts.length ? `<p class="video-desc">${parts.map(esc).join(' / ')}</p>` : '';
}

function youtubeCard(v){
  return `
    <article class="video-card">
      <button class="thumb-btn" type="button" data-video-id="${esc(v.id)}" data-title="${esc(v.title)}" aria-label="${esc(v.title)} 재생">
        <img src="${esc(v.thumbnail)}" alt="${esc(v.title)}" loading="lazy"
             onerror="this.onerror=null;this.src='https://i.ytimg.com/vi/${esc(v.id)}/mqdefault.jpg'">
      </button>
      <div class="video-meta">
        ${SHOW_TITLE ? `<h3 class="video-title">${esc(v.title)}</h3>` : ''}
        ${videoInfo(v)}
      </div>
    </article>`;
}

function siteRow(v, index){
  /* 박스 전체가 링크 · 1행 번호 / 2행 제목 / 3행 설명 */
  const no = String(LIST.length - index).padStart(2, '0');
  return `
    <a class="link-box" href="${esc(v.url)}" target="_blank" rel="noopener noreferrer" title="${esc(v.url)}">
      <span class="link-num">${no}</span>
      ${SHOW_TITLE ? `<span class="link-title">${esc(v.title)}</span>` : ''}
      ${SHOW_DESC && v.description ? `<span class="link-desc">${esc(v.description)}</span>` : ''}
    </a>`;
}

function render(){
  if(!list) return;

  const pages = Math.max(1, Math.ceil(LIST.length / ITEMS_PER_PAGE));
  currentPage = Math.min(Math.max(1, currentPage), pages);
  const start = (currentPage - 1) * ITEMS_PER_PAGE;
  const pageItems = LIST.slice(start, start + ITEMS_PER_PAGE);

  list.innerHTML = pageItems.map((v, i) => SOURCE_TYPE === 'site' ? siteRow(v, start + i) : youtubeCard(v)).join('');

  list.querySelectorAll('[data-video-id]').forEach(btn => {
    btn.addEventListener('click', () => openPlayer(btn.dataset.videoId, btn.dataset.title));
  });

  renderPages(pages);
}

function renderPages(pages){
  if(!pagination) return;
  if(!SHOW_PAGINATION || pages <= 1){ pagination.innerHTML = ''; return; }

  let out = `<button class="page-btn" data-page="${currentPage - 1}" ${currentPage === 1 ? 'disabled' : ''}>‹</button>`;
  for(let i = 1; i <= pages; i++){
    out += `<button class="page-btn ${i === currentPage ? 'active' : ''}" data-page="${i}">${i}</button>`;
  }
  out += `<button class="page-btn" data-page="${currentPage + 1}" ${currentPage === pages ? 'disabled' : ''}>›</button>`;

  pagination.innerHTML = out;
  pagination.querySelectorAll('[data-page]').forEach(btn => {
    btn.onclick = () => {
      currentPage = Number(btn.dataset.page);
      render();
      window.scrollTo({top:0, behavior:'smooth'});
    };
  });
}

function openPlayer(id,title){
  if(!id || !overlay) return;
  playerTitle.textContent = title || 'YouTube Video';
  youtubeLink.href = `https://www.youtube.com/watch?v=${encodeURIComponent(id)}`;
  iframeBox.innerHTML = `<iframe src="https://www.youtube-nocookie.com/embed/${encodeURIComponent(id)}?autoplay=1&rel=0"
      allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>`;
  overlay.classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closePlayer(){
  if(!overlay) return;
  overlay.classList.remove('open');
  iframeBox.innerHTML = '';
  document.body.style.overflow = '';
}

document.getElementById('closePlayerBtn')?.addEventListener('click', closePlayer);
overlay?.addEventListener('click', e => { if(e.target === overlay) closePlayer(); });
document.addEventListener('keydown', e => { if(e.key === 'Escape') closePlayer(); });

render();
</script>
</body>
</html>
