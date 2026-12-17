<?php
declare(strict_types=1);

/* ==========================================================
   그룹 인트로 페이지 (now / post / exhibit / blue)
   - 각 그룹 폴더의 index.php에서 $groupKey 지정 후 include
   - 조회수는 세지 않음
========================================================== */

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/layout.php';

$rootDir = dirname(__DIR__);
$groupKey = in_array($groupKey ?? '', YT_GROUPS, true) ? $groupKey : 'now';
$groups = yt_load_groups($rootDir);
$groupCfg = $groups[$groupKey];

$isAdmin = !empty($_SESSION['admin_logged_in']);
$blocked = $groupKey === 'blue' && !$isAdmin;

$groupGalleries = $blocked ? [] : yt_group_galleries(yt_ordered_galleries($rootDir), $groupKey, $isAdmin);
$tabRows = yt_tab_rows($groupKey, $groupGalleries);

if ($blocked) http_response_code(403);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light">
<?php if ($groupKey === 'blue'): ?><meta name="robots" content="noindex,nofollow"><?php endif; ?>
<title><?= yt_h($groupCfg['title']) ?></title>
<style>
<?= yt_layout_css() ?>
.section-title{margin:0 0 14px;font-size:13px;font-weight:900;color:#6b7280;letter-spacing:.02em}
.section + .section{margin-top:40px}
.cards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}
.card{display:block;background:var(--panel);border:1px solid var(--line);border-radius:18px;padding:22px;text-decoration:none;color:var(--text);box-shadow:0 8px 24px rgba(17,24,39,.04);transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease}
.card:hover{transform:translateY(-2px);border-color:#cbd0d7;box-shadow:var(--shadow)}
.card-name{font-size:18px;font-weight:900;letter-spacing:-.02em;line-height:1.35;word-break:keep-all}
.card-desc{margin-top:8px;font-size:13px;line-height:1.55;color:var(--muted)}
.card-meta{margin-top:14px;display:flex;gap:6px;flex-wrap:wrap}
.chip{display:inline-block;padding:3px 8px;border-radius:999px;background:#f3f4f6;border:1px solid #e4e7eb;color:#6b7280;font-size:10px;font-weight:900}
.chip.private{background:#fff7ed;border-color:#fed7aa;color:#9a3412}
@media(max-width:850px){.cards{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:540px){.cards{grid-template-columns:1fr}.card{padding:18px}}
</style>
</head>
<body>
<?php yt_render_topbar($groupKey, $groupCfg, $tabRows); ?>

<main class="content">
  <?php if ($blocked): ?>
    <?php yt_render_private_card(); ?>
  <?php elseif (!$groupGalleries): ?>
    <section class="status-card">등록된 갤러리가 없습니다.</section>
  <?php else: ?>
    <?php
      $sections = $groupKey === 'now'
          ? ['수업용' => $tabRows[0], '수업 공용' => $tabRows[1]]
          : ['' => $groupGalleries];
    ?>
    <?php foreach ($sections as $label => $list): if (!$list) continue; ?>
      <section class="section">
        <?php if ($label !== ''): ?><h2 class="section-title"><?= yt_h($label) ?></h2><?php endif; ?>
        <div class="cards">
          <?php foreach ($list as $g): ?>
            <a class="card" href="../<?= yt_h($g['folder']) ?>/">
              <div class="card-name"><?= yt_h($g['name']) ?></div>
              <?php if ($g['description'] !== ''): ?><div class="card-desc"><?= yt_h($g['description']) ?></div><?php endif; ?>
              <div class="card-meta">
                <span class="chip"><?= yt_h(yt_source_label($g['sourceType'])) ?></span>
                <?php if ($g['visibility'] === 'private' && $groupKey !== 'blue'): ?><span class="chip private">PRIVATE</span><?php endif; ?>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  <?php endif; ?>

  <div class="footer-line"></div>
</main>
</body>
</html>
