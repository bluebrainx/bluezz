<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__) . '/includes/functions.php';

$rootDir = dirname(__DIR__);
$credentialsFile = __DIR__ . '/credentials.php';
$credentials = is_file($credentialsFile) ? include $credentialsFile : [];
if (!is_array($credentials)) $credentials = [];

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

$page = (string)($_GET['page'] ?? 'gallery');
if (!in_array($page, ['gallery','settings'], true)) $page = 'gallery';

$galleries = yt_list_galleries($rootDir);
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

    $next = [
        'id' => trim((string)($_POST['id'] ?? $folder)) ?: $folder,
        'name' => trim((string)($_POST['name'] ?? '')) ?: 'YouTube Gallery',
        'description' => trim((string)($_POST['description'] ?? '')),
        'sourceType' => in_array($_POST['sourceType'] ?? '', ['manual','channel','playlist'], true) ? $_POST['sourceType'] : 'manual',
        'apiKey' => trim((string)($_POST['apiKey'] ?? '')),
        'channel' => trim((string)($_POST['channel'] ?? '')),
        'playlistId' => trim((string)($_POST['playlistId'] ?? '')),
        'manualVideos' => yt_parse_manual_text((string)($_POST['manualList'] ?? '')),
        'videoForm' => in_array($_POST['videoForm'] ?? '', ['all','long','shorts'], true) ? $_POST['videoForm'] : 'all',
        'sort' => in_array($_POST['sort'] ?? '', ['latest','oldest','title'], true) ? $_POST['sort'] : 'latest',
        'limit' => max(1, min(200, (int)($_POST['limit'] ?? 30))),
        'columns' => max(1, min(8, (int)($_POST['columns'] ?? 4))),
        'rows' => max(1, min(20, (int)($_POST['rows'] ?? 3))),
        'showTitle' => isset($_POST['showTitle']),
        'showDescription' => isset($_POST['showDescription']),
        'showPagination' => isset($_POST['showPagination']),
    ];

    admin_flash(
        yt_write_config($path, $next)
            ? '갤러리 설정을 서버 파일에 저장했습니다.'
            : '설정 저장 실패: 서버 쓰기 권한을 확인하세요.'
    );
    admin_redirect('./?page=gallery&gallery=' . rawurlencode($folder));
}

/* ------------------------------------------
   POST: CREATE GALLERY
------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_gallery') {
    $folder = trim((string)($_POST['folder'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $source = in_array($_POST['sourceType'] ?? '', ['manual','channel','playlist'], true)
        ? $_POST['sourceType']
        : 'manual';

    if (!admin_folder_ok($folder) || $name === '') {
        admin_flash('폴더명과 갤러리 이름을 확인하세요.');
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
        'description' => '',
        'sourceType' => $source,
        'apiKey' => '',
        'channel' => '',
        'playlistId' => '',
        'manualVideos' => [],
        'videoForm' => 'all',
        'sort' => 'latest',
        'limit' => 30,
        'columns' => 4,
        'rows' => 3,
        'showTitle' => true,
        'showDescription' => true,
        'showPagination' => true,
    ]);

    admin_flash('새 갤러리를 생성했습니다.');
    admin_redirect('./?page=gallery&gallery=' . rawurlencode($folder));
}

/* ------------------------------------------
   POST: DELETE GALLERY
------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_gallery') {
    $folder = trim((string)($_POST['folder'] ?? ''));

    if (admin_folder_ok($folder)) {
        $dir = $rootDir . '/' . $folder;
        @unlink($dir . '/config.php');
        @unlink($dir . '/index.php');
        @rmdir($dir);
    }

    admin_flash('갤러리를 삭제했습니다.');
    admin_redirect('./?page=gallery');
}

/* ------------------------------------------
   POST: ADMIN ACCOUNT
------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $username = trim((string)($_POST['username'] ?? 'admin')) ?: 'admin';
    $pw = (string)($_POST['newPassword'] ?? '');
    $confirm = (string)($_POST['confirmPassword'] ?? '');

    if (mb_strlen($pw) < 6) {
        admin_flash('새 PASSWORD는 6자 이상이어야 합니다.');
        admin_redirect('./?page=settings');
    }

    if (!hash_equals($pw, $confirm)) {
        admin_flash('새 PASSWORD 확인 값이 일치하지 않습니다.');
        admin_redirect('./?page=settings');
    }

    $php = "<?php\nreturn [\n"
        . "    'username' => " . var_export($username, true) . ",\n"
        . "    'password_sha256' => " . var_export(hash('sha256', $pw), true) . ",\n"
        . "];\n";

    $ok = file_put_contents($credentialsFile, $php, LOCK_EX) !== false;
    if ($ok) {
        $credentials = ['username'=>$username, 'password_sha256'=>hash('sha256', $pw)];
        admin_flash('관리자 ID / PASSWORD를 변경했습니다.');
    } else {
        admin_flash('관리자 계정 파일 저장에 실패했습니다.');
    }

    admin_redirect('./?page=settings');
}

/* ------------------------------------------
   LOAD CURRENT GALLERY
------------------------------------------ */
$galleries = yt_list_galleries($rootDir);

