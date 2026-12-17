<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__) . '/includes/functions.php';

$rootDir = dirname(__DIR__);
$credentialsFile = __DIR__ . '/credentials.php';
$credentials = is_file($credentialsFile) ? include $credentialsFile : [];
if (!is_array($credentials)) $credentials = [];

$siteSettingsFile = __DIR__ . '/site-settings.php';
$siteSettings = is_file($siteSettingsFile) ? include $siteSettingsFile : [];
if (!is_array($siteSettings)) $siteSettings = [];
$siteSettings = array_merge(['galleryOrder' => []], $siteSettings);

$sourceDefaultDescriptions = yt_default_descriptions();

function admin_redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}
function admin_flash(string $message): void {
    $_SESSION['flash'] = $message;
}
function admin_is_logged_in(): bool {
    return !empty($_SESSION['admin_logged_in']);
}
function admin_folder_ok(string $folder): bool {
    return (bool)preg_match('/^[A-Za-z0-9_-]+$/', $folder);
}
function admin_write_site_settings(string $file, array $galleryOrder): bool {
    $php = "<?php\nreturn [\n"
        . "    'galleryOrder' => " . var_export(array_values($galleryOrder), true) . ",\n"
        . "];\n";
    return file_put_contents($file, $php, LOCK_EX) !== false;
}

if (isset($_GET['logout'])) {
    session_destroy();
    admin_redirect('./');
}

$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $id = trim((string)($_POST['username'] ?? ''));
    $pw = (string)($_POST['password'] ?? '');

    $expectedUser = (string)($credentials['username'] ?? 'admin');
    $expectedHash = (string)($credentials['password_sha256'] ?? '');

    if (hash_equals($expectedUser, $id) && hash_equals($expectedHash, hash('sha256', $pw))) {
        $_SESSION['admin_logged_in'] = true;
        admin_redirect('./');
    }
    $loginError = 'ID 또는 PASSWORD가 올바르지 않습니다.';
}

