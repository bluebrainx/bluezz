<?php
// 게시글 상세 / 비밀글 인증
require __DIR__ . '/includes/functions.php';

$bid = (string)($_GET['board'] ?? '');
$board = get_board($bid);
if (!$board) show_message('존재하지 않는 게시판', '존재하지 않는 게시판입니다.');
$id = (int)($_GET['id'] ?? 0);
$post = get_post($bid, $id);
$list_url = url('index.php?board=' . $bid);
if (!$post) show_message('존재하지 않는 게시글', '존재하지 않는 게시글입니다.', $list_url, '목록으로');

$key = $bid . ':' . $id;
$error = '';

// 보관 게시판의 비밀글은 관리자만 열람 (비밀번호 입력 화면 없음)
if ($post['is_secret'] && !is_admin() && $board['status'] === 'archived') {
    show_message('비밀글', '보관된 게시판의 비밀글은 관리자만 열람할 수 있습니다.', $list_url, '목록으로');
}

// 관리자가 쓴 비밀글(비밀번호 없음)은 관리자만 열람
if ($post['is_secret'] && !is_admin() && ($post['password_hash'] ?? '') === '') {
    show_message('비밀글', '관리자만 열람할 수 있는 비밀글입니다.', $list_url, '목록으로');
}

if ($post['is_secret'] && !is_admin() && empty($_SESSION['view_ok'][$key])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_ok()) {
            $error = '페이지가 만료되었습니다. 다시 시도해 주세요.';
        } else {
            $r = post_guarded_update($bid, $id, (string)($_POST['post_pw'] ?? ''), false, null);
            if ($r['status'] === 'ok') {
                $_SESSION['view_ok'][$key] = true;       // 브라우저 세션 동안 열람 인증 유지
                redirect('view.php?board=' . $bid . '&id=' . $id);
            }
            $error = pw_result_message($r);
        }
    } elseif (($post['locked_until'] ?? 0) > time()) {
        $error = lock_message((int)$post['locked_until']);
    }
    $page_title = '비밀글';
    require __DIR__ . '/includes/header.php';
    ?>
    <section class="panel narrow">
      <div class="panel-head"><h2><?= icon_lock() ?> 비밀글입니다</h2></div>
      <p class="muted">비밀번호를 입력해 주세요.</p>
      <?php if ($error): ?><p class="err" role="alert"><?= e($error) ?></p><?php endif; ?>
      <form method="post" class="inline-form">
        <?= csrf_field() ?>
        <label class="sr" for="post_pw">비밀번호</label>
        <?= pw_input('post_pw', 'post_pw', ['autofocus' => true]) ?>
        <button class="btn primary" type="submit">확인</button>
        <a class="btn" href="<?= e($list_url) ?>">목록</a>
      </form>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

// 조회수: 같은 브라우저 세션에서 같은 글은 한 번만 증가 (새로고침으로 부풀려지는 것 방지)
if (empty($_SESSION['viewed'][$key])) {
    inc_view($bid, $id);
    $_SESSION['viewed'][$key] = 1;
    $post['view_count']++;
}

$page_title = $post['title'];
require __DIR__ . '/includes/header.php';
$can_edit = can_edit_post($board, $post);
$can_delete = can_delete_post($board, $post);
?>
<section class="panel">
  <article class="post">
    <header class="post-head">
      <h2>
        <?php if ($post['is_notice']): ?><span class="badge">공지</span> <?php endif; ?>
        <?php if ($post['is_secret']): ?><?= icon_lock() ?> <?php endif; ?>
        <?= e($post['title']) ?>
      </h2>
      <p class="meta">
        <span>작성자 <?= e($post['author']) ?></span>
        <span><?= e(fmt_date($post['created_at'])) ?></span>
        <span>조회 <?= (int)$post['view_count'] ?></span>
      </p>
    </header>
    <div class="post-body"><?= render_content($post['content']) ?></div>
  </article>
  <div class="actions">
    <a class="btn" href="<?= e($list_url) ?>">목록</a>
    <span class="grow"></span>
    <?php if ($can_edit): ?><a class="btn" href="<?= e(url('edit.php?board=' . $bid . '&id=' . $id)) ?>">수정</a><?php endif; ?>
    <?php if ($can_delete): ?><a class="btn danger" href="<?= e(url('delete.php?board=' . $bid . '&id=' . $id)) ?>">삭제</a><?php endif; ?>
  </div>
  <?php if ($board['status'] !== 'active'): ?><p class="notice-bar">보관된 게시판입니다. 열람만 가능합니다.</p><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