if ($selectedFolder === '' && $galleries) {
    $selectedFolder = $galleries[0]['folder'];
}

$configPath = $selectedFolder ? $rootDir . '/' . $selectedFolder . '/config.php' : '';
$config = ($configPath && is_file($configPath)) ? include $configPath : [];
if (!is_array($config)) $config = [];

$testMessage = '';
if (isset($_GET['test']) && $selectedFolder && $config) {
    try {
        $testVideos = yt_load_videos(array_merge($config, ['limit'=>5,'videoForm'=>'all']));
        $testMessage = '연결 정상 · ' . count($testVideos) . '개 영상 확인';
        if ($testVideos) {
            $testMessage .= ' · ' . implode(' / ', array_slice(array_column($testVideos, 'title'), 0, 3));
        }
    } catch (Throwable $e) {
        $testMessage = '연결 오류 · ' . $e->getMessage();
    }
}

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
.test{margin-bottom:15px;padding:11px 13px;border:1px solid #bfdbfe;background:#eff6ff;color:#1d4ed8;border-radius:10px;font-size:11px;line-height:1.5}
.danger-zone{margin-top:24px;border:1px solid #fecaca;background:#fffafa}
.danger-zone h2{color:#991b1b}
.danger-zone p{font-size:11px;color:#7f1d1d;line-height:1.55;margin:0}
.setting-note{padding:13px;border-radius:11px;background:#f7f8fa;color:var(--muted);font-size:11px;line-height:1.6}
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
    <a class="brand" href="../">
      <span class="icon">▶</span>
      <span>YouTube Gallery Admin</span>
    </a>

    <nav class="main-nav">
      <a class="nav-item <?=$page==='gallery'?'active':''?>" href="?page=gallery<?= $selectedFolder ? '&gallery='.rawurlencode($selectedFolder) : '' ?>">▣ &nbsp;갤러리 관리</a>
      <a class="nav-item <?=$page==='settings'?'active':''?>" href="?page=settings">⚙ &nbsp;설정</a>
    </nav>

    <?php if($page === 'gallery'): ?>
      <div class="list-title">Galleries</div>
      <div class="list">
        <?php foreach($galleries as $g): ?>
          <div class="gallery-row">
            <a class="item <?=$g['folder']===$selectedFolder?'active':''?>" href="?page=gallery&gallery=<?=yt_h($g['folder'])?>">
              <div class="item-name"><?=yt_h($g['name'])?></div>
              <div class="item-meta"><?=yt_h(strtoupper($g['sourceType']))?> · <?=yt_h($g['folder'])?></div>
            </a>
            <a class="view" target="_blank" rel="noopener noreferrer" href="../<?=yt_h($g['folder'])?>/">목록 보기 ↗</a>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="spacer"></div>
      <button class="sidebtn" type="button" id="openCreate">＋ 새 갤러리</button>
    <?php else: ?>
      <div class="spacer"></div>
    <?php endif; ?>

    <a class="logout" href="../">사용자 메인</a>
    <a class="logout" href="?logout=1">로그아웃</a>
  </aside>

  <main class="main">
    <?php if($flash): ?><div class="flash"><?=yt_h($flash)?></div><?php endif; ?>

    <?php if($page === 'settings'): ?>
      <div class="top">
        <div>
          <h1>설정</h1>
          <div class="sub">관리자 계정과 관리자 페이지 접근 정보를 관리합니다.</div>
        </div>
      </div>

      <div class="grid">
        <section class="card">
          <h2>관리자 계정</h2>
          <form method="post">
            <input type="hidden" name="action" value="change_password">

            <div class="field">
              <label>Admin ID</label>
              <input name="username" value="<?=yt_h((string)($credentials['username'] ?? 'admin'))?>" autocomplete="username">
            </div>

            <div class="field">
              <label>새 PASSWORD</label>
              <input type="password" name="newPassword" placeholder="6자 이상" autocomplete="new-password">
            </div>

            <div class="field">
              <label>새 PASSWORD 확인</label>
              <input type="password" name="confirmPassword" placeholder="한 번 더 입력" autocomplete="new-password">
            </div>

            <div class="actions">
              <button class="btn primary" type="submit">ID / PASSWORD 변경</button>
            </div>
          </form>
        </section>

        <section class="card">
          <h2>접속 안내</h2>
          <div class="setting-note">
            관리자 계정은 <b>admin/credentials.php</b>에 저장됩니다.<br><br>
            계정을 변경하면 다음 로그인부터 새 ID / PASSWORD를 사용합니다.<br>
            현재 로그인 세션은 로그아웃 전까지 유지됩니다.
          </div>
        </section>
      </div>

    <?php else: ?>
      <div class="top">
        <div>
          <h1>갤러리 관리</h1>
          <div class="sub">각 폴더의 config.php를 직접 저장하여 갤러리별 설정을 독립적으로 관리합니다.</div>
        </div>
      </div>

      <?php if($testMessage): ?><div class="test"><?=yt_h($testMessage)?></div><?php endif; ?>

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
                <textarea name="description" style="min-height:90px"><?=yt_h((string)($config['description'] ?? ''))?></textarea>
              </div>

              <div class="field">
                <label>Video Form</label>
                <select name="videoForm">
                  <?php foreach(['all'=>'전체','long'=>'롱폼','shorts'=>'Shorts'] as $v=>$label): ?>
                    <option value="<?=$v?>" <?=($config['videoForm'] ?? 'all') === $v ? 'selected' : ''?>><?=$label?></option>
                  <?php endforeach; ?>
                </select>
                <div class="help">사용자 페이지는 이 설정을 기본 표시 포맷으로 사용합니다. Shorts는 API duration 3분 이하를 기준으로 분류합니다.</div>
              </div>
            </section>

            <section class="card">
              <h2>소스 설정</h2>

              <div class="field">
                <label>소스 타입</label>
                <select name="sourceType" id="sourceType">
                  <?php foreach(['manual'=>'Manual','channel'=>'Channel','playlist'=>'Playlist'] as $v=>$label): ?>
                    <option value="<?=$v?>" <?=($config['sourceType'] ?? 'manual') === $v ? 'selected' : ''?>><?=$label?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="field">
                <label>YouTube API Key</label>
                <input type="password" name="apiKey" value="<?=yt_h((string)($config['apiKey'] ?? ''))?>" placeholder="Manual은 없어도 사용 가능">
                <div class="help">현재 갤러리 폴더의 config.php에만 저장됩니다.</div>
              </div>

              <div class="field source channel">
                <label>Channel ID / @Handle / URL / 이름</label>
                <input name="channel" value="<?=yt_h((string)($config['channel'] ?? ''))?>" placeholder="UC... 또는 @handle">
              </div>

              <div class="field source playlist">
                <label>Playlist ID 또는 URL</label>
                <input name="playlistId" value="<?=yt_h((string)($config['playlistId'] ?? ''))?>" placeholder="PL... 또는 YouTube Playlist URL">
              </div>

              <div class="field">
                <label>최대 불러오기</label>
                <input type="number" min="1" max="200" name="limit" value="<?=yt_h((string)($config['limit'] ?? 30))?>">
              </div>

              <div class="field">
                <label>정렬</label>
                <select name="sort">
                  <?php foreach(['latest'=>'최신순','oldest'=>'오래된순','title'=>'제목순'] as $v=>$label): ?>
                    <option value="<?=$v?>" <?=($config['sort'] ?? 'latest') === $v ? 'selected' : ''?>><?=$label?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <a class="btn" href="?page=gallery&gallery=<?=yt_h($selectedFolder)?>&test=1">소스 연결 테스트</a>
            </section>

            <section class="card full source manual">
              <h2>Manual 영상</h2>
              <div class="field">
                <label>YouTube 링크 | 제목 | 설명</label>
                <textarea name="manualList" placeholder="https://youtu.be/VIDEO_ID | 제목 | 설명&#10;https://youtube.com/shorts/VIDEO_ID | 제목 | 설명"><?=yt_h($manualText)?></textarea>
                <div class="help">한 줄에 하나씩 입력합니다. Manual은 API Key 없이도 썸네일과 레이어 재생이 가능합니다.</div>
              </div>
            </section>

            <section class="card">
              <h2>레이아웃</h2>
              <div class="field"><label>Grid Column</label><input type="number" min="1" max="8" name="columns" value="<?=yt_h((string)($config['columns'] ?? 4))?>"></div>
              <div class="field"><label>Grid Row / Page</label><input type="number" min="1" max="20" name="rows" value="<?=yt_h((string)($config['rows'] ?? 3))?>"></div>
            </section>

            <section class="card">
              <h2>표시 설정</h2>
              <label class="check"><input type="checkbox" name="showTitle" <?=!empty($config['showTitle']) ? 'checked' : ''?>> 영상 제목 표시</label>
              <label class="check"><input type="checkbox" name="showDescription" <?=!empty($config['showDescription']) ? 'checked' : ''?>> 설명 표시</label>
              <label class="check"><input type="checkbox" name="showPagination" <?=!empty($config['showPagination']) ? 'checked' : ''?>> 페이지네이션 표시</label>
            </section>
          </div>

          <div class="actions">
            <a class="btn" target="_blank" rel="noopener noreferrer" href="../<?=yt_h($selectedFolder)?>/">목록 보기 ↗</a>
            <button class="btn primary" type="submit">서버 파일에 저장</button>
          </div>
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
      <div class="help">영문/숫자/-/_ 만 사용하세요.</div>
    </div>

    <div class="field">
      <label>갤러리 이름</label>
      <input name="name" placeholder="새 갤러리" required>
    </div>

    <div class="field">
      <label>소스 타입</label>
      <select name="sourceType">
        <option value="manual">Manual</option>
        <option value="channel">Channel</option>
        <option value="playlist">Playlist</option>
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

function syncSource(){
  const value = source?.value || 'manual';
  document.querySelectorAll('.source').forEach(el => {
    el.style.display = el.classList.contains(value) ? 'block' : 'none';
  });
}

source?.addEventListener('change', syncSource);
syncSource();

const modal = document.getElementById('createModal');
document.getElementById('openCreate')?.addEventListener('click', () => modal.classList.add('open'));
document.getElementById('closeCreate')?.addEventListener('click', () => modal.classList.remove('open'));
modal?.addEventListener('click', e => {
  if(e.target === modal) modal.classList.remove('open');
});
</script>
</body>
</html>
