<?php
// 설치 마법사: 처음 한 번만 실행합니다. 설치가 끝나면 이 파일은 자동으로 삭제됩니다.
define('BOARD_SETUP', true);
require __DIR__ . '/includes/functions.php';

if (is_file(ROOT . '/config.local.php')) {
    show_message('이미 설치되었습니다', "설치가 이미 끝난 상태입니다. 보안을 위해 FTP에서 setup.php 파일을 삭제해 주세요.", url('/'), '처음으로');
}

$errors = [];
$done = false;
$removed = false;
$data_dir = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pw1 = (string)($_POST['admin_pw'] ?? '');
    $pw2 = (string)($_POST['admin_pw2'] ?? '');
    $aname = trim((string)($_POST['admin_name'] ?? ''));
    if ($aname === '' || mb_strlen($aname) > $config['author_max']) $errors[] = "관리자 표시명을 {$config['author_max']}자 이내로 입력해 주세요.";
    if (!csrf_ok()) $errors[] = '페이지가 만료되었습니다. 다시 시도해 주세요.';
    if (mb_strlen($pw1) < 8) $errors[] = '관리자 비밀번호는 8자 이상으로 입력해 주세요.';
    if ($pw1 !== $pw2) $errors[] = '비밀번호 확인이 일치하지 않습니다.';
    if (!is_writable(ROOT)) $errors[] = '설치 폴더에 쓰기 권한이 없습니다. FTP 프로그램에서 이 폴더의 권한을 707(또는 755)로 바꿔 주세요.';

    if (!$errors) {
        $data_dir = 'data_' . bin2hex(random_bytes(6));
        $abs = ROOT . '/' . $data_dir;
        if (!@mkdir($abs, 0755) && !is_dir($abs)) {
            $errors[] = '데이터 폴더를 만들지 못했습니다. 설치 폴더 권한을 확인해 주세요.';
        } else {
            @chmod($abs, 0755);
            file_put_contents($abs . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n");
            file_put_contents($abs . '/index.html', '');
            $config['data_dir'] = $data_dir;       // 저장 함수가 새 폴더를 쓰도록

            $boards = [
                'notice' => ['id' => 'notice', 'name' => '공지사항',          'type' => 'notice',  'status' => 'active',   'per_page' => 10, 'tone' => 'blue', 'show_author' => 0, 'show_date' => 0, 'created_at' => date('Y-m-d H:i:s')],
                '2026-2' => ['id' => '2026-2', 'name' => '2026-2학기 AI 수업', 'type' => 'general', 'status' => 'active',   'per_page' => 10, 'tone' => 'blue', 'show_author' => 1, 'show_date' => 1, 'created_at' => date('Y-m-d H:i:s')],
                '2026-1' => ['id' => '2026-1', 'name' => '2026-1학기 AI 수업', 'type' => 'general', 'status' => 'archived', 'per_page' => 10, 'tone' => 'blue', 'show_author' => 1, 'show_date' => 1, 'created_at' => date('Y-m-d H:i:s')],
            ];
            $ok = store_write('boards', ['boards' => $boards]);
            $ok = $ok && store_write('settings', ['admin_name' => $aname]);
            $ok = $ok && store_write('admin_lock', ['fail' => 0, 'until' => 0]);
            foreach (array_keys($boards) as $bid) {
                $ok = $ok && store_write('posts_' . $bid, ['next_id' => 1, 'posts' => []]);
                $ok = $ok && store_write('views_' . $bid, ['v' => []]);
            }
            if (!empty($_POST['sample'])) {   // 보관 게시판 예시 글 (비밀글 비밀번호: 1234)
                $h = password_hash('1234', PASSWORD_DEFAULT);
                $now = date('Y-m-d H:i:s');
                $ok = $ok && store_write('posts_2026-1', ['next_id' => 3, 'posts' => [
                    ['id' => 1, 'title' => '1학기 수업 자료', 'content' => '보관된 게시판의 예시 글입니다. 열람만 가능합니다.', 'author' => '홍길동', 'password_hash' => $h, 'is_secret' => 0, 'is_notice' => 0, 'is_admin' => 0, 'created_at' => $now, 'updated_at' => $now, 'fail_count' => 0, 'locked_until' => 0],
                    ['id' => 2, 'title' => '비밀 질문입니다', 'content' => '보관 게시판의 비밀글은 관리자만 볼 수 있습니다.', 'author' => '김철수', 'password_hash' => $h, 'is_secret' => 1, 'is_notice' => 0, 'is_admin' => 0, 'created_at' => $now, 'updated_at' => $now, 'fail_count' => 0, 'locked_until' => 0],
                ]]);
            }
            $local = "<?php\n// 설치 시 자동 생성된 파일입니다. 직접 열어도 아무것도 출력되지 않습니다.\nreturn " . var_export([
                'admin_hash'   => password_hash($pw1, PASSWORD_DEFAULT),
                'data_dir'     => $data_dir,
                'installed_at' => date('Y-m-d H:i:s'),
            ], true) . ";\n";
            if (!$ok || file_put_contents(ROOT . '/config.local.php', $local, LOCK_EX) === false) {
                $errors[] = '설치 파일을 저장하지 못했습니다. 폴더 권한을 확인한 뒤 다시 시도해 주세요.';
            } else {
                $done = true;
                $removed = @unlink(__FILE__);       // 설치 마법사 자동 삭제
            }
        }
    }
}

