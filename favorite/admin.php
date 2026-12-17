<?php
require_once __DIR__ . '/lib.php';
kfav_session_start(true);

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

if (empty($_SESSION['kfav_csrf'])) $_SESSION['kfav_csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['kfav_csrf'];

function check_csrf() {
    if (!hash_equals($_SESSION['kfav_csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('요청이 만료되었습니다. 페이지를 새로고침한 뒤 다시 시도하세요.');
    }
}
function go($url = 'admin.php', $flash = '') {
    if ($flash !== '') $_SESSION['kfav_flash'] = $flash;
    header('Location: ' . $url);
    exit;
}

// 북마클릿으로 넘어온 "현재 페이지 추가" 값 (로그인 후에도 유지)
$prefill = array_filter([
    'add_url'   => (string)($_GET['add_url'] ?? ''),
    'add_title' => (string)($_GET['add_title'] ?? ''),
], 'strlen');
$selfUrl = 'admin.php' . ($prefill ? '?' . http_build_query($prefill) : '');

$act     = (string)($_POST['act'] ?? '');
$hasPass = is_file(KFAV_PASS_FILE);
$err = '';
$msg = '';

/* ---------- 로그아웃 (이 브라우저) ---------- */
if (isset($_GET['logout'])) {
    kfav_revoke_token(false);
    $_SESSION = [];
    session_destroy();
    go();
}

/* ---------- 최초 비밀번호 설정 ---------- */
if (!$hasPass && $act === 'setup') {
    check_csrf();
    $p = (string)($_POST['pass'] ?? '');
    if (mb_strlen($p) < 6)                 $err = '비밀번호는 6자 이상으로 정하세요.';
    elseif ($p !== ($_POST['pass2'] ?? '')) $err = '두 비밀번호가 다릅니다.';
    else {
        kfav_ensure_dirs();
        if (file_put_contents(KFAV_PASS_FILE, password_hash($p, PASSWORD_DEFAULT), LOCK_EX) === false) {
            $err = 'data 폴더에 쓸 수 없습니다. FTP에서 data, icons 폴더 권한을 707로 바꿔 주세요.';
        } else {
            kfav_login(!empty($_POST['remember']));
            go($selfUrl);
        }
    }
}

/* ---------- 로그인 ---------- */
if ($hasPass && $act === 'login') {
    check_csrf();
    if (password_verify((string)($_POST['pass'] ?? ''), trim((string)file_get_contents(KFAV_PASS_FILE)))) {
        kfav_login(!empty($_POST['remember']));
        go($selfUrl);
    }
    sleep(1);
    $err = '비밀번호가 맞지 않습니다.';
}

$auth = !empty($_SESSION['kfav_auth']);
if (!$auth && $hasPass && kfav_token_valid()) {     // "이 브라우저 기억"으로 자동 로그인
    session_regenerate_id(true);
    $_SESSION['kfav_auth'] = $auth = true;
}

/* ---------- 관리 작업 ---------- */
if ($auth && $act !== '' && !in_array($act, ['setup', 'login'], true)) {
    check_csrf();
    $data = kfav_load();
    $folderIds = [];
    foreach ($data['items'] as $it) if ($it['type'] === 'folder') $folderIds[$it['id']] = $it;

    switch ($act) {

    case 'reorder':
        $ids = json_decode((string)($_POST['ids'] ?? '[]'), true);
        $map = [];
        foreach ($data['items'] as $it) $map[$it['id']] = $it;
        $new = [];
        foreach ((array)$ids as $id) {
            if (is_string($id) && isset($map[$id])) { $new[] = $map[$id]; unset($map[$id]); }
        }
        $data['items'] = array_merge($new, array_values($map));
        header('Content-Type: application/json');
        echo json_encode(['ok' => (bool)kfav_save($data)]);
        exit;

    case 'save':
        $id  = (string)($_POST['id'] ?? '');
        $idx = -1;
        foreach ($data['items'] as $i => $it) if ($it['id'] === $id) $idx = $i;
        $isNew = $idx < 0;
        $item  = $isNew
            ? kfav_norm_item(['type' => ($_POST['type'] ?? '') === 'folder' ? 'folder' : 'link'])
            : $data['items'][$idx];
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 100);
        $url   = trim((string)($_POST['url'] ?? ''));

        if ($item['type'] === 'folder' && $title === '') { $err = '폴더 이름을 입력하세요.'; break; }
        if ($item['type'] === 'link' && !kfav_valid_url($url)) { $err = '주소는 http:// 또는 https:// 로 시작해야 합니다.'; break; }

        $oldParent   = $item['parent'];
        $hostChanged = !$isNew && $item['type'] === 'link'
                       && parse_url($item['url'], PHP_URL_HOST) !== parse_url($url, PHP_URL_HOST);

        $item['title']     = $title;
        $item['url']       = $item['type'] === 'link' ? $url : '';
        $item['private']   = ($_POST['visibility'] ?? '') === 'private';
        $item['icon_only'] = !empty($_POST['icon_only']);
        $item['hidden']    = !empty($_POST['hidden']);
        $parent            = (string)($_POST['parent'] ?? '');
        $item['parent']    = ($item['type'] === 'link' && isset($folderIds[$parent])) ? $parent : '';

        $upload = $_FILES['icon_file'] ?? null;
        if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
            $name = kfav_save_upload($upload, $item['id']);
            if (!$name) { $err = '아이콘은 png·jpg·gif·webp·ico 파일, 512KB 이하만 올릴 수 있습니다.'; break; }
            kfav_delete_icon($item['icon']);
            $item['icon'] = $name;
        } elseif (!empty($_POST['remove_icon'])) {
            kfav_delete_icon($item['icon']);
            $item['icon'] = '';
        } elseif ($item['type'] === 'link' && ($item['icon'] === '' || $hostChanged || !empty($_POST['refetch']))) {
            $name = kfav_fetch_icon($url, $item['id']);
            if ($name) {
                if ($item['icon'] !== $name) kfav_delete_icon($item['icon']);
                $item['icon'] = $name;
            }
        }

        if ($isNew) {
            $data['items'][] = $item;
        } elseif ($oldParent !== $item['parent']) {          // 위치를 옮기면 그 폴더(또는 바)의 맨 끝으로
            array_splice($data['items'], $idx, 1);
            $data['items'][] = $item;
        } else {
            $data['items'][$idx] = $item;
        }
        if (!kfav_save($data)) { $err = 'data 폴더에 쓸 수 없습니다. 폴더 권한을 확인하세요.'; break; }

        $label = $item['title'] ?: $item['url'];
        $note  = ($item['type'] === 'link' && $item['icon'] === '') ? ' · 파비콘을 찾지 못해 글자 아이콘으로 표시합니다' : '';
        go('admin.php', ($isNew ? '추가했습니다: ' : '수정했습니다: ') . $label . $note);

    case 'delete':
        $id = (string)($_POST['id'] ?? '');
        foreach ($data['items'] as $i => $it) {
            if ($it['id'] !== $id) continue;
            kfav_delete_icon($it['icon']);
            $kids = [];
            if ($it['type'] === 'folder') {             // 폴더를 지우면 안의 링크는 그 자리로 꺼냄
                foreach ($data['items'] as $j => $c) if ($c['parent'] === $id) { $c['parent'] = ''; $kids[$j] = $c; }
            }
            $rest = [];
            foreach ($data['items'] as $j => $c) {
                if ($j === $i) { foreach ($kids as $k) $rest[] = $k; continue; }
                if (!isset($kids[$j])) $rest[] = $c;
            }
            $data['items'] = $rest;
            kfav_save($data);
            go('admin.php', '삭제했습니다: ' . ($it['title'] ?: $it['url'])
                . ($kids ? ' · 안에 있던 링크 ' . count($kids) . '개는 바로 꺼냈습니다' : ''));
        }
        go();

    case 'settings':
        $size = (int)($_POST['icon_size'] ?? 16);
        $data['settings'] = [
            'icon_size'      => in_array($size, [16, 20, 24, 32], true) ? $size : 16,
            'show_titles'    => !empty($_POST['show_titles']),
            'sticky'         => !empty($_POST['sticky']),
            'align'          => in_array($_POST['align'] ?? '', ['left', 'center', 'right'], true) ? $_POST['align'] : 'left',
            'theme'          => in_array($_POST['theme'] ?? '', ['auto', 'light', 'dark'], true) ? $_POST['theme'] : 'auto',
            'compact_mobile' => !empty($_POST['compact_mobile']),
        ];
        kfav_save($data);
        go('admin.php', '표시 설정을 저장했습니다.');

    case 'password':
        $p = (string)($_POST['new_pass'] ?? '');
        if (!password_verify((string)($_POST['old_pass'] ?? ''), trim((string)file_get_contents(KFAV_PASS_FILE)))) {
            $err = '현재 비밀번호가 맞지 않습니다.'; break;
        }
        if (mb_strlen($p) < 6) { $err = '새 비밀번호는 6자 이상으로 정하세요.'; break; }
        file_put_contents(KFAV_PASS_FILE, password_hash($p, PASSWORD_DEFAULT), LOCK_EX);
        kfav_revoke_token(true);
        kfav_issue_token();
        go('admin.php', '비밀번호를 바꿨습니다. 다른 기기는 다시 로그인해야 합니다.');

    case 'logout_all':
        kfav_revoke_token(true);
        $_SESSION = [];
        session_destroy();
        go();
    }
}

if (isset($_SESSION['kfav_flash'])) { $msg = $_SESSION['kfav_flash']; unset($_SESSION['kfav_flash']); }

$data  = kfav_load();
$st    = $data['settings'];
$items = $data['items'];
$top = []; $kids = [];
foreach ($items as $it) {
    if ($it['parent'] === '') $top[] = $it; else $kids[$it['parent']][] = $it;
}
$folders = array_filter($items, function ($it) { return $it['type'] === 'folder'; });

$pv      = ($_GET['pv'] ?? '') === 'public' ? 'public' : 'owner';
$siteUrl = (kfav_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
$bookmarklet = "javascript:void(window.open('" . $siteUrl . KFAV_BASE_URL . "/admin.php?add_url='+encodeURIComponent(location.href)+'&add_title='+encodeURIComponent(document.title)))";
$snippet = '<script src="' . KFAV_BASE_URL . '/favbar.js" defer></script>';

function kfav_hue($s) {
    $h = 0;
    foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $c) $h = ($h * 31 + mb_ord($c)) % 360;
    return $h;
}

function row($it, $kids, $csrf) {
    $isFolder = $it['type'] === 'folder';
    $host  = preg_replace('/^www\./', '', (string)parse_url($it['url'], PHP_URL_HOST));
    $label = $it['title'] !== '' ? $it['title'] : ($host ?: '?');
    ?>
    <li draggable="true" class="<?= $isFolder ? 'folder' : '' ?>"
        data-id="<?= h($it['id']) ?>" data-type="<?= h($it['type']) ?>"
        data-url="<?= h($it['url']) ?>" data-title="<?= h($it['title']) ?>"
        data-parent="<?= h($it['parent']) ?>" data-private="<?= $it['private'] ? 1 : 0 ?>"
        data-icon-only="<?= $it['icon_only'] ? 1 : 0 ?>" data-hidden="<?= $it['hidden'] ? 1 : 0 ?>"
        data-has-icon="<?= $it['icon'] ? 1 : 0 ?>">
      <div class="r">
        <span class="grip" title="끌어서 순서 바꾸기">⠿</span>
        <?php if ($it['icon']): ?>
          <img class="ico" src="icons/<?= h(rawurlencode($it['icon'])) ?>" alt="">
        <?php elseif ($isFolder): ?>
          <svg class="ico fold" viewBox="0 0 16 16" aria-hidden="true"><path d="M1.75 3.5c0-.7.56-1.25 1.25-1.25h3.2c.33 0 .65.13.88.37l1.17 1.13h4.75c.69 0 1.25.56 1.25 1.25v7c0 .69-.56 1.25-1.25 1.25H3c-.69 0-1.25-.56-1.25-1.25z"/></svg>
        <?php else: ?>
          <span class="ico ph" style="background:hsl(<?= kfav_hue($label) ?>,50%,46%)"><?= h(mb_strtoupper(mb_substr($label, 0, 1))) ?></span>
        <?php endif; ?>
        <span class="info">
          <b><?= h($label) ?>
            <?php if ($it['private']): ?><span class="tag pv">비공개</span><?php endif; ?>
            <?php if ($it['hidden']): ?><span class="tag">숨김</span><?php endif; ?>
            <?php if (!$isFolder && ($it['icon_only'] || $it['title'] === '')): ?><span class="tag">아이콘만</span><?php endif; ?>
          </b>
          <small><?= $isFolder ? '폴더 · 링크 ' . count($kids[$it['id']] ?? []) . '개' : h($it['url']) ?></small>
        </span>
        <span class="row-btns">
          <button type="button" class="edit">수정</button>
          <form method="post" onsubmit="return confirm(<?= h(json_encode($isFolder ? '폴더를 삭제할까요? 안의 링크는 지워지지 않고 바로 꺼내집니다.' : '이 링크를 삭제할까요?')) ?>)">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="act" value="delete">
            <input type="hidden" name="id" value="<?= h($it['id']) ?>">
            <button class="danger">삭제</button>
          </form>
        </span>
      </div>
      <?php if ($isFolder): ?>
        <ul class="sub" data-parent="<?= h($it['id']) ?>">
          <?php foreach ($kids[$it['id']] ?? [] as $c) row($c, $kids, $csrf); ?>
          <?php if (empty($kids[$it['id']])): ?><li class="empty-sub">비어 있습니다. 링크를 추가할 때 위치를 이 폴더로 고르세요.</li><?php endif; ?>
        </ul>
      <?php endif; ?>
    </li>
    <?php
}
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>즐겨찾기 관리</title>
<style>
:root{
  --ink:#1c2230; --sub:#5d6678; --line:#dfe3ea; --paper:#ffffff; --ground:#eef1f5;
  --blue:#1a5fd0; --blue-soft:#e7eefc; --red:#c0392b; --ok:#1e7d4f; --pv:#c65d00; --pv-soft:#fdf0e3;
  color-scheme:light;
}
@media (prefers-color-scheme:dark){
  :root{--ink:#e7eaf0;--sub:#9aa3b4;--line:#323946;--paper:#1b1f27;--ground:#13161c;
        --blue:#8ab4f8;--blue-soft:#1f2a40;--red:#ff8a7a;--ok:#6fd3a0;--pv:#fcad70;--pv-soft:#3a2a1c;color-scheme:dark}
}
*{box-sizing:border-box}
[hidden]{display:none!important}
body{margin:0;background:var(--ground);color:var(--ink);
     font:15px/1.55 "Pretendard","Apple SD Gothic Neo","Malgun Gothic",system-ui,sans-serif}
.wrap{max-width:860px;margin:0 auto;padding:24px 18px 80px}
h1{font-size:22px;margin:0 0 2px;letter-spacing:-.01em}
h2{font-size:16px;margin:0 0 14px}
.top{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px;flex-wrap:wrap}
.top a{color:var(--sub);font-size:14px}
.pvtabs{display:flex;gap:4px;font-size:14px}
.pvtabs a{padding:4px 12px;border-radius:999px;text-decoration:none;color:var(--sub);border:1px solid var(--line)}
.pvtabs a.on{background:var(--ink);color:var(--paper);border-color:var(--ink)}
section{background:var(--paper);border:1px solid var(--line);border-radius:12px;padding:20px;margin-bottom:16px}
label{display:block;font-size:13px;color:var(--sub);margin:0 0 4px}
input[type=text],input[type=url],input[type=password],select{
  width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;
  background:var(--paper);color:var(--ink);font:inherit}
input:focus,select:focus,button:focus-visible{outline:2px solid var(--blue);outline-offset:1px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
@media (max-width:640px){.grid{grid-template-columns:1fr}}
.field{margin-top:12px}
.seg{display:inline-flex;border:1px solid var(--line);border-radius:8px;overflow:hidden}
.seg label{margin:0;padding:7px 14px;cursor:pointer;color:var(--ink);font-size:14px;display:flex;gap:6px;align-items:center}
.seg label+label{border-left:1px solid var(--line)}
.seg input{margin:0}
.checks{display:flex;flex-wrap:wrap;gap:6px 18px;margin:14px 0}
.checks label{display:flex;align-items:center;gap:6px;color:var(--ink);font-size:14px;margin:0}
.btns{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}
button{font:inherit;padding:8px 16px;border-radius:8px;border:1px solid var(--line);
       background:var(--paper);color:var(--ink);cursor:pointer}
button.main{background:var(--blue);border-color:var(--blue);color:#fff}
@media (prefers-color-scheme:dark){button.main{color:#10151f}}
button.danger{color:var(--red)}
.note{padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:14px}
.note.ok{background:var(--blue-soft);color:var(--ok)}
.note.err{background:rgba(192,57,43,.1);color:var(--red)}
ul.list,ul.sub{list-style:none;margin:0;padding:0}
ul.sub{margin:0 0 6px 34px;border-left:2px solid var(--line);padding-left:10px}
.list li .r{display:flex;align-items:center;gap:12px;padding:9px 4px}
.list>li{border-top:1px solid var(--line)}
.list>li:first-child{border-top:0}
.list li.dragging{opacity:.4}
.list li.over>.r{box-shadow:inset 0 2px 0 var(--blue)}
.empty-sub{color:var(--sub);font-size:13px;padding:6px 4px}
.grip{cursor:grab;color:var(--sub);font-size:18px;user-select:none;padding:0 4px;touch-action:none}
.ico{width:20px;height:20px;border-radius:4px;object-fit:contain;flex:none}
.fold{fill:var(--sub)}
.ph{display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:12px}
.info{flex:1;min-width:0}
.info b{display:block;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.info small{display:block;color:var(--sub);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.tag{font-size:12px;color:var(--sub);border:1px solid var(--line);border-radius:5px;padding:1px 6px;margin-left:6px;font-weight:400}
.tag.pv{color:var(--pv);border-color:transparent;background:var(--pv-soft)}
.row-btns{display:flex;gap:6px;flex:none}
.row-btns button{padding:5px 10px;font-size:13px}
.empty{color:var(--sub);margin:0}
pre{background:var(--ground);border:1px solid var(--line);border-radius:8px;padding:12px;
    overflow-x:auto;font-size:13px;margin:6px 0 4px;white-space:pre}
.hint{color:var(--sub);font-size:13px;margin:4px 0 0}
.howto h3{font-size:14px;margin:18px 0 4px}
.howto h3:first-of-type{margin-top:0}
.bm{display:inline-block;padding:7px 14px;border:1px dashed var(--blue);border-radius:8px;color:var(--blue);text-decoration:none}
.login{max-width:380px;margin:12vh auto}
#editTitle{display:flex;justify-content:space-between;align-items:center}
</style>
</head>
<body>
<?php if (!$auth): ?>
<div class="wrap">
  <section class="login">
    <h1>즐겨찾기 관리</h1>
    <?php if ($err): ?><div class="note err" style="margin-top:12px"><?= h($err) ?></div><?php endif; ?>
    <form method="post" action="<?= h($selfUrl) ?>" style="margin-top:16px">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <?php if (!$hasPass): ?>
        <p class="hint" style="margin-bottom:14px">처음 사용합니다. 관리자 비밀번호를 정하세요.</p>
        <input type="hidden" name="act" value="setup">
        <label for="p1">비밀번호 (6자 이상)</label>
        <input id="p1" type="password" name="pass" required autofocus>
        <label for="p2" class="field">비밀번호 확인</label>
        <input id="p2" type="password" name="pass2" required>
      <?php else: ?>
        <input type="hidden" name="act" value="login">
        <label for="p1">비밀번호</label>
        <input id="p1" type="password" name="pass" required autofocus>
      <?php endif; ?>
      <div class="checks"><label><input type="checkbox" name="remember" checked> 이 브라우저 기억 (비공개 링크가 계속 보임)</label></div>
      <button class="main"><?= $hasPass ? '로그인' : '비밀번호 정하고 시작' ?></button>
    </form>
  </section>
</div>
<?php else: ?>
<div id="kfav-bar"></div>
<script src="favbar.js?v=<?= @filemtime(__DIR__ . '/favbar.js') ?>" <?= $pv === 'public' ? 'data-view="public"' : '' ?> defer></script>

<div class="wrap">
  <div class="top">
    <div>
      <h1>즐겨찾기 관리</h1>
      <div class="pvtabs" style="margin-top:8px">
        <a href="admin.php" class="<?= $pv === 'owner' ? 'on' : '' ?>">내가 보는 바</a>
        <a href="admin.php?pv=public" class="<?= $pv === 'public' ? 'on' : '' ?>">방문자가 보는 바</a>
      </div>
    </div>
    <span><a href="?logout=1">로그아웃</a></span>
  </div>

  <?php if ($msg): ?><div class="note ok"><?= h($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="note err"><?= h($err) ?></div><?php endif; ?>

  <!-- 추가 / 수정 -->
  <section id="editor">
    <h2 id="editTitle"><span id="editLabel">추가</span>
      <button type="button" id="cancelEdit" hidden>수정 취소</button></h2>
    <form method="post" enctype="multipart/form-data" id="editForm">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="act" value="save">
      <input type="hidden" name="id" id="f_id" value="">

      <div id="typeRow" class="seg" role="radiogroup" aria-label="종류">
        <label><input type="radio" name="type" value="link" checked> 링크</label>
        <label><input type="radio" name="type" value="folder"> 폴더</label>
      </div>

      <div class="grid field">
        <div id="urlField">
          <label for="f_url">주소</label>
          <input type="url" name="url" id="f_url" placeholder="https://"
                 value="<?= h($_POST['url'] ?? ($prefill['add_url'] ?? '')) ?>">
        </div>
        <div>
          <label for="f_title" id="titleLabel">제목 (비워 두면 아이콘만 표시)</label>
          <input type="text" name="title" id="f_title" maxlength="100"
                 value="<?= h($_POST['title'] ?? ($prefill['add_title'] ?? '')) ?>">
        </div>
        <div id="parentField">
          <label for="f_parent">위치</label>
          <select name="parent" id="f_parent">
            <option value="">바에 바로 놓기</option>
            <?php foreach ($folders as $f): ?>
              <option value="<?= h($f['id']) ?>">📁 <?= h($f['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label>공개 범위</label>
          <div class="seg">
            <label><input type="radio" name="visibility" value="public" checked> 공개 (모든 방문자)</label>
            <label><input type="radio" name="visibility" value="private"> 비공개 (나만)</label>
          </div>
        </div>
      </div>

      <div class="checks">
        <label><input type="checkbox" name="icon_only" id="f_icon_only"> 바에서 아이콘만 표시</label>
        <label><input type="checkbox" name="hidden" id="f_hidden"> 숨기기 (관리 목록에만 보관)</label>
        <label id="refetchWrap" hidden><input type="checkbox" name="refetch" id="f_refetch"> 파비콘 다시 받기</label>
        <label id="removeWrap" hidden><input type="checkbox" name="remove_icon" id="f_remove"> 올린 아이콘 지우기</label>
      </div>
      <label for="f_file">아이콘 직접 올리기 (선택 · png, jpg, gif, webp, ico · 정사각형 32px 이상 권장)</label>
      <input type="file" name="icon_file" id="f_file" accept=".png,.jpg,.jpeg,.gif,.webp,.ico,image/*">
      <p class="hint" id="iconHint">링크는 올리지 않으면 사이트의 파비콘을 자동으로 받아옵니다.</p>
      <div class="btns"><button class="main" id="saveBtn">추가하기</button></div>
    </form>
  </section>

  <!-- 목록 -->
  <section>
    <h2>내 즐겨찾기 <span class="tag"><?= count($items) ?>개</span></h2>
    <?php if (!$items): ?>
      <p class="empty">아직 아무것도 없습니다. 위에서 첫 링크나 폴더를 추가하세요.</p>
    <?php else: ?>
      <p class="hint" style="margin:-6px 0 10px">⠿ 를 끌어 같은 단계 안에서 순서를 바꿉니다. 다른 폴더로 옮길 때는 수정에서 위치를 바꾸세요.</p>
      <ul class="list" id="list" data-parent="">
        <?php foreach ($top as $it) row($it, $kids, $csrf); ?>
      </ul>
    <?php endif; ?>
  </section>

  <!-- 설정 -->
  <section>
    <h2>표시 설정</h2>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="act" value="settings">
      <div class="grid">
        <div>
          <label for="s_size">아이콘 크기</label>
          <select name="icon_size" id="s_size">
            <?php foreach ([16 => '16px (크롬 즐겨찾기와 같음)', 20 => '20px', 24 => '24px', 32 => '32px'] as $v => $t): ?>
              <option value="<?= $v ?>" <?= (int)$st['icon_size'] === $v ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="s_align">정렬</label>
          <select name="align" id="s_align">
            <?php foreach (['left' => '왼쪽', 'center' => '가운데', 'right' => '오른쪽'] as $v => $t): ?>
              <option value="<?= $v ?>" <?= $st['align'] === $v ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="s_theme">색상</label>
          <select name="theme" id="s_theme">
            <?php foreach (['auto' => '기기 설정 따라가기', 'light' => '밝게', 'dark' => '어둡게'] as $v => $t): ?>
              <option value="<?= $v ?>" <?= $st['theme'] === $v ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="checks">
        <label><input type="checkbox" name="show_titles" <?= $st['show_titles'] ? 'checked' : '' ?>> 제목 표시</label>
        <label><input type="checkbox" name="compact_mobile" <?= $st['compact_mobile'] ? 'checked' : '' ?>> 휴대폰에서는 아이콘만</label>
        <label><input type="checkbox" name="sticky" <?= $st['sticky'] ? 'checked' : '' ?>> 스크롤해도 상단에 고정</label>
      </div>
      <button class="main">설정 저장</button>
    </form>
  </section>

  <!-- 사용법 -->
  <section class="howto">
    <h2>사이트에 넣는 방법</h2>
    <h3>일반 HTML 페이지</h3>
    <p class="hint">각 파일의 &lt;/body&gt; 바로 앞에 붙여 넣으세요. 어느 폴더에 있는 파일이든 같은 줄입니다.</p>
    <pre><?= h($snippet) ?></pre>
    <h3>워드프레스</h3>
    <p class="hint">받은 압축 파일의 <b>wordpress/kfav-favbar.php</b> 를 FTP로 <b>wp-content/mu-plugins/</b> 폴더에 올리세요 (폴더가 없으면 만듭니다). 올리는 즉시 모든 페이지에 적용됩니다.</p>
    <h3>현재 페이지 바로 추가</h3>
    <p style="margin:6px 0"><a class="bm" href="<?= h($bookmarklet) ?>" onclick="alert('이 버튼을 브라우저 북마크바로 끌어다 놓으세요.');return false;">＋ 즐겨찾기에 추가</a></p>
    <p class="hint">브라우저 북마크바로 끌어다 두면, 어떤 사이트에서든 누르는 순간 주소와 제목이 채워진 이 화면이 열립니다.</p>
  </section>

  <!-- 보안 -->
  <section>
    <h2>비밀번호와 로그인 기기</h2>
    <form method="post" class="grid">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="act" value="password">
      <div><label for="op">현재 비밀번호</label><input id="op" type="password" name="old_pass" required></div>
      <div><label for="np">새 비밀번호</label><input id="np" type="password" name="new_pass" required></div>
      <div><button>비밀번호 바꾸기</button></div>
    </form>
    <form method="post" style="margin-top:18px" onsubmit="return confirm('기억된 모든 브라우저에서 로그아웃할까요?')">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="act" value="logout_all">
      <button class="danger">모든 기기에서 로그아웃</button>
      <p class="hint">학교 공용 PC 등에서 "이 브라우저 기억"을 켜 두었을 때 사용하세요. 그 기기에서 비공개 링크가 사라집니다.</p>
    </form>
  </section>
</div>

<script>
(function () {
  var csrf = <?= json_encode($csrf) ?>;
  var $ = function (id) { return document.getElementById(id); };
  var form = $('editForm');

  /* 링크 / 폴더 전환 */
  function applyType(type) {
    var folder = type === 'folder';
    $('urlField').hidden = folder;
    $('parentField').hidden = folder;
    $('f_url').required = !folder;
    $('f_title').required = folder;
    $('titleLabel').textContent = folder ? '폴더 이름' : '제목 (비워 두면 아이콘만 표시)';
    $('iconHint').textContent = folder ? '올리지 않으면 기본 폴더 아이콘을 씁니다.' : '링크는 올리지 않으면 사이트의 파비콘을 자동으로 받아옵니다.';
  }
  form.querySelectorAll('input[name=type]').forEach(function (r) {
    r.addEventListener('change', function () { applyType(r.value); });
  });
  applyType('link');

  function setRadio(name, value) {
    form.querySelectorAll('input[name=' + name + ']').forEach(function (r) { r.checked = r.value === value; });
  }

  function resetForm() {
    form.reset();
    $('f_id').value = '';
    $('typeRow').hidden = false;
    applyType('link');
    $('editLabel').textContent = '추가'; $('saveBtn').textContent = '추가하기';
    $('cancelEdit').hidden = true; $('refetchWrap').hidden = true; $('removeWrap').hidden = true;
  }
  $('cancelEdit').addEventListener('click', resetForm);

  document.querySelectorAll('#list .edit').forEach(function (b) {
    b.addEventListener('click', function () {
      var d = b.closest('li').dataset;
      var folder = d.type === 'folder';
      setRadio('type', d.type);
      $('typeRow').hidden = true;
      applyType(d.type);
      $('f_id').value = d.id;
      $('f_url').value = d.url;
      $('f_title').value = d.title;
      $('f_parent').value = d.parent;
      setRadio('visibility', d.private === '1' ? 'private' : 'public');
      $('f_icon_only').checked = d.iconOnly === '1';
      $('f_hidden').checked = d.hidden === '1';
      $('f_refetch').checked = false; $('f_remove').checked = false; $('f_file').value = '';
      $('refetchWrap').hidden = folder;
      $('removeWrap').hidden = d.hasIcon !== '1';
      $('editLabel').textContent = folder ? '폴더 수정' : '링크 수정';
      $('saveBtn').textContent = '수정 저장';
      $('cancelEdit').hidden = false;
      $('editor').scrollIntoView({ behavior: 'smooth', block: 'start' });
      $('f_title').focus({ preventScroll: true });
    });
  });

  /* 끌어서 순서 바꾸기 (같은 단계 안에서만) */
  var list = $('list');
  if (!list) return;
  var dragEl = null;

  function rowOf(target) {
    var li = target && target.closest ? target.closest('li[data-id]') : null;
    return li && dragEl && li !== dragEl && li.parentNode === dragEl.parentNode ? li : null;
  }
  function clearOver() { list.querySelectorAll('.over').forEach(function (x) { x.classList.remove('over'); }); }
  function saveOrder() {
    var ids = [].map.call(list.querySelectorAll('li[data-id]'), function (li) { return li.dataset.id; });
    var fd = new FormData();
    fd.append('act', 'reorder'); fd.append('csrf', csrf); fd.append('ids', JSON.stringify(ids));
    fetch('admin.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j.ok) location.reload(); else alert('순서를 저장하지 못했습니다.'); })
      .catch(function () { alert('순서를 저장하지 못했습니다.'); });
  }

  list.addEventListener('dragstart', function (e) {
    dragEl = e.target.closest('li[data-id]');
    if (!dragEl) return;
    e.stopPropagation();
    dragEl.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', dragEl.dataset.id);
  });
  list.addEventListener('dragover', function (e) {
    e.preventDefault();
    clearOver();
    var li = rowOf(e.target);
    if (li) li.classList.add('over');
  });
  list.addEventListener('drop', function (e) {
    e.preventDefault();
    var li = rowOf(e.target);
    if (li) li.parentNode.insertBefore(dragEl, li);
  });
  list.addEventListener('dragend', function () {
    clearOver();
    if (dragEl) { dragEl.classList.remove('dragging'); dragEl = null; saveOrder(); }
  });

  /* 휴대폰: ⠿ 를 누른 채 위아래로 밀기 */
  var touchEl = null;
  list.addEventListener('touchstart', function (e) {
    if (!e.target.classList.contains('grip')) return;
    touchEl = dragEl = e.target.closest('li[data-id]');
    touchEl.classList.add('dragging');
  }, { passive: true });
  list.addEventListener('touchmove', function (e) {
    if (!touchEl) return;
    e.preventDefault();
    var t = e.touches[0];
    var li = rowOf(document.elementFromPoint(t.clientX, t.clientY));
    if (li) {
      var r = li.getBoundingClientRect();
      li.parentNode.insertBefore(touchEl, t.clientY < r.top + r.height / 2 ? li : li.nextSibling);
    }
  }, { passive: false });
  list.addEventListener('touchend', function () {
    if (!touchEl) return;
    touchEl.classList.remove('dragging'); touchEl = dragEl = null; saveOrder();
  });
})();
</script>
<?php endif; ?>
</body>
</html>
