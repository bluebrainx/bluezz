<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once dirname(__DIR__) . '/includes/functions.php';

$galleryDir = $galleryDir ?? __DIR__;
$configFile = $galleryDir . '/config.php';
$config = is_file($configFile) ? include $configFile : [];
if (!is_array($config)) $config = [];

$visibility = (string)($config['visibility'] ?? 'public');
if (!in_array($visibility, ['public','private'], true)) $visibility = 'public';

$isAdminPreview = !empty($_SESSION['admin_logged_in']);
$isPrivateBlocked = $visibility === 'private' && !$isAdminPreview;

$rootDir = dirname($galleryDir);

$siteSettingsFile = $rootDir . '/admin/site-settings.php';
$siteSettings = is_file($siteSettingsFile) ? include $siteSettingsFile : [];
if (!is_array($siteSettings)) $siteSettings = [];
$siteSettings = array_merge(['apiKey' => '', 'galleryOrder' => []], $siteSettings);

$galleries = yt_apply_gallery_order(
    yt_list_galleries($rootDir),
    is_array($siteSettings['galleryOrder'] ?? null) ? $siteSettings['galleryOrder'] : []
);

if (!$isAdminPreview) {
    $galleries = array_values(array_filter(
        $galleries,
        fn(array $gallery): bool => ($gallery['visibility'] ?? 'public') === 'public'
    ));
}

$sourceDefaultDescriptions = [
    'manual' => '지정 YouTube 및 일반 URL 링크를 보여주는 갤러리',
    'channel' => '지정 Channel의 영상을 자동으로 불러오는 갤러리',
    'playlist' => '지정 Playlist의 영상을 자동으로 불러오는 갤러리',
];
$legacyDescriptions = [
    '직접 추가한 즐겨찾기 영상 모음',
    '지정 YouTube 개별 링크를 보여주는 갤러리',
    'YouTube Channel의 업로드 영상을 자동으로 불러오는 갤러리',
    'YouTube Playlist의 영상을 자동으로 불러오는 갤러리',
    '3분 이하 영상을 Shorts 후보로 분류하여 표시하는 갤러리',
];

$sourceType = (string)($config['sourceType'] ?? 'manual');
$currentDescription = trim((string)($config['description'] ?? ''));
if ($currentDescription === '' || in_array($currentDescription, $legacyDescriptions, true)) {
    $config['description'] = $sourceDefaultDescriptions[$sourceType] ?? $currentDescription;
}

$globalApiKey = trim((string)($siteSettings['apiKey'] ?? ''));
if ($globalApiKey !== '') {
    $config['apiKey'] = $globalApiKey;
}

$videoForm = in_array(($config['videoForm'] ?? 'all'), ['all','long','shorts'], true)
    ? (string)$config['videoForm']
    : 'all';

$videos = [];
$error = '';

