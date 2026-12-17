<?php
// 수정 (B 방식: 수정 화면은 자유 진입, 저장할 때 비밀번호 확인. 관리자는 비밀번호 없이 저장)
require __DIR__ . '/includes/functions.php';

$bid = (string)($_GET['board'] ?? $_POST['board'] ?? '');
$board = get_board($bid);
if (!$board) show_message('존재하지 않는 게시판', '존재하지 않는 게시판입니다.');
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$post = get_post($bid, $id);
$list_url = url('index.php?board=' . $bid);
$view_url = url('view.php?board=' . $bid . '&id=' . $id);
if (!$post) show_message('존재하지 않는 게시글', '존재하지 않는 게시글입니다.', $list_url, '목록으로');

if ($board['status'] !== 'active') show_message('수정 불가', '보관된 게시판에서는 작성·수정·삭제할 수 없습니다.', $list_url, '목록으로');
if (!can_edit_post($board, $post)) show_message('수정 불가', '이 글은 관리자만 수정할 수 있습니다.', $view_url, '글로 돌아가기');

$key = $bid . ':' . $id;
// 비밀글은 열람 인증을 마친 경우에만 수정 화면 진입 (미인증이면 비밀번호 입력 화면으로)
if ($post['is_secret'] && !is_admin() && empty($_SESSION['view_ok'][$key])) redirect('view.php?board=' . $bid . '&id=' . $id);

$is_notice_board = $board['type'] === 'notice';
$needs_pw = !is_admin() && !$is_notice_board;
$v = ['title' => $post['title'], 'content' => $post['content'], 'secret' => $post['is_secret'] ? '1' : '', 'notice' => $post['is_notice'] ? '1' : ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['title']   = trim((string)($_POST['title'] ?? ''));
    $v['content'] = str_replace(["\r\n", "\r"], "\n", (string)($_POST['content'] ?? ''));
    $v['secret']  = !empty($_POST['is_secret']) && !$is_notice_board ? '1' : '';
    $v['notice']  = !empty($_POST['is_notice']) && is_admin() ? '1' : '';
    $pw = (string)($_POST['post_pw'] ?? '');

    if (!csrf_ok()) $errors[] = '페이지가 만료되었습니다. 입력하신 내용은 유지되어 있으니 다시 저장해 주세요.';
    if ($v['title'] === '' || mb_strlen($v['title']) > $config['title_max']) $errors[] = "제목을 {$config['title_max']}자 이내로 입력해 주세요.";
    if (trim($v['content']) === '' || mb_strlen($v['content']) > $config['content_max']) $errors[] = "내용을 " . number_format($config['content_max']) . "자 이내로 입력해 주세요.";
    if ($v['secret'] && $v['notice']) $errors[] = '공지와 비밀글은 함께 설정할 수 없습니다.';
    if ($needs_pw && $pw === '') $errors[] = '저장하려면 비밀번호를 입력해 주세요.';

    if (!$errors) {
        $admin = is_admin();
        $r = post_guarded_update($bid, $id, $pw, $admin, function (array &$p) use ($v, $admin) {
            $p['title'] = $v['title'];
            $p['content'] = $v['content'];
            $p['is_secret'] = $v['secret'] ? 1 : 0;
            if ($admin) $p['is_notice'] = $v['notice'] ? 1 : 0;
            $p['updated_at'] = date('Y-m-d H:i:s');
        });
        if ($r['status'] === 'ok') {
            if ($v['secret']) $_SESSION['view_ok'][$key] = true;
            flash_set('수정되었습니다.');
            redirect('view.php?board=' . $bid . '&id=' . $id);
        }
        $errors[] = pw_result_message($r);       // 틀려도 입력한 내용은 아래 폼에 그대로 유지됨
    }
} elseif ($needs_pw && ($post['locked_until'] ?? 0) > time()) {
    $errors[] = lock_message((int)$post['locked_until']);
}

$page_title = '글 수정';
require __DIR__ . '/includes/header.php';
?>
<section class="panel">
  <div class="panel-head"><h2><?= e($board['name']) ?></h2></div>

  <?php if ($errors): ?>
    <div class="err-box" role="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <form method="post" class="write-form" id="writeForm" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="board" value="<?= e($bid) ?>">
    <input type="hidden" name="id" value="<?= (int)$id ?>">

    <div class="row"><span class="lbl">작성자</span><div class="static"><?= e($post['author']) ?></div></div>

    <?php if (!$is_notice_board || is_admin()): ?>
    <div class="row">
      <span class="lbl">옵션</span>
      <div class="checks">
        <?php if (!$is_notice_board): ?>
          <label><input type="checkbox" name="is_secret" id="is_secret" value="1"<?= $v['secret'] ? ' checked' : '' ?>> 비밀글</label>
        <?php endif; ?>
        <?php if (is_admin()): ?>
          <label><input type="checkbox" name="is_notice" id="is_notice" value="1"<?= $v['notice'] ? ' checked' : '' ?>> 공지</label>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <div class="row">
      <label for="title">제목 <b>*</b></label>
      <input id="title" name="title" type="text" maxlength="<?= (int)$config['title_max'] ?>" value="<?= e($v['title']) ?>" required>
    </div>

    <div class="row">
      <label for="content">내용 <b>*</b></label>
      <div>
        <div class="toolbar" role="toolbar" aria-label="서식">
          <button type="button" data-open="**" data-close="**" title="굵게"><b>굵게</b></button>
          <button type="button" data-open="[big]" data-close="[/big]" title="크게">크게</button>
          <button type="button" data-open="[small]" data-close="[/small]" title="작게"><small>작게</small></button>
        </div>
        <textarea id="content" name="content" rows="12" maxlength="<?= (int)$config['content_max'] ?>" required><?= e($v['content']) ?></textarea>
      </div>
    </div>

    <?php if ($needs_pw): ?>
    <div class="row">
      <label for="post_pw">비밀번호 <b>*</b></label>
      <div>
        <?= pw_input('post_pw', 'post_pw', ['max' => (int)$config['pw_max']]) ?>
        <p class="hint">글을 쓸 때 입력한 비밀번호를 입력하면 저장됩니다.</p>
      </div>
    </div>
    <?php endif; ?>

    <div class="actions">
      <a class="btn" href="<?= e($view_url) ?>">취소</a>
      <span class="grow"></span>
      <button class="btn primary" type="submit" id="submitBtn">저장</button>
    </div>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