$page_title = '설치';
require __DIR__ . '/includes/header.php';
?>
<section class="panel narrow">
  <div class="panel-head"><h2>간편 게시판 설치</h2></div>
<?php if ($done): ?>
  <p class="notice-bar ok">설치가 완료되었습니다.</p>
  <ul>
    <li>데이터 폴더: <code><?= e($data_dir) ?></code> (FTP로 백업할 때 이 폴더를 받으세요)</li>
    <li>setup.php: <?= $removed ? '자동으로 삭제되었습니다.' : '자동 삭제에 실패했습니다. <strong>FTP에서 setup.php를 직접 삭제해 주세요.</strong>' ?></li>
  </ul>
  <p><a class="btn primary" href="<?= e(url('admin/login.php')) ?>">관리자 로그인</a> <a class="btn" href="<?= e(url('index.php')) ?>">게시판 보기</a></p>
<?php else: ?>
  <?php if ($errors): ?><div class="err-box" role="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" class="write-form">
    <?= csrf_field() ?>
    <div class="row"><label for="admin_pw">관리자 비밀번호 <b>*</b></label>
      <div><input id="admin_pw" name="admin_pw" type="password" autocomplete="new-password" required><p class="hint">8자 이상. 잊으면 복구할 수 없으니 기억해 두세요.</p></div></div>
    <div class="row"><label for="admin_pw2">비밀번호 확인 <b>*</b></label>
      <div><input id="admin_pw2" name="admin_pw2" type="password" autocomplete="new-password" required></div></div>
    <div class="row"><label for="admin_name">관리자 표시명 <b>*</b></label>
      <div><input id="admin_name" name="admin_name" type="text" maxlength="20" value="<?= e($_POST['admin_name'] ?? 'BLUE') ?>" required><p class="hint">관리자가 글을 쓸 때 작성자명으로 자동 사용됩니다. 나중에 관리자 설정에서 바꿀 수 있습니다.</p></div></div>
    <div class="row"><span class="lbl">예시 게시판</span>
      <div class="checks"><label><input type="checkbox" name="sample" value="1" checked> 예시 게시판 3개(공지사항·2026-2학기·2026-1학기 보관 게시판)를 만들고, 보관 게시판에 예시 글 2개 넣기</label>
      <p class="hint">게시판 생성 화면은 3단계에서 추가됩니다. 지금은 예시 게시판으로 동작을 확인하세요.</p></div></div>
    <div class="actions"><span class="grow"></span><button class="btn primary" type="submit">설치</button></div>
  </form>
<?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
