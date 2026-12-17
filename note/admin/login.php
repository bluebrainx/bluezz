<?php
// 관리자 로그인 (관리자 1명, 비밀번호만 사용. 3회 실패 시 10분 잠금)
require __DIR__ . '/../includes/functions.php';
if (is_admin()) redirect('admin/index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = '페이지가 만료되었습니다. 다시 시도해 주세요.';
    } else {
        $r = admin_login_attempt((string)($_POST['admin_pw'] ?? ''));
        if ($r['status'] === 'ok') {
            session_regenerate_id(true);            // 세션 고정 공격 방지
            $_SESSION['is_admin'] = true;
            redirect('admin/index.php');
        }
        $error = match ($r['status']) {
            'wrong'  => '비밀번호가 올바르지 않습니다. (남은 시도 횟수 ' . (int)$r['remaining'] . '회)',
            'locked' => admin_lock_message((int)$r['until']),
            default  => '현재 접속자가 많아 처리하지 못했습니다. 잠시 후 다시 시도해 주세요.',
        };
    }
}
$page_title = '관리자 로그인';
require __DIR__ . '/../includes/header.php';
?>
<section class="panel narrow">
  <div class="panel-head"><h2>관리자 로그인</h2></div>
  <?php if ($error): ?><p class="err" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post" class="inline-form">
    <?= csrf_field() ?>
    <label class="sr" for="admin_pw">관리자 비밀번호</label>
    <input id="admin_pw" name="admin_pw" type="password" autocomplete="current-password" required autofocus>
    <button class="btn primary" type="submit">로그인</button>
  </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