if (!admin_is_logged_in()):
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>관리자 로그인</title>
<style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f6f7f9;font-family:Pretendard,-apple-system,BlinkMacSystemFont,"Segoe UI","Noto Sans KR",sans-serif;color:#16181d}
.box{width:min(420px,calc(100vw - 32px));background:#fff;border:1px solid #e5e7eb;border-radius:20px;padding:24px;box-shadow:0 14px 40px rgba(17,24,39,.1)}
h1{font-size:21px;margin:0 0 8px}p{font-size:13px;color:#6c727f;line-height:1.5}.f{margin-top:14px}
label{display:block;font-size:12px;font-weight:800;margin-bottom:6px}
input{width:100%;box-sizing:border-box;border:1px solid #d9dde4;border-radius:10px;padding:11px}
.btn{width:100%;margin-top:16px;border:0;background:#ff0033;color:#fff;border-radius:10px;padding:11px;font-weight:900;cursor:pointer}
.err{font-size:12px;color:#b91c1c;margin-top:9px}.back{display:block;text-align:center;margin-top:13px;color:#6c727f;font-size:12px;text-decoration:none}
</style>
</head>
<body>
<form class="box" method="post">
  <input type="hidden" name="action" value="login">
  <h1>관리자 로그인</h1>
  <p>관리자 설정에서 ID와 PASSWORD를 변경할 수 있습니다.</p>
  <div class="f"><label>ID</label><input name="username" value="<?=yt_h((string)($credentials['username'] ?? 'admin'))?>" autocomplete="username"></div>
  <div class="f"><label>PASSWORD</label><input name="password" type="password" autocomplete="current-password"></div>
  <?php if($loginError): ?><div class="err"><?=yt_h($loginError)?></div><?php endif; ?>
  <button class="btn">로그인</button>
  <a class="back" href="../">← 사용자 페이지</a>
</form>
</body>
</html>
<?php
exit;
endif;

$flash = (string)($_SESSION['flash'] ?? '');
unset($_SESSION['flash']);

$gallerySaveFlash = (string)($_SESSION['gallery_save_flash'] ?? '');
unset($_SESSION['gallery_save_flash']);

$page = (string)($_GET['page'] ?? 'gallery');
if (!in_array($page, ['gallery','groups','settings'], true)) $page = 'gallery';

$groupsCfg = yt_load_groups($rootDir);

$galleries = yt_apply_gallery_order(
    yt_list_galleries($rootDir),
    is_array($siteSettings['galleryOrder'] ?? null) ? $siteSettings['galleryOrder'] : []
);
$selectedFolder = (string)($_GET['gallery'] ?? ($galleries[0]['folder'] ?? ''));
if ($selectedFolder !== '' && !admin_folder_ok($selectedFolder)) $selectedFolder = '';

/* ------------------------------------------
   POST: SAVE GALLERY
------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_gallery') {
    $folder = trim((string)($_POST['folder'] ?? ''));

    if (!admin_folder_ok($folder) || !is_dir($rootDir . '/' . $folder)) {
        admin_flash('잘못된 갤러리 폴더입니다.');
        admin_redirect('./?page=gallery');
    }

    $path = $rootDir . '/' . $folder . '/config.php';
    $oldConfig = is_file($path) ? include $path : [];
    if (!is_array($oldConfig)) $oldConfig = [];

    $sourceType = in_array($_POST['sourceType'] ?? '', YT_SOURCE_TYPES, true) ? (string)$_POST['sourceType'] : 'youtube';
    $group = in_array($_POST['group'] ?? '', YT_GROUPS, true) ? (string)$_POST['group'] : 'now';
    $section = $group === 'now' && in_array($_POST['section'] ?? '', YT_SECTIONS, true) ? (string)$_POST['section'] : ($group === 'now' ? 'class' : '');

    $next = [
        'id' => trim((string)($_POST['id'] ?? $folder)) ?: $folder,
        'name' => trim((string)($_POST['name'] ?? '')) ?: 'YouTube Gallery',
        'description' => trim((string)($_POST['description'] ?? '')),
        'visibility' => in_array($_POST['visibility'] ?? '', ['public','private'], true)
            ? $_POST['visibility']
            : 'public',
        'group' => $group,
        'section' => $section,
        'sourceType' => $sourceType,
        'manualVideos' => yt_parse_manual_text((string)($_POST['manualList'] ?? '')),
        'columns' => max(1, min(8, (int)($_POST['columns'] ?? ($oldConfig['columns'] ?? 4)))),
        'rows' => max(1, min(20, (int)($_POST['rows'] ?? ($oldConfig['rows'] ?? 3)))),
        'perPage' => max(1, min(200, (int)($_POST['perPage'] ?? ($oldConfig['perPage'] ?? 10)))),
        'showTitle' => isset($_POST['showTitle']),
        'showDescription' => isset($_POST['showDescription']),
        'showPagination' => isset($_POST['showPagination']),
        'showDuration' => isset($_POST['showDuration']),
        'showUploaded' => isset($_POST['showUploaded']),
        'headerMode' => ($_POST['headerMode'] ?? '') === 'custom' ? 'custom' : 'group',
        'headerTitle' => trim((string)($_POST['headerTitle'] ?? '')),
        'headerSubtitle' => trim((string)($_POST['headerSubtitle'] ?? '')),
        'headerBadge' => trim(str_replace("\r", '', (string)($_POST['headerBadge'] ?? ''))),
        'mobileCols' => in_array((int)($_POST['mobileCols'] ?? 0), [1, 2], true) ? (int)$_POST['mobileCols'] : 0,
    ];

    $metaMsg = '';
    if ($sourceType === 'youtube') {
        @set_time_limit(60);
        [$next['manualVideos'], $stat] = yt_fill_video_meta(
            $next['manualVideos'],
            is_array($oldConfig['manualVideos'] ?? null) ? $oldConfig['manualVideos'] : [],
            isset($_POST['refreshVideoInfo'])
        );
        if ($stat['fetched'] > 0) $metaMsg .= " 영상 정보 {$stat['fetched']}개를 가져왔습니다.";
        if ($stat['failed'] > 0) $metaMsg .= " {$stat['failed']}개는 가져오지 못했습니다(비공개·삭제 영상이거나 서버 접속 제한).";
        if ($stat['pending'] > 0) $metaMsg .= " 남은 {$stat['pending']}개는 한 번 더 저장하면 이어서 가져옵니다.";
    }

    $_SESSION['gallery_save_flash'] = yt_write_config($path, $next)
        ? '갤러리 설정을 서버 파일에 저장했습니다.' . $metaMsg
        : '설정 저장 실패: 서버 쓰기 권한을 확인하세요.';
    admin_redirect('./?page=gallery&gallery=' . rawurlencode($folder));
}

/* ------------------------------------------
   POST: CREATE GALLERY
------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_gallery') {
    $folder = trim((string)($_POST['folder'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $source = in_array($_POST['sourceType'] ?? '', YT_SOURCE_TYPES, true)
        ? (string)$_POST['sourceType']
        : 'youtube';
    $visibility = in_array($_POST['visibility'] ?? '', ['public','private'], true)
        ? $_POST['visibility']
        : 'public';
    $group = in_array($_POST['group'] ?? '', YT_GROUPS, true) ? (string)$_POST['group'] : 'now';
    $section = $group === 'now' ? (in_array($_POST['section'] ?? '', YT_SECTIONS, true) ? (string)$_POST['section'] : 'class') : '';

    if (!admin_folder_ok($folder) || $name === '') {
        admin_flash('폴더명과 갤러리 이름을 확인하세요.');
        admin_redirect('./?page=gallery');
    }

    if (yt_is_reserved_folder($folder)) {
        admin_flash('now / post / exhibit / blue / admin / includes 는 갤러리 폴더명으로 쓸 수 없습니다.');
        admin_redirect('./?page=gallery');
    }

    $dir = $rootDir . '/' . $folder;
    if (is_dir($dir)) {
        admin_flash('이미 존재하는 폴더입니다.');
        admin_redirect('./?page=gallery');
    }

    if (!mkdir($dir, 0755, true)) {
        admin_flash('갤러리 폴더를 만들 수 없습니다.');
        admin_redirect('./?page=gallery');
    }

    file_put_contents(
        $dir . '/index.php',
        "<?php\n\$galleryDir = __DIR__;\nrequire dirname(__DIR__) . '/includes/gallery-page.php';\n"
    );

    yt_write_config($dir . '/config.php', [
        'id' => $folder,
        'name' => $name,
        'description' => $sourceDefaultDescriptions[$source] ?? '',
        'visibility' => $visibility,
        'group' => $group,
        'section' => $section,
        'sourceType' => $source,
        'manualVideos' => [],
        'columns' => 4,
        'rows' => 3,
        'perPage' => 10,
        'showTitle' => true,
        'showDescription' => true,
        'showPagination' => true,
        'showDuration' => true,
        'showUploaded' => true,
    ]);

    admin_flash('새 갤러리를 생성했습니다.');
    admin_redirect('./?page=gallery&gallery=' . rawurlencode($folder));
}

/* ------------------------------------------
   POST: DELETE GALLERY
------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_gallery') {
    $folder = trim((string)($_POST['folder'] ?? ''));

    if (admin_folder_ok($folder) && !yt_is_reserved_folder($folder)) {
        $dir = $rootDir . '/' . $folder;
        @unlink($dir . '/views.json');
        @unlink($dir . '/config.php');
        @unlink($dir . '/index.php');
        @rmdir($dir);
    }

    admin_flash('갤러리를 삭제했습니다.');
    admin_redirect('./?page=gallery');
}

/* ------------------------------------------
   POST: SIDEBAR GALLERY ORDER
------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_gallery_order') {
    $postedOrder = array_values(array_filter(
        array_map('trim', explode(',', (string)($_POST['galleryOrder'] ?? '')))
    ));

    $actualFolders = array_column(yt_list_galleries($rootDir), 'folder');
    $galleryOrder = array_values(array_intersect($postedOrder, $actualFolders));

    foreach ($actualFolders as $folder) {
        if (!in_array($folder, $galleryOrder, true)) {
            $galleryOrder[] = $folder;
        }
    }

    $ok = admin_write_site_settings($siteSettingsFile, $galleryOrder);

    if (($_POST['ajax'] ?? '') === '1') {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'ok' => $ok,
            'message' => $ok ? '메뉴 순서를 저장했습니다.' : '메뉴 순서 저장에 실패했습니다.',
            'order' => $galleryOrder,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    admin_flash($ok ? '메뉴 순서를 저장했습니다.' : '메뉴 순서 저장에 실패했습니다.');
    $returnGallery = trim((string)($_POST['currentGallery'] ?? ''));
    $url = './?page=gallery';
    if ($returnGallery !== '' && admin_folder_ok($returnGallery)) {
        $url .= '&gallery=' . rawurlencode($returnGallery);
    }
    admin_redirect($url);
}

/* ------------------------------------------
   POST: SETTINGS (ADMIN ACCOUNT)
------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_settings') {
    $username = trim((string)($_POST['username'] ?? 'admin')) ?: 'admin';

    $actualFolders = array_column(yt_list_galleries($rootDir), 'folder');
    $savedOrder = is_array($siteSettings['galleryOrder'] ?? null)
        ? array_map('strval', $siteSettings['galleryOrder'])
        : [];

    $galleryOrder = array_values(array_intersect($savedOrder, $actualFolders));
    foreach ($actualFolders as $folder) {
        if (!in_array($folder, $galleryOrder, true)) {
            $galleryOrder[] = $folder;
        }
    }

    $pw = (string)($_POST['newPassword'] ?? '');
    $confirm = (string)($_POST['confirmPassword'] ?? '');

    $currentHash = (string)($credentials['password_sha256'] ?? '');
    $newHash = $currentHash;

    if ($pw !== '') {
        if (mb_strlen($pw) < 6) {
            admin_flash('새 PASSWORD는 6자 이상이어야 합니다.');
            admin_redirect('./?page=settings');
        }
        if (!hash_equals($pw, $confirm)) {
            admin_flash('새 PASSWORD 확인 값이 일치하지 않습니다.');
            admin_redirect('./?page=settings');
        }
        $newHash = hash('sha256', $pw);
    }

    $credentialPhp = "<?php
return [
"
        . "    'username' => " . var_export($username, true) . ",
"
        . "    'password_sha256' => " . var_export($newHash, true) . ",
"
        . "];
";

    $credentialOk = file_put_contents($credentialsFile, $credentialPhp, LOCK_EX) !== false;
    $settingsOk = admin_write_site_settings($siteSettingsFile, $galleryOrder);

    if ($credentialOk && $settingsOk) {
        $credentials = ['username' => $username, 'password_sha256' => $newHash];
        $siteSettings = ['galleryOrder' => $galleryOrder];
        admin_flash('설정을 저장했습니다.');
    } else {
        admin_flash('설정 파일 저장에 실패했습니다. admin 폴더의 쓰기 권한을 확인하세요.');
    }

    admin_redirect('./?page=settings');
}

/* ------------------------------------------
   POST: GROUP SETTINGS
------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_groups') {
    $posted = is_array($_POST['groups'] ?? null) ? $_POST['groups'] : [];
    $next = [];
    foreach (yt_group_defaults() as $key => $def) {
        $row = is_array($posted[$key] ?? null) ? $posted[$key] : [];
        $next[$key] = [
            'title' => trim((string)($row['title'] ?? '')) ?: $def['title'],
            'subtitle' => trim((string)($row['subtitle'] ?? '')),
            'badge' => $key === 'exhibit' ? trim(str_replace("\r", '', (string)($row['badge'] ?? ''))) : '',
            'mobileCols' => ((int)($row['mobileCols'] ?? 2)) === 1 ? 1 : 2,
        ];
    }
    admin_flash(yt_write_groups($rootDir, $next)
        ? '그룹 설정을 저장했습니다.'
        : '그룹 설정 저장 실패: admin 폴더 쓰기 권한을 확인하세요.');
    admin_redirect('./?page=groups');
}

/* ------------------------------------------
   LOAD CURRENT GALLERY
------------------------------------------ */
$galleries = yt_apply_gallery_order(
    yt_list_galleries($rootDir),
    is_array($siteSettings['galleryOrder'] ?? null) ? $siteSettings['galleryOrder'] : []
);

if ($selectedFolder === '' && $galleries) {
    $selectedFolder = $galleries[0]['folder'];
}

$configPath = $selectedFolder ? $rootDir . '/' . $selectedFolder . '/config.php' : '';
$config = ($configPath && is_file($configPath)) ? include $configPath : [];
if (!is_array($config)) $config = [];

$sourceType = $config ? yt_source_type($config) : 'youtube';
if ($config) {
    $config['description'] = yt_display_description($config);
}
$hiddenCount = $config ? yt_hidden_count($config) : 0;
[$curGroup, $curSection] = $config ? yt_gallery_group($selectedFolder, $config) : ['now', 'class'];
$curViews = $config ? yt_views_read($rootDir . '/' . $selectedFolder) : ['today' => 0, 'total' => 0];
$legacyInfo = (bool)($config['showVideoInfo'] ?? true);
$curShowDuration = (bool)($config['showDuration'] ?? $legacyInfo);
$curShowUploaded = (bool)($config['showUploaded'] ?? $legacyInfo);

/* 사이드바 : 그룹(구역)별 묶음, 묶음 안에서는 저장된 순서 */
$sidebarBlocks = [];
foreach (YT_GROUPS as $gk) {
    $keys = $gk === 'now' ? ['now:class', 'now:common'] : [$gk . ':'];
    foreach ($keys as $k) $sidebarBlocks[$k] = [];
}
foreach ($galleries as $g) {
    $sidebarBlocks[$g['group'] . ':' . $g['section']][] = $g;
}
$sidebarLabels = [
    'now:class' => 'now · 수업용', 'now:common' => 'now · 수업 공용',
    'post:' => 'post · 지난 수업', 'exhibit:' => 'exhibit · 전시', 'blue:' => 'blue · 개인 (관리자 전용)',
];
$galleriesSorted = array_merge(...array_values($sidebarBlocks));

$manualText = yt_manual_to_text(
    is_array($config['manualVideos'] ?? null) ? $config['manualVideos'] : []
);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>YouTube Gallery Admin</title>
<style>
:root{--bg:#f6f7f9;--panel:#fff;--text:#16181d;--muted:#6c727f;--line:#e5e7eb;--accent:#ff0033;--soft:#fff0f3;--shadow:0 14px 40px rgba(17,24,39,.08)}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--text);font-family:Pretendard,-apple-system,BlinkMacSystemFont,"Segoe UI","Noto Sans KR",sans-serif}
button,input,textarea,select{font:inherit}
button{cursor:pointer}
.app{display:grid;grid-template-columns:260px minmax(0,1fr);min-height:100vh}
.side{position:sticky;top:0;height:100vh;background:#fff;border-right:1px solid var(--line);padding:20px 14px;display:flex;flex-direction:column}
.brand{display:flex;align-items:center;gap:10px;font-weight:900;padding:8px;text-decoration:none;color:var(--text)}
.icon{width:34px;height:34px;border-radius:10px;background:var(--accent);color:#fff;display:grid;place-items:center}
.main-nav{display:grid;gap:6px;margin-top:16px;padding-bottom:15px;border-bottom:1px solid var(--line)}
.nav-item{display:flex;align-items:center;gap:8px;border-radius:10px;padding:10px 11px;text-decoration:none;color:#68717c;font-size:12px;font-weight:850}
.nav-item:hover{background:#f6f7f9;color:var(--text)}
.nav-item.active{background:var(--soft);color:#ad0022}
.list-title{font-size:10px;color:#8a929c;font-weight:850;padding:15px 8px 8px;text-transform:uppercase;letter-spacing:.04em}
.list{display:grid;gap:8px;overflow:auto}
.gallery-row{display:grid;gap:5px}
.item{border:1px solid transparent;background:#f8f9fb;border-radius:11px;padding:11px;text-decoration:none;color:inherit}
.item:hover{border-color:#d9dde4}
.item.active{border-color:#ff9bac;background:var(--soft)}
.item-name{font-size:13px;font-weight:900}
.private-badge{display:inline-flex;vertical-align:1px;margin-left:5px;padding:2px 5px;border-radius:999px;background:#f3f4f6;color:#6b7280;border:1px solid #d9dde4;font-size:8px;font-weight:900;letter-spacing:.03em}

.item-meta{font-size:10px;color:var(--muted);margin-top:5px}
.view{display:block;border:1px solid var(--line);border-radius:8px;padding:7px;text-align:center;font-size:10px;font-weight:800;text-decoration:none;background:#fff;color:var(--text)}
.spacer{flex:1}
.sidebtn{border:1px solid var(--line);background:#fff;border-radius:10px;padding:10px;font-weight:800}
.logout{display:block;text-align:center;color:var(--muted);font-size:11px;text-decoration:none;margin-top:12px}
.main{padding:28px 28px 60px}
.top{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:20px}
h1{font-size:26px;margin:0}
.sub{font-size:13px;color:var(--muted);margin-top:6px}
.card{background:#fff;border:1px solid var(--line);border-radius:18px;padding:20px;box-shadow:0 8px 24px rgba(17,24,39,.04)}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:17px}
.full{grid-column:1/-1}
.card h2{font-size:15px;margin:0 0 15px}
.field{margin-bottom:14px}
.field:last-child{margin-bottom:0}
label{display:block;font-size:12px;font-weight:850;margin-bottom:6px}
input,textarea,select{width:100%;border:1px solid #d9dde4;background:#fff;border-radius:10px;padding:10px 11px;outline:none}
input:focus,textarea:focus,select:focus{border-color:#9ea6b0;box-shadow:0 0 0 3px rgba(17,24,39,.04)}
textarea{min-height:145px;resize:vertical;line-height:1.55}
.help{font-size:10px;color:var(--muted);line-height:1.5;margin-top:6px}
.check{display:flex;align-items:center;gap:8px;margin:9px 0}
.check input{width:auto}
.actions{display:flex;gap:8px;justify-content:flex-end;margin-top:17px}
.btn{border:1px solid var(--line);background:#fff;border-radius:10px;padding:9px 13px;font-weight:800;text-decoration:none;color:var(--text)}
.primary{background:var(--accent);border-color:var(--accent);color:#fff}
.danger{color:#b91c1c;border-color:#fecaca}
.flash{margin-bottom:15px;padding:11px 13px;border:1px solid #bbf7d0;background:#f0fdf4;color:#166534;border-radius:10px;font-size:12px}
.save-flash{margin:10px 0 0;text-align:right}
.danger-zone{margin-top:24px;border:1px solid #fecaca;background:#fffafa}
.danger-zone h2{color:#991b1b}
.danger-zone p{font-size:11px;color:#7f1d1d;line-height:1.55;margin:0}
.warn{margin-top:8px;padding:9px 11px;border:1px solid #fde68a;background:#fffbeb;color:#92400e;border-radius:9px;font-size:11px;line-height:1.5}
.setting-note{padding:13px;border-radius:11px;background:#f7f8fa;color:var(--muted);font-size:11px;line-height:1.6}
.list-title{display:flex;align-items:center;justify-content:space-between;gap:8px}
.sidebar-order-hint{font-size:8px;font-weight:700;color:#a0a7b0;text-transform:none;letter-spacing:0}
.sidebar-sort-row{display:grid;grid-template-columns:30px minmax(0,1fr);gap:6px;align-items:stretch;transition:opacity .14s ease}
.side-group-head{margin:12px 0 2px;padding:0 2px;font-size:10px;font-weight:900;color:#8a919b;letter-spacing:.04em;text-transform:none}
.side-group-head:first-child{margin-top:0}
.side-group-empty{font-size:11px;color:#b0b6bf;padding:4px 2px}
.group-link{margin-left:6px;font-size:11px;font-weight:700;color:var(--muted);text-decoration:none}
.group-link:hover{color:var(--accent)}
.views-box{display:flex;gap:10px;flex-wrap:wrap}
.views-box div{flex:1;min-width:110px;border:1px solid var(--line);border-radius:10px;padding:10px 12px;background:#fafbfc}
.views-box b{display:block;font-size:20px;letter-spacing:-.02em}
.views-box span{font-size:11px;color:var(--muted);font-weight:700}
.sidebar-sort-row.dragging{opacity:.38}
.sidebar-sort-row.drag-over .item{border-color:var(--accent);background:#fff5f7}
.sidebar-drag-handle{width:30px;min-height:100%;border:1px solid var(--line);background:#fff;border-radius:9px;color:#9aa1aa;font-size:16px;font-weight:900;line-height:1;letter-spacing:-3px;cursor:grab}
.sidebar-drag-handle:hover{border-color:#adb5bf;color:#434a53;background:#f4f5f7}
.sidebar-drag-handle:active{cursor:grabbing}
.sidebar-sort-row .item{min-width:0}
.sidebar-order-status{min-height:17px;padding:5px 8px 0;font-size:9px;color:#6b7280}
.sidebar-order-status.saving{color:#6b7280}
.sidebar-order-status.saved{color:#15803d}
.sidebar-order-status.error{color:#b91c1c}

.modal{position:fixed;inset:0;background:rgba(0,0,0,.5);display:none;place-items:center;padding:16px;z-index:50}
.modal.open{display:grid}
.modalbox{width:min(470px,100%);background:#fff;border-radius:16px;padding:19px}
.modalbox h2{margin:0 0 14px;font-size:18px}
@media(max-width:980px){
  .app{grid-template-columns:1fr}
  .side{position:relative;height:auto}
  .list{grid-template-columns:repeat(2,1fr)}
  .spacer{display:none}
  .grid{grid-template-columns:1fr}
  .full{grid-column:auto}
}
</style>
</head>
<body>
<div class="app">
  <aside class="side">
    <a class="brand" href="../now/">
      <span class="icon">▶</span>
      <span>YouTube Gallery Admin</span>
    </a>

    <button class="sidebtn" style="margin-top:14px" type="button" id="openCreate">＋ 새 갤러리</button>

    <nav class="main-nav">
      <a class="nav-item <?=$page==='gallery'?'active':''?>" href="?page=gallery<?= $selectedFolder ? '&gallery='.rawurlencode($selectedFolder) : '' ?>">▣ &nbsp;갤러리 관리</a>
      <a class="nav-item <?=$page==='groups'?'active':''?>" href="?page=groups">▤ &nbsp;그룹 설정</a>
    </nav>

    <?php if($page === 'gallery'): ?>
      <div class="list-title">
        <span>Galleries</span>
        <span class="sidebar-order-hint">drag to reorder</span>
      </div>

      <div class="list" id="sidebarGalleryList">
        <?php foreach($sidebarBlocks as $blockKey => $blockList): ?>
          <div class="side-group-head"><?=yt_h($sidebarLabels[$blockKey] ?? $blockKey)?></div>
          <?php if(!$blockList): ?><div class="side-group-empty">갤러리 없음</div><?php endif; ?>
          <?php foreach($blockList as $g): $gv = yt_views_read($rootDir . '/' . $g['folder']); ?>
          <div class="gallery-row sidebar-sort-row"
               data-folder="<?=yt_h($g['folder'])?>"
               data-block="<?=yt_h($blockKey)?>"
               draggable="true">
            <button class="sidebar-drag-handle"
                    type="button"
                    aria-label="<?=yt_h($g['name'])?> 순서 이동"
                    title="마우스로 드래그하여 순서 변경 (같은 묶음 안에서만)">⋮⋮</button>

            <a class="item <?=$g['folder']===$selectedFolder?'active':''?>"
               href="?page=gallery&gallery=<?=yt_h($g['folder'])?>">
              <div class="item-name">
                <?=yt_h($g['name'])?>
                <?php if($g['visibility'] === 'private' && $g['group'] !== 'blue'): ?>
                  <span class="private-badge">PRIVATE</span>
                <?php endif; ?>
              </div>
              <div class="item-meta"><?=yt_h(yt_source_label($g['sourceType']))?> · <?=yt_h($g['folder'])?> · 오늘 <?= (int)$gv['today'] ?> / 누적 <?= (int)$gv['total'] ?></div>
            </a>
          </div>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </div>

      <div id="sidebarOrderStatus" class="sidebar-order-status" aria-live="polite"></div>

      <form id="sidebarOrderForm" method="post" style="display:none">
        <input type="hidden" name="action" value="save_gallery_order">
        <input type="hidden" name="ajax" value="1">
        <input type="hidden" name="currentGallery" value="<?=yt_h($selectedFolder)?>">
        <input type="hidden" name="galleryOrder" id="sidebarGalleryOrderInput"
               value="<?=yt_h(implode(',', array_column($galleriesSorted, 'folder')))?>">
      </form>
    <?php endif; ?>

    <div class="spacer"></div>
    <a class="nav-item <?=$page==='settings'?'active':''?>" href="?page=settings">⚙ &nbsp;설정</a>
    <a class="logout" href="?logout=1">로그아웃</a>
  </aside>

  <main class="main">
    <?php if($flash): ?><div class="flash"><?=yt_h($flash)?></div><?php endif; ?>

    <?php if($page === 'settings'): ?>
      <div class="top">
        <div>
          <h1>설정</h1>
          <div class="sub">관리자 계정을 관리합니다.</div>
        </div>
      </div>

      <div class="grid">
        <section class="card">
          <h2>공통 설정</h2>
          <form method="post">
            <input type="hidden" name="action" value="save_settings">

            <div class="field">
              <label>Admin ID</label>
              <input name="username" value="<?=yt_h((string)($credentials['username'] ?? 'admin'))?>" autocomplete="username">
            </div>

            <div class="field">
              <label>새 PASSWORD <span style="color:var(--muted);font-weight:500">(변경할 때만 입력)</span></label>
              <input type="password" name="newPassword" placeholder="6자 이상" autocomplete="new-password">
            </div>

            <div class="field">
              <label>새 PASSWORD 확인</label>
              <input type="password" name="confirmPassword" placeholder="한 번 더 입력" autocomplete="new-password">
            </div>

            <div class="actions">
              <button class="btn primary" type="submit">설정 저장</button>
            </div>
          </form>
        </section>

        <section class="card">
          <h2>저장 위치</h2>
          <div class="setting-note">
            관리자 계정은 <b>admin/credentials.php</b>에 저장됩니다.<br><br>
            갤러리 메뉴 순서는 <b>admin/site-settings.php</b>에 저장됩니다.<br><br>
            그룹 설정은 <b>admin/groups.php</b>, 조회수는 각 갤러리 폴더의 <b>views.json</b>에 저장됩니다.<br><br>
            각 갤러리의 링크와 표시 설정은 해당 폴더의 <b>config.php</b>에 저장됩니다.
          </div>
        </section>
      </div>

    <?php elseif($page === 'groups'): ?>
      <div class="top">
        <div>
          <h1>그룹 설정</h1>
          <div class="sub">그룹별 상단 제목·부제와 모바일 배열을 정합니다. 그룹끼리는 서로 링크되지 않습니다.</div>
        </div>
      </div>

      <form method="post">
        <input type="hidden" name="action" value="save_groups">
        <div class="grid">
          <?php foreach($groupsCfg as $gk => $gc): ?>
            <section class="card">
              <h2><?=yt_h(yt_group_label($gk))?> <a class="group-link" href="../<?=$gk?>/" target="_blank" rel="noopener noreferrer">/youtube/<?=$gk?>/ ↗</a></h2>
              <div class="field">
                <label>제목</label>
                <input name="groups[<?=$gk?>][title]" value="<?=yt_h($gc['title'])?>">
              </div>
              <div class="field">
                <label>부제</label>
                <input name="groups[<?=$gk?>][subtitle]" value="<?=yt_h($gc['subtitle'])?>" placeholder="비워 두면 표시하지 않음">
              </div>
              <?php if($gk === 'exhibit'): ?>
                <div class="field">
                  <label>오른쪽 상자</label>
                  <textarea name="groups[exhibit][badge]" style="min-height:64px" placeholder="2026&#10;2학기"><?=yt_h($gc['badge'])?></textarea>
                  <div class="help">줄바꿈한 그대로 표시됩니다. 비워 두면 상자를 표시하지 않습니다. 전시 갤러리마다 제목·오른쪽 상자·모바일 배열을 따로 정할 수도 있습니다(갤러리 관리 > 상단 표시). exhibit에는 BLUEzz / Admin 버튼과 갤러리 제목·설명 영역이 나오지 않습니다.</div>
                </div>
              <?php endif; ?>
              <div class="field">
                <label>모바일 배열 (유튜브 링크)</label>
                <select name="groups[<?=$gk?>][mobileCols]">
                  <option value="2" <?=$gc['mobileCols'] === 2 ? 'selected' : ''?>>2열 · 썸네일 그리드</option>
                  <option value="1" <?=$gc['mobileCols'] === 1 ? 'selected' : ''?>>1열 · 왼쪽 썸네일 + 오른쪽 글</option>
                </select>
                <div class="help">폭 760px 이하 화면에만 적용됩니다. 사이트 링크는 모바일에서 항상 1열입니다.</div>
              </div>
            </section>
          <?php endforeach; ?>
        </div>
        <div class="actions">
          <button class="btn primary" type="submit">그룹 설정 저장</button>
        </div>
      </form>

    <?php else: ?>
      <div class="top">
        <div>
          <h1>갤러리 관리</h1>
          <div class="sub">각 폴더의 config.php를 직접 저장하여 갤러리별 설정을 독립적으로 관리합니다.</div>
        </div>
      </div>

      <?php if(!$selectedFolder || !$config): ?>
        <div class="card">갤러리가 없습니다. 왼쪽의 새 갤러리 버튼으로 생성하세요.</div>
      <?php else: ?>
        <form method="post">
          <input type="hidden" name="action" value="save_gallery">
          <input type="hidden" name="folder" value="<?=yt_h($selectedFolder)?>">

          <div class="grid">
            <section class="card">
              <h2>기본 정보</h2>

              <div class="field">
                <label>갤러리 ID</label>
                <input name="id" value="<?=yt_h((string)($config['id'] ?? $selectedFolder))?>">
              </div>

              <div class="field">
                <label>갤러리 이름</label>
                <input name="name" value="<?=yt_h((string)($config['name'] ?? ''))?>">
              </div>

              <div class="field">
                <label>설명</label>
                <textarea id="galleryDescription" name="description" style="min-height:90px"><?=yt_h((string)($config['description'] ?? ''))?></textarea>
              </div>

              <div class="field">
                <label>그룹</label>
                <select name="group" id="groupSelect">
                  <?php foreach(YT_GROUPS as $gk): ?>
                    <option value="<?=$gk?>" <?=$curGroup === $gk ? 'selected' : ''?>><?=yt_h(yt_group_label($gk))?></option>
                  <?php endforeach; ?>
                </select>
                <div class="help">그룹을 바꿔도 갤러리 주소와 조회수는 그대로 유지됩니다.</div>
              </div>

              <div class="field group-only now">
                <label>구역 (now)</label>
                <select name="section">
                  <option value="class" <?=$curSection !== 'common' ? 'selected' : ''?>>수업용</option>
                  <option value="common" <?=$curSection === 'common' ? 'selected' : ''?>>수업 공용</option>
                </select>
              </div>

              <div class="field group-not blue">
                <label>공개 설정</label>
                <select name="visibility">
                  <option value="public" <?=($config['visibility'] ?? 'public') === 'public' ? 'selected' : ''?>>공개</option>
                  <option value="private" <?=($config['visibility'] ?? 'public') === 'private' ? 'selected' : ''?>>비공개</option>
                </select>
                <div class="help">비공개 갤러리는 인트로와 상단 탭에서 숨겨지고 관리자만 볼 수 있습니다.</div>
              </div>
              <div class="setting-note group-only blue">blue 그룹은 전체가 관리자 전용입니다. 공개 설정과 상관없이 비공개로 처리됩니다.</div>

            </section>

            <section class="card group-only exhibit">
              <h2>상단 표시 (exhibit 전시)</h2>
              <?php $hMode = ($config['headerMode'] ?? 'group') === 'custom' ? 'custom' : 'group'; ?>
              <div class="field">
                <label>상단 제목</label>
                <select name="headerMode" id="headerMode">
                  <option value="group" <?=$hMode === 'group' ? 'selected' : ''?>>그룹명 사용 (<?=yt_h($groupsCfg['exhibit']['title'])?>)</option>
                  <option value="custom" <?=$hMode === 'custom' ? 'selected' : ''?>>별도 작성</option>
                </select>
              </div>
              <div class="header-custom">
                <div class="field">
                  <label>제목</label>
                  <input name="headerTitle" value="<?=yt_h((string)($config['headerTitle'] ?? ''))?>" placeholder="예: Student Works">
                </div>
                <div class="field">
                  <label>부제</label>
                  <input name="headerSubtitle" value="<?=yt_h((string)($config['headerSubtitle'] ?? ''))?>" placeholder="비워 두면 표시하지 않음">
                </div>
              </div>
              <div class="field">
                <label>우측 상단 텍스트 (PC·모바일)</label>
                <textarea name="headerBadge" style="min-height:64px" placeholder="2026&#10;2학기"><?=yt_h((string)($config['headerBadge'] ?? ''))?></textarea>
                <div class="help">줄바꿈한 그대로 표시됩니다. 비워 두면 그룹 설정의 오른쪽 상자 문구를 사용합니다.</div>
              </div>
              <div class="field">
                <label>모바일 배열 (유튜브 링크)</label>
                <?php $gmc = (int)($config['mobileCols'] ?? 0); ?>
                <select name="mobileCols">
                  <option value="0" <?=$gmc === 0 ? 'selected' : ''?>>그룹 설정 따름 (<?=$groupsCfg['exhibit']['mobileCols']?>열)</option>
                  <option value="2" <?=$gmc === 2 ? 'selected' : ''?>>2열 · 썸네일 그리드</option>
                  <option value="1" <?=$gmc === 1 ? 'selected' : ''?>>1열 · 왼쪽 썸네일 + 오른쪽 글</option>
                </select>
              </div>
            </section>

            <section class="card">
              <h2>조회수</h2>
              <div class="views-box">
                <div><span>오늘</span><b><?= number_format((int)$curViews['today']) ?></b></div>
                <div><span>누적</span><b><?= number_format((int)$curViews['total']) ?></b></div>
              </div>
              <div class="help">같은 브라우저는 하루(한국 시간) 1회만 셉니다. 관리자 로그인 상태와 검색 로봇은 제외합니다.</div>

              <h2 style="margin-top:22px">소스 설정</h2>

              <div class="field">
                <label>소스 타입</label>
                <select name="sourceType" id="sourceType">
                  <?php foreach(['youtube'=>'유튜브 링크','site'=>'사이트 링크'] as $v=>$label): ?>
                    <option value="<?=$v?>" <?=$sourceType === $v ? 'selected' : ''?>><?=$label?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="setting-note source youtube">
                <b>유튜브 링크</b> · 썸네일 그리드로 표시되며, 썸네일을 클릭하면 레이어 플레이어로 재생됩니다.
              </div>
              <div class="setting-note source site">
                <b>사이트 링크</b> · 번호 / 제목 / 설명 3줄 박스로 표시하며, 박스 전체를 클릭하면 새 탭에서 열립니다. 박스 폭은 유튜브 썸네일과 같고 높이는 절반입니다.
              </div>
            </section>

            <section class="card full">
              <h2>링크 목록</h2>
              <div class="field">
                <label>URL | 제목 | 설명</label>
                <textarea name="manualList" id="manualList" style="min-height:220px"><?=yt_h($manualText)?></textarea>
                <div class="help source youtube">한 줄에 하나씩 입력합니다. 유튜브 링크(watch / youtu.be / shorts / live)만 표시됩니다. 러닝타임과 업로드 날짜는 저장할 때 자동으로 가져옵니다. 제목을 비워 두면 'YouTube Video'로 표시됩니다.</div>
                <div class="help source site">한 줄에 하나씩 입력합니다. http / https 주소를 모두 사용할 수 있습니다. 새 링크는 맨 위 줄에 추가하세요. 게시판처럼 맨 위 줄이 가장 큰 번호로 맨 앞에 표시됩니다. 제목을 비워 두면 도메인이 제목으로 표시됩니다.</div>
                <?php if($hiddenCount > 0): ?>
                  <div class="warn source youtube">유튜브 링크가 아닌 줄이 <?= (int)$hiddenCount ?>개 있습니다. 저장은 유지되지만 유튜브 링크 갤러리에서는 표시되지 않습니다. 사이트 링크 갤러리로 옮겨 주세요.</div>
                <?php endif; ?>
              </div>
            </section>

            <section class="card">
              <h2>레이아웃</h2>
              <div class="field"><label>Grid Column</label><input type="number" min="1" max="8" name="columns" value="<?=yt_h((string)($config['columns'] ?? 4))?>"></div>
              <div class="source youtube">
                <div class="field"><label>Grid Row / Page</label><input type="number" min="1" max="20" name="rows" value="<?=yt_h((string)($config['rows'] ?? 3))?>"></div>
              </div>
              <div class="source site">
                <div class="field"><label>페이지당 항목 수</label><input type="number" min="1" max="200" name="perPage" value="<?=yt_h((string)($config['perPage'] ?? 10))?>"></div>
              </div>
            </section>

            <section class="card">
              <h2>표시 설정</h2>
              <label class="check"><input type="checkbox" name="showTitle" <?=!empty($config['showTitle']) ? 'checked' : ''?>> 제목 표시</label>
              <label class="check"><input type="checkbox" name="showDescription" <?=!empty($config['showDescription']) ? 'checked' : ''?>> 설명 표시</label>
              <label class="check"><input type="checkbox" name="showPagination" <?=!empty($config['showPagination']) ? 'checked' : ''?>> 페이지네이션 표시</label>
              <label class="check source youtube"><input type="checkbox" name="showDuration" <?=$curShowDuration ? 'checked' : ''?>> 러닝타임 표시</label>
              <label class="check source youtube"><input type="checkbox" name="showUploaded" <?=$curShowUploaded ? 'checked' : ''?>> 업로드 시기 표시</label>
              <label class="check source youtube"><input type="checkbox" name="refreshVideoInfo"> 저장할 때 영상 정보 전부 다시 가져오기</label>
            </section>
          </div>

          <div class="actions">
            <a class="btn" target="_blank" rel="noopener noreferrer" href="../<?=yt_h($selectedFolder)?>/">목록 보기 ↗</a>
            <button class="btn primary" type="submit">서버 파일에 저장</button>
          </div>
          <?php if($gallerySaveFlash): ?>
            <div class="flash save-flash"><?=yt_h($gallerySaveFlash)?></div>
          <?php endif; ?>
        </form>

        <!-- 각 갤러리 페이지의 가장 아래에 삭제 영역 -->
        <section class="card danger-zone">
          <h2>갤러리 삭제</h2>
          <p>이 작업은 현재 갤러리 폴더의 index.php와 config.php를 삭제합니다. 복구가 필요하면 서버 백업을 먼저 만들어 주세요.</p>
          <form method="post" style="margin-top:14px">
            <input type="hidden" name="action" value="delete_gallery">
            <input type="hidden" name="folder" value="<?=yt_h($selectedFolder)?>">
            <div class="actions" style="margin-top:0">
              <button class="btn danger" type="submit" onclick="return confirm('이 갤러리 폴더를 삭제할까요?')">이 갤러리 삭제</button>
            </div>
          </form>
        </section>
      <?php endif; ?>
    <?php endif; ?>
  </main>
</div>

<div class="modal" id="createModal">
  <form class="modalbox" method="post">
    <input type="hidden" name="action" value="create_gallery">
    <h2>새 갤러리 만들기</h2>

    <div class="field">
      <label>서버 폴더명</label>
      <input name="folder" placeholder="gallery05" required>
      <div class="help">영문/숫자/-/_ 만 사용하세요. now, post, exhibit, blue는 쓸 수 없습니다.</div>
    </div>

    <div class="field">
      <label>갤러리 이름</label>
      <input name="name" placeholder="새 갤러리" required>
    </div>

    <div class="field">
      <label>소스 타입</label>
      <select name="sourceType">
        <option value="youtube">유튜브 링크</option>
        <option value="site">사이트 링크</option>
      </select>
    </div>

    <div class="field">
      <label>그룹</label>
      <select name="group" id="createGroup">
        <?php foreach(YT_GROUPS as $gk): ?>
          <option value="<?=$gk?>"><?=yt_h(yt_group_label($gk))?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field" id="createSectionField">
      <label>구역 (now)</label>
      <select name="section">
        <option value="class">수업용</option>
        <option value="common">수업 공용</option>
      </select>
    </div>

    <div class="field" id="createVisibilityField">
      <label>공개 설정</label>
      <select name="visibility">
        <option value="public">공개</option>
        <option value="private">비공개</option>
      </select>
    </div>

    <div class="actions">
      <button class="btn" type="button" id="closeCreate">취소</button>
      <button class="btn primary">생성</button>
    </div>
  </form>
</div>

<script>
const source = document.getElementById('sourceType');

const defaultDescriptions = <?= json_encode(yt_default_descriptions(), JSON_UNESCAPED_UNICODE) ?>;
const knownDefaultDescriptions = [
  ...Object.values(defaultDescriptions),
  ...<?= json_encode(yt_legacy_descriptions(), JSON_UNESCAPED_UNICODE) ?>
];
const placeholders = {
  youtube: 'https://youtu.be/VIDEO_ID | 영상 제목 | 설명\nhttps://www.youtube.com/shorts/VIDEO_ID | 쇼츠 제목 | 설명',
  site: 'https://example.com | 사이트 이름 | 설명\nhttps://example.com/article | 문서 제목 | 설명'
};

function syncSource(updateDescription = false){
  const value = source?.value || 'youtube';
  const manualList = document.getElementById('manualList');
  if(manualList) manualList.placeholder = placeholders[value] || '';
  document.querySelectorAll('.source').forEach(el => {
    el.style.display = el.classList.contains(value) ? 'block' : 'none';
  });

  if(updateDescription){
    const description = document.getElementById('galleryDescription');
    if(description && (description.value.trim() === '' || knownDefaultDescriptions.includes(description.value.trim()))){
      description.value = defaultDescriptions[value] || '';
    }
  }
}

source?.addEventListener('change', () => syncSource(true));
syncSource(false);

const groupSelect = document.getElementById('groupSelect');
function syncGroup(){
  const g = groupSelect?.value || 'now';
  document.querySelectorAll('.group-only').forEach(el => {
    el.style.display = el.classList.contains(g) ? 'block' : 'none';
  });
  document.querySelectorAll('.group-not').forEach(el => {
    el.style.display = el.classList.contains(g) ? 'none' : 'block';
  });
}
groupSelect?.addEventListener('change', syncGroup);
syncGroup();

const headerMode = document.getElementById('headerMode');
function syncHeaderMode(){
  document.querySelectorAll('.header-custom').forEach(el => {
    el.style.display = headerMode?.value === 'custom' ? 'block' : 'none';
  });
}
headerMode?.addEventListener('change', syncHeaderMode);
syncHeaderMode();

const createGroup = document.getElementById('createGroup');
function syncCreateGroup(){
  const g = createGroup?.value || 'now';
  const sec = document.getElementById('createSectionField');
  const vis = document.getElementById('createVisibilityField');
  if(sec) sec.style.display = g === 'now' ? 'block' : 'none';
  if(vis) vis.style.display = g === 'blue' ? 'none' : 'block';
}
createGroup?.addEventListener('change', syncCreateGroup);
syncCreateGroup();



const sidebarGalleryList = document.getElementById('sidebarGalleryList');
const sidebarGalleryOrderInput = document.getElementById('sidebarGalleryOrderInput');
const sidebarOrderForm = document.getElementById('sidebarOrderForm');
const sidebarOrderStatus = document.getElementById('sidebarOrderStatus');

let sidebarDraggedRow = null;
let sidebarSaveTimer = null;

function syncSidebarGalleryOrder(){
  if(!sidebarGalleryList || !sidebarGalleryOrderInput) return;
  const rows = [...sidebarGalleryList.querySelectorAll('.sidebar-sort-row')];
  sidebarGalleryOrderInput.value = rows.map(row => row.dataset.folder).join(',');
}

function clearSidebarDragState(){
  sidebarGalleryList?.querySelectorAll('.sidebar-sort-row').forEach(row => {
    row.classList.remove('dragging', 'drag-over');
  });
}

function setSidebarOrderStatus(message, state = ''){
  if(!sidebarOrderStatus) return;
  sidebarOrderStatus.textContent = message;
  sidebarOrderStatus.className = 'sidebar-order-status' + (state ? ' ' + state : '');
}

async function saveSidebarGalleryOrder(){
  if(!sidebarOrderForm || !sidebarGalleryOrderInput) return;

  syncSidebarGalleryOrder();
  setSidebarOrderStatus('순서 저장 중…', 'saving');

  try{
    const formData = new FormData(sidebarOrderForm);
    const response = await fetch(window.location.href, {
      method: 'POST',
      body: formData,
      headers: {'X-Requested-With': 'XMLHttpRequest'}
    });

    const data = await response.json();

    if(!response.ok || !data.ok){
      throw new Error(data.message || '저장 실패');
    }

    setSidebarOrderStatus('순서 저장됨', 'saved');
    clearTimeout(sidebarSaveTimer);
    sidebarSaveTimer = setTimeout(() => {
      setSidebarOrderStatus('');
    }, 1500);
  }catch(error){
    console.error(error);
    setSidebarOrderStatus('순서 저장 실패', 'error');
  }
}

sidebarGalleryList?.addEventListener('dragstart', event => {
  const row = event.target.closest('.sidebar-sort-row');
  if(!row) return;

  sidebarDraggedRow = row;
  row.classList.add('dragging');

  if(event.dataTransfer){
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', row.dataset.folder || '');
  }
});

sidebarGalleryList?.addEventListener('dragover', event => {
  if(!sidebarDraggedRow) return;

  event.preventDefault();

  const target = event.target.closest('.sidebar-sort-row');
  sidebarGalleryList.querySelectorAll('.sidebar-sort-row').forEach(row => {
    row.classList.remove('drag-over');
  });

  if(!target || target === sidebarDraggedRow) return;
  /* 같은 묶음(그룹·구역) 안에서만 순서 이동 */
  if(target.dataset.block !== sidebarDraggedRow.dataset.block) return;

  target.classList.add('drag-over');

  const rect = target.getBoundingClientRect();
  const after = event.clientY > rect.top + rect.height / 2;

  if(after){
    sidebarGalleryList.insertBefore(sidebarDraggedRow, target.nextSibling);
  }else{
    sidebarGalleryList.insertBefore(sidebarDraggedRow, target);
  }

  syncSidebarGalleryOrder();
});

sidebarGalleryList?.addEventListener('drop', event => {
  if(!sidebarDraggedRow) return;
  event.preventDefault();

  syncSidebarGalleryOrder();
  clearSidebarDragState();
  sidebarDraggedRow = null;
  saveSidebarGalleryOrder();
});

sidebarGalleryList?.addEventListener('dragend', () => {
  clearSidebarDragState();
  sidebarDraggedRow = null;
});

syncSidebarGalleryOrder();

const modal = document.getElementById('createModal');
document.getElementById('openCreate')?.addEventListener('click', () => modal.classList.add('open'));
document.getElementById('closeCreate')?.addEventListener('click', () => modal.classList.remove('open'));
modal?.addEventListener('click', e => {
  if(e.target === modal) modal.classList.remove('open');
});
</script>
</body>
</html>
