<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$siteSettingsFile = __DIR__ . '/admin/site-settings.php';
$siteSettings = is_file($siteSettingsFile) ? include $siteSettingsFile : [];
if (!is_array($siteSettings)) $siteSettings = [];
$siteSettings = array_merge(['apiKey' => '', 'galleryOrder' => []], $siteSettings);

$galleries = yt_apply_gallery_order(
    yt_list_galleries(__DIR__),
    is_array($siteSettings['galleryOrder'] ?? null) ? $siteSettings['galleryOrder'] : []
);

$galleries = array_values(array_filter(
    $galleries,
    fn(array $gallery): bool => ($gallery['visibility'] ?? 'public') === 'public'
));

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

foreach ($galleries as &$gallery) {
    $source = (string)($gallery['sourceType'] ?? 'manual');
    $description = trim((string)($gallery['description'] ?? ''));
    if ($description === '' || in_array($description, $legacyDescriptions, true)) {
        $gallery['description'] = $sourceDefaultDescriptions[$source] ?? $description;
    }
}
unset($gallery);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>YouTube Gallery</title>
<style>
:root{--bg:#f6f7f9;--panel:#fff;--text:#16181d;--muted:#6c727f;--line:#e5e7eb;--accent:#ff0033;--soft:#fff0f3;--shadow:0 14px 40px rgba(17,24,39,.08)}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--text);font-family:Pretendard,-apple-system,BlinkMacSystemFont,"Segoe UI","Noto Sans KR",sans-serif}
.top{background:#fff;border-bottom:1px solid var(--line)}
.topin{max-width:1280px;margin:0 auto;padding:18px 20px;display:flex;align-items:center;justify-content:space-between;gap:18px}
.brand{display:flex;align-items:center;gap:12px;font-weight:900;text-decoration:none;color:var(--text)}
.icon{width:40px;height:40px;border-radius:12px;background:var(--accent);color:#fff;display:grid;place-items:center;box-shadow:0 8px 18px rgba(255,0,51,.22)}
.admin{border:1px solid var(--line);background:#fff;border-radius:10px;padding:9px 12px;text-decoration:none;font-size:12px;font-weight:800;color:var(--text)}
.admin:hover{background:#f3f4f6}
.main{max-width:1280px;margin:0 auto;padding:44px 20px 70px}
.hero h1{font-size:38px;letter-spacing:-.045em;margin:0}
.hero p{color:var(--muted);margin:10px 0 0}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-top:28px}
.card{background:var(--panel);border:1px solid var(--line);border-radius:18px;padding:22px;text-decoration:none;color:var(--text);box-shadow:0 8px 24px rgba(17,24,39,.04);transition:.18s}
.card:hover{transform:translateY(-2px);border-color:#cbd0d7;box-shadow:var(--shadow)}
.name{font-size:18px;font-weight:900}
.desc{color:var(--muted);font-size:13px;line-height:1.55;margin-top:7px}
.badge{display:inline-flex;margin-top:16px;padding:5px 8px;border-radius:999px;background:var(--soft);color:#ad0022;font-size:10px;font-weight:900}
.empty{margin-top:30px;padding:26px;background:#fff;border:1px dashed #d4d8de;border-radius:16px;color:var(--muted);text-align:center}
@media(max-width:850px){.grid{grid-template-columns:repeat(2,1fr)}}
@media(max-width:540px){.grid{grid-template-columns:1fr}.hero h1{font-size:30px}}
</style>
</head>
<body>
<script src="/favorite/favbar.js" defer></script>
<header class="top">
  <div class="topin">
    <a class="brand" href="./" aria-label="전체 갤러리로 이동">
      <span class="icon">▶</span>
      <span>YouTube Gallery</span>
    </a>
    <span><a class="admin" href="/">BLUEzz</a></span>
    <a class="admin" href="admin/">Admin</a>
  </div>
</header>

<main class="main">
  <section class="hero">
    <h1>갤러리 선택</h1>
    <p>원하는 영상 갤러리를 선택하세요.</p>
  </section>

  <?php if(!$galleries): ?>
    <div class="empty">생성된 갤러리가 없습니다. 관리자 페이지에서 새 갤러리를 생성하세요.</div>
  <?php else: ?>
    <div class="grid">
      <?php foreach($galleries as $g): ?>
        <a class="card" href="<?=yt_h($g['folder'])?>/">
          <div class="name"><?=yt_h($g['name'])?></div>
          <div class="desc"><?=yt_h($g['description'])?></div>
          <span class="badge"><?=yt_h(strtoupper($g['sourceType']))?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
</body>
</html>
