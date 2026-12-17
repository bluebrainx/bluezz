<?php
// 삭제: 비밀번호 확인(관리자는 확인 버튼만) 후 완전 삭제
require __DIR__ . '/includes/functions.php';

$bid = (string)($_GET['board'] ?? $_POST['board'] ?? '');
$board = get_board($bid);
if (!$board) show_message('존재하지 않는 게시판', '존재하지 않는 게시판입니다.');
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$post = get_post($bid, $id);
$list_url = url('index.php?board=' . $bid);
$view_url = url('view.php?board=' . $bid . '&id=' . $id);
if (!$post) show_message('존재하지 않는 게시글', '존재하지 않는 게시글입니다.', $list_url, '목록으로');

if ($board['status'] !== 'active' && !is_admin()) show_message('삭제 불가', '보관된 게시판에서는 작성·수정·삭제할 수 없습니다.', $list_url, '목록으로');
if (!can_delete_post($board, $post)) show_message('삭제 불가', '이 글은 관리자만 삭제할 수 있습니다.', $view_url, '글로 돌아가기');

$needs_pw = !is_admin() && $board['type'] === 'general';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = '페이지가 만료되었습니다. 다시 시도해 주세요.';
    } elseif ($needs_pw && trim((string)($_POST['post_pw'] ?? '')) === '') {
        $error = '삭제하려면 비밀번호를 입력해 주세요.';
    } else {
        $r = post_guarded_update($bid, $id, (string)($_POST['post_pw'] ?? ''), is_admin(), fn(array &$p) => 'delete');
        if ($r['status'] === 'ok') {
            unset($_SESSION['view_ok'][$bid . ':' . $id], $_SESSION['viewed'][$bid . ':' . $id]);
            flash_set('삭제되었습니다.');
            redirect('index.php?board=' . $bid);
        }
        $error = pw_result_message($r);
    }
} elseif ($needs_pw && ($post['locked_until'] ?? 0) > time()) {
    $error = lock_message((int)$post['locked_until']);
}

$page_title = '글 삭제';
require __DIR__ . '/includes/header.php';
?>
<section class="panel narrow">
  <div class="panel-head"><h2>게시글 삭제</h2></div>
  <?php if (!$post['is_secret'] || is_admin()): ?><p><strong><?= e($post['title']) ?></strong></p><?php endif; ?>
  <p class="muted">삭제한 글은 복구할 수 없습니다.</p>
  <?php if ($error): ?><p class="err" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post" class="inline-form">
    <?= csrf_field() ?>
    <input type="hidden" name="board" value="<?= e($bid) ?>">
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <?php if ($needs_pw): ?>
      <label class="sr" for="post_pw">비밀번호</label>
      <?= pw_input('post_pw', 'post_pw', ['autofocus' => true]) ?>
    <?php endif; ?>
    <button class="btn danger" type="submit">삭제</button>
    <a class="btn" href="<?= e($view_url) ?>">취소</a>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
