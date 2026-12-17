<?php
// 글쓰기
require __DIR__ . '/includes/functions.php';

$bid = (string)($_GET['board'] ?? $_POST['board'] ?? '');
$board = get_board($bid);
if (!$board) show_message('존재하지 않는 게시판', '존재하지 않는 게시판입니다.');
$list_url = url('index.php?board=' . $bid);
if ($board['status'] !== 'active') show_message('작성 불가', '보관된 게시판에서는 작성·수정·삭제할 수 없습니다.', $list_url, '목록으로');
if ($board['type'] === 'notice' && !is_admin()) show_message('작성 불가', '이 게시판은 관리자만 작성할 수 있습니다.', $list_url, '목록으로');

$is_notice_board = $board['type'] === 'notice';
$needs_pw = !$is_notice_board && !is_admin();    // 관리자는 비밀번호 없이 작성 (수정·삭제는 관리자 권한)
$v = ['author' => '', 'title' => '', 'content' => '', 'secret' => '', 'notice' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['wts'][$bid] = time();       // 글쓰기 화면을 연 시각 (서버가 기억 → 너무 빠른 등록 차단)
} else {
    // 관리자는 작성자를 입력하지 않고 관리자 설정의 표시명을 사용 (화면에서 보낸 값은 무시)
    $v['author']  = is_admin() ? admin_name() : trim((string)($_POST['author'] ?? ''));
    $v['title']   = trim((string)($_POST['title'] ?? ''));
    $v['content'] = str_replace(["\r\n", "\r"], "\n", (string)($_POST['content'] ?? ''));
    $v['secret']  = !empty($_POST['is_secret']) && !$is_notice_board ? '1' : '';
    $v['notice']  = !empty($_POST['is_notice']) && is_admin() ? '1' : '';
    $pw = (string)($_POST['post_pw'] ?? '');

    if (!csrf_ok()) $errors[] = '페이지가 만료되었습니다. 입력하신 내용은 유지되어 있으니 다시 등록해 주세요.';
    if (!empty($_POST['website'])) $errors[] = '등록할 수 없습니다.';                                  // 허니팟
    if (time() - (int)($_SESSION['wts'][$bid] ?? time()) < $config['min_write_secs']) $errors[] = '너무 빠르게 등록되었습니다. 잠시 후 다시 시도해 주세요.';

    if ($v['author'] === '' || mb_strlen($v['author']) > $config['author_max']) $errors[] = "작성자명을 {$config['author_max']}자 이내로 입력해 주세요.";
    elseif (!is_admin() && is_reserved_name($v['author'])) $errors[] = '사용할 수 없는 작성자명입니다.';
    if ($needs_pw && !preg_match('/^[A-Za-z0-9]{' . $config['pw_min'] . ',' . $config['pw_max'] . '}$/', $pw))
        $errors[] = "비밀번호는 숫자·영문 {$config['pw_min']}~{$config['pw_max']}자로 입력해 주세요.";
    if ($v['title'] === '' || mb_strlen($v['title']) > $config['title_max']) $errors[] = "제목을 {$config['title_max']}자 이내로 입력해 주세요.";
    if (trim($v['content']) === '' || mb_strlen($v['content']) > $config['content_max']) $errors[] = "내용을 " . number_format($config['content_max']) . "자 이내로 입력해 주세요.";
    if ($v['secret'] && $v['notice']) $errors[] = '공지와 비밀글은 함께 설정할 수 없습니다.';

    if (!$errors) {
        $res = create_post($bid, [
            'title' => $v['title'], 'content' => $v['content'], 'author' => $v['author'],
            'password_hash' => $needs_pw ? password_hash($pw, PASSWORD_DEFAULT) : '',
            'is_secret' => $v['secret'] ? 1 : 0, 'is_notice' => $v['notice'] ? 1 : 0,
            'is_admin' => is_admin() ? 1 : 0,
        ]);
        if ($res['ok']) {
            $newid = (int)$res['result']['id'];
            if ($v['secret']) $_SESSION['view_ok'][$bid . ':' . $newid] = true;   // 작성자는 바로 열람 가능
            $_SESSION['wts'][$bid] = time();
            flash_set($res['result']['dup'] ? '이미 등록된 글입니다.' : '등록되었습니다.');
            redirect('view.php?board=' . $bid . '&id=' . $newid);
        }
        $errors[] = $res['error'] === 'busy'
            ? '현재 접속자가 많아 저장하지 못했습니다. 입력하신 내용은 유지되어 있으니 다시 등록해 주세요.'
            : '저장하지 못했습니다. 잠시 후 다시 시도해 주세요.';
    }
}

$page_title = '글쓰기';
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
    <div class="hp" aria-hidden="true"><label>웹사이트 <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

    <?php if (is_admin()): ?>
    <div class="row"><span class="lbl">작성자</span><div class="static"><strong><?= e(admin_name()) ?></strong></div></div>
    <?php else: ?>
    <div class="row">
      <label for="author">작성자 <b>*</b></label>
      <input id="author" name="author" type="text" maxlength="<?= (int)$config['author_max'] ?>" value="<?= e($v['author']) ?>" required>
    </div>
    <?php endif; ?>

    <?php if ($needs_pw): ?>
    <div class="row">
      <label for="post_pw">비밀번호 <b>*</b></label>
      <div>
        <?= pw_input('post_pw', 'post_pw', ['max' => (int)$config['pw_max'], 'pattern' => '[A-Za-z0-9]{' . (int)$config['pw_min'] . ',' . (int)$config['pw_max'] . '}']) ?>
        <p class="hint">숫자·영문 <?= (int)$config['pw_min'] ?>자 이상. 글 열람(비밀글)·수정·삭제 시 사용됩니다. 분실하면 복구할 수 없습니다.</p>
      </div>
    </div>
    <?php endif; ?>

    <?php if (!$is_notice_board || is_admin()): ?>
    <div class="row">
      <span class="lbl">옵션</span>
      <div class="checks">
        <?php if (!$is_notice_board): ?>
          <label><input type="checkbox" name="is_secret" id="is_secret" value="1"<?= $v['secret'] ? ' checked' : '' ?>> 비밀글</label>
        <?php endif; ?>
        <?php if (is_admin() && !$is_notice_board): ?><p class="hint">관리자가 쓴 비밀글은 관리자만 열람할 수 있습니다.</p><?php endif; ?>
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
          <span class="hint">http:// 또는 https:// 주소는 자동으로 링크가 됩니다.</span>
        </div>
        <textarea id="content" name="content" rows="12" maxlength="<?= (int)$config['content_max'] ?>" required><?= e($v['content']) ?></textarea>
      </div>
    </div>

    <div class="actions">
      <a class="btn" href="<?= e($list_url) ?>">취소</a>
      <span class="grow"></span>
      <button class="btn primary" type="submit" id="submitBtn">등록</button>
    </div>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