if (!$isPrivateBlocked) {
    try {
        $videos = yt_load_videos(array_merge($config, ['videoForm' => 'all']));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$name = (string)($config['name'] ?? 'YouTube Gallery');
$description = (string)($config['description'] ?? '썸네일을 클릭하면 레이어에서 영상을 재생합니다.');
$columns = max(1, min(8, (int)($config['columns'] ?? 4)));
$rows = max(1, min(20, (int)($config['rows'] ?? 3)));
$showTitle = (bool)($config['showTitle'] ?? true);
$showDescription = (bool)($config['showDescription'] ?? true);
$showPagination = (bool)($config['showPagination'] ?? true);
$itemsPerPage = max(1, $columns * $rows);
$currentFolder = basename($galleryDir);

if ($isPrivateBlocked) {
    http_response_code(403);
}

?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light">
<title><?= yt_h($name) ?></title>
<style>
:root{
  --bg:#f6f7f9;--panel:#fff;--text:#16181d;--muted:#6c727f;--line:#e5e7eb;
  --accent:#ff0033;--accent-dark:#d9002b;--soft:#fff0f3;--shadow:0 14px 40px rgba(17,24,39,.10);
  --radius:18px;--content-width:1280px;--grid-cols:<?= $columns ?>;
}
*{box-sizing:border-box}
html,body{margin:0;min-height:100%;font-family:Pretendard,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Noto Sans KR",Arial,sans-serif;color:var(--text);background:var(--bg)}
button{font:inherit;cursor:pointer}a{color:inherit}
.topbar{position:sticky;top:0;z-index:30;background:rgba(255,255,255,.94);backdrop-filter:blur(12px);border-bottom:1px solid var(--line)}
.topbar-inner{max-width:var(--content-width);margin:0 auto;padding:14px 20px;display:flex;align-items:center;justify-content:space-between;gap:18px}
.brand-wrap{display:flex;align-items:center;gap:12px;min-width:0;text-decoration:none;color:var(--text)}
.brand-icon{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:var(--accent);color:#fff;font-weight:900;box-shadow:0 8px 18px rgba(255,0,51,.25)}
.brand-text h1{margin:0;font-size:18px;letter-spacing:-.02em}
.brand-text p{margin:3px 0 0;font-size:12px;color:var(--muted)}
.admin-link{border:1px solid var(--line);background:#fff;border-radius:10px;padding:9px 12px;text-decoration:none;font-size:12px;font-weight:800;color:var(--text)}
.admin-link:hover{background:#f3f4f6}
.gallery-tabs-wrap{border-top:1px solid #f0f1f3;overflow-x:auto;scrollbar-width:none}
.gallery-tabs-wrap::-webkit-scrollbar{display:none}
.gallery-tabs{max-width:var(--content-width);margin:0 auto;padding:9px 20px;display:flex;gap:8px;min-width:max-content}
.gallery-tab{display:inline-flex;text-decoration:none;border:1px solid var(--line);background:#fff;color:#777f8b;border-radius:999px;padding:8px 13px;font-size:12px;font-weight:800}
.gallery-tab:hover{border-color:#b8bec7;color:#16181d}
.gallery-tab.active{background:var(--soft);border-color:#ff9bac;color:#b00022}
.content{max-width:var(--content-width);margin:0 auto;padding:30px 20px 60px}
.hero{display:flex;align-items:end;justify-content:space-between;gap:20px;margin-bottom:24px}
.hero h2{margin:0;font-size:clamp(24px,4vw,38px);letter-spacing:-.045em}
.hero p{margin:9px 0 0;color:var(--muted);line-height:1.55}
.source-type{margin-top:7px;font-size:11px;font-weight:900;letter-spacing:.04em;color:#b00022;text-transform:uppercase}
.filterbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:-2px 0 21px}
.filter-btn{border:1px solid var(--line);background:#fff;border-radius:999px;padding:8px 13px;font-size:12px;font-weight:800;color:#707783}
.filter-btn.active{border-color:var(--accent);color:#a90021;background:var(--soft)}
.status-card{border:1px solid var(--line);background:var(--panel);border-radius:var(--radius);padding:22px;box-shadow:0 8px 24px rgba(17,24,39,.04);color:var(--muted);text-align:center}
.status-card.error{color:#b91c1c;border-color:#fecaca;background:#fffafa}
.status-card.private{color:#4b5563;border-color:#d1d5db;background:#fff}
.private-lock{width:46px;height:46px;margin:0 auto 10px;border-radius:14px;background:#f3f4f6;display:grid;place-items:center;font-size:20px}
.private-title{font-weight:900;color:#252a31;margin-bottom:5px}

.video-grid{display:grid;grid-template-columns:repeat(var(--grid-cols),minmax(0,1fr));gap:24px 18px}
.video-card{min-width:0}
.thumb-btn{position:relative;width:100%;aspect-ratio:16/9;padding:0;border:0;border-radius:14px;overflow:hidden;background:#0d0f12;box-shadow:0 8px 22px rgba(17,24,39,.08);display:block}
.url-thumb{position:relative;width:100%;aspect-ratio:16/9;border:1px solid var(--line);border-radius:14px;overflow:hidden;background:linear-gradient(145deg,#fff,#f1f3f6);box-shadow:0 8px 22px rgba(17,24,39,.06);display:flex;flex-direction:column;justify-content:space-between;padding:17px;text-decoration:none;transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease}
.url-thumb:hover{transform:translateY(-2px);border-color:#c9ced6;box-shadow:0 12px 28px rgba(17,24,39,.10)}
.url-topline{display:flex;align-items:center;justify-content:space-between;gap:10px}
.url-label{display:inline-flex;align-items:center;padding:5px 8px;border-radius:999px;background:#fff;border:1px solid var(--line);font-size:9px;font-weight:900;color:#737b86;letter-spacing:.04em}
.url-open{width:34px;height:34px;border-radius:10px;background:var(--text);color:#fff;display:grid;place-items:center;font-size:17px;font-weight:900}
.url-domain{font-size:18px;font-weight:900;letter-spacing:-.025em;word-break:break-all;color:#252a31}
.url-address{font-size:10px;color:#8a929d;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:6px}
.thumb-btn.short{aspect-ratio:9/16}
.thumb-btn img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .22s ease,opacity .22s ease}
.thumb-btn:hover img{transform:scale(1.025);opacity:.90}
.play-mark{position:absolute;inset:0;display:grid;place-items:center;pointer-events:none}
.play-mark span{width:54px;height:38px;border-radius:11px;background:rgba(255,0,51,.95);color:#fff;display:grid;place-items:center;font-size:17px;padding-left:3px;box-shadow:0 6px 18px rgba(0,0,0,.22)}
.duration{position:absolute;right:7px;bottom:7px;background:rgba(0,0,0,.78);color:#fff;padding:3px 6px;border-radius:5px;font-size:10px}
.shorts-badge{position:absolute;left:7px;top:7px;background:var(--accent);color:#fff;border-radius:5px;padding:3px 6px;font-size:9px;font-weight:900}
.video-meta{padding:12px 2px 0}
.video-title{margin:0;font-size:15px;line-height:1.45;letter-spacing:-.02em;font-weight:800;word-break:keep-all}
.video-desc{margin:7px 0 0;font-size:13px;line-height:1.55;color:var(--muted);display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden}
.video-extra{margin:8px 0 0;font-size:12px;color:#9f1730}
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
.footer-line{height:1px;background:var(--line);margin-top:40px}
@media(max-width:960px){.video-grid{grid-template-columns:repeat(min(var(--grid-cols),3),minmax(0,1fr))}}
@media(max-width:760px){
  .hero{align-items:flex-start;flex-direction:column}
  .video-grid{grid-template-columns:repeat(min(var(--grid-cols),2),minmax(0,1fr));gap:20px 12px}
  .brand-text p{display:none}
}
@media(max-width:520px){.content,.topbar-inner,.gallery-tabs{padding-left:14px;padding-right:14px}.video-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand-wrap" href="../" aria-label="전체 갤러리로 이동">
      <div class="brand-icon">▶</div>
      <div class="brand-text">
        <h1>YouTube Gallery</h1>
        <p>즐겨찾는 영상을 갤러리별로 모아보세요.</p>
      </div>
    </a>
    <span><a class="admin-link" href="/">BLUEzz</a></span>
    <a class="admin-link" href="../admin/">Admin</a>
  </div>

  <div class="gallery-tabs-wrap">
    <nav class="gallery-tabs" aria-label="갤러리 선택">
      <?php foreach ($galleries as $g): ?>
        <a class="gallery-tab <?= $g['folder'] === $currentFolder ? 'active' : '' ?>" href="../<?= yt_h($g['folder']) ?>/"><?= yt_h($g['name']) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
</header>

<main class="content">
  <section class="hero">
    <div>
      <h2><?= yt_h($name) ?></h2>
      <div class="source-type">
        <?= yt_h(strtoupper($sourceType)) ?>
        <?php if($visibility === 'private' && $isAdminPreview): ?>
          · PRIVATE
        <?php endif; ?>
      </div>
      <p><?= yt_h($description) ?></p>
    </div>
  </section>

  <?php if ($isPrivateBlocked): ?>
    <section class="status-card private">
      <div class="private-lock">🔒</div>
      <div class="private-title">비공개 갤러리입니다.</div>
      <div>이 갤러리는 관리자만 확인할 수 있습니다.</div>
    </section>
  <?php elseif ($error !== ''): ?>
    <section class="status-card error">불러오기 실패: <?= yt_h($error) ?></section>
  <?php elseif (!$videos): ?>
    <section class="status-card">등록되거나 불러온 영상이 없습니다. 관리자 설정을 확인해 주세요.</section>
  <?php else: ?>
    <div class="filterbar">
      <button class="filter-btn <?= $videoForm === 'all' ? 'active' : '' ?>" type="button" data-filter="all">All</button>
      <button class="filter-btn <?= $videoForm === 'long' ? 'active' : '' ?>" type="button" data-filter="long">Longform</button>
      <button class="filter-btn <?= $videoForm === 'shorts' ? 'active' : '' ?>" type="button" data-filter="shorts">Shorts</button>
    </div>

    <section id="videoGrid" class="video-grid"></section>
    <nav id="pagination" class="pagination" aria-label="페이지 이동"></nav>
  <?php endif; ?>

  <div class="footer-line"></div>
</main>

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

<script>
const VIDEOS = <?= json_encode($videos, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
const ITEMS_PER_PAGE = <?= (int)$itemsPerPage ?>;
const SHOW_TITLE = <?= $showTitle ? 'true' : 'false' ?>;
const SHOW_DESC = <?= $showDescription ? 'true' : 'false' ?>;
const SHOW_PAGINATION = <?= $showPagination ? 'true' : 'false' ?>;
const INITIAL_FILTER = <?= json_encode($videoForm, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;

let filter = INITIAL_FILTER;
let currentPage = 1;

const grid = document.getElementById('videoGrid');
const pagination = document.getElementById('pagination');
const overlay = document.getElementById('playerOverlay');
const iframeBox = document.getElementById('iframeBox');
const playerTitle = document.getElementById('playerTitle');
const youtubeLink = document.getElementById('youtubeLink');

function esc(v=''){
  return String(v).replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
}

function filtered(){
  return VIDEOS.filter(v => filter === 'all' || v.form === filter);
}

function render(){
  if(!grid) return;

  const list = filtered();
  const pages = Math.max(1, Math.ceil(list.length / ITEMS_PER_PAGE));
  currentPage = Math.min(Math.max(1, currentPage), pages);

  const start = (currentPage - 1) * ITEMS_PER_PAGE;
  const items = list.slice(start, start + ITEMS_PER_PAGE);

  grid.innerHTML = items.map(v => {
    const isUrl = v.type === 'url';

    if(isUrl){
      return `
        <article class="video-card">
          <a class="url-thumb" href="${esc(v.url)}" target="_blank" rel="noopener noreferrer" aria-label="${esc(v.title)} 새 탭에서 열기">
            <div class="url-topline">
              <span class="url-label">WEB LINK</span>
              <span class="url-open">↗</span>
            </div>
            <div>
              <div class="url-domain">${esc(v.host || v.title || 'Web Link')}</div>
              <div class="url-address">${esc(v.url)}</div>
            </div>
          </a>
          <div class="video-meta">
            ${SHOW_TITLE ? `<h3 class="video-title">${esc(v.title)}</h3>` : ''}
            ${SHOW_DESC && v.description ? `<p class="video-desc">${esc(v.description)}</p>` : ''}
            ${v.text ? `<p class="video-extra">${esc(v.text)}</p>` : ''}
          </div>
        </article>
      `;
    }

    return `
      <article class="video-card">
        <button class="thumb-btn ${v.form === 'shorts' ? 'short' : ''}" type="button" data-video-id="${esc(v.id)}" data-title="${esc(v.title)}">
          <img src="${esc(v.thumbnail)}" alt="${esc(v.title)}" loading="lazy"
               onerror="this.onerror=null;this.src='https://i.ytimg.com/vi/${esc(v.id)}/mqdefault.jpg'">
          ${v.form === 'shorts' ? '<span class="shorts-badge">SHORTS</span>' : ''}
          ${v.duration ? `<span class="duration">${esc(v.duration)}</span>` : ''}
          <span class="play-mark"><span>▶</span></span>
        </button>
        <div class="video-meta">
          ${SHOW_TITLE ? `<h3 class="video-title">${esc(v.title)}</h3>` : ''}
          ${SHOW_DESC && v.description ? `<p class="video-desc">${esc(v.description)}</p>` : ''}
          ${v.text ? `<p class="video-extra">${esc(v.text)}</p>` : ''}
        </div>
      </article>
    `;
  }).join('');

  grid.querySelectorAll('[data-video-id]').forEach(btn => {
    btn.addEventListener('click', () => openPlayer(btn.dataset.videoId, btn.dataset.title));
  });

  renderPages(pages);
}

function renderPages(pages){
  if(!pagination) return;

  if(!SHOW_PAGINATION || pages <= 1){
    pagination.innerHTML = '';
    return;
  }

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
  if(!id) return;
  playerTitle.textContent = title || 'YouTube Video';
  youtubeLink.href = `https://www.youtube.com/watch?v=${encodeURIComponent(id)}`;
  iframeBox.innerHTML = `<iframe src="https://www.youtube-nocookie.com/embed/${encodeURIComponent(id)}?autoplay=1&rel=0"
      allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>`;
  overlay.classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closePlayer(){
  overlay.classList.remove('open');
  iframeBox.innerHTML = '';
  document.body.style.overflow = '';
}

document.querySelectorAll('[data-filter]').forEach(btn => {
  btn.onclick = () => {
    filter = btn.dataset.filter;
    currentPage = 1;
    document.querySelectorAll('[data-filter]').forEach(x => x.classList.toggle('active', x === btn));
    render();
  };
});

document.getElementById('closePlayerBtn')?.addEventListener('click', closePlayer);
overlay?.addEventListener('click', e => { if(e.target === overlay) closePlayer(); });
document.addEventListener('keydown', e => { if(e.key === 'Escape') closePlayer(); });

render();
</script>
</body>
</html>
