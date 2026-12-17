<?php
// 관리자 홈: 게시판 관리 / 관리자 설정 바로가기
require __DIR__ . '/../includes/functions.php';
if (!is_admin()) redirect('admin/login.php');
$page_title = '관리자';
require __DIR__ . '/../includes/header.php';
?>
<section class="panel">
  <div class="panel-head plain"><h2>관리자</h2></div>
  <p><a class="btn" href="<?= e(url('admin/settings.php')) ?>">관리자 설정</a> <span class="muted">현재 관리자 ID : <strong><?= e(admin_name()) ?></strong></span></p>
  <p><a class="btn primary" href="<?= e(url('admin/boards.php')) ?>">게시판 관리</a> <span class="muted">게시판 만들기 · 상태(사용/보관) 변경 · 수정 · 삭제</span></p>
  <p class="muted">글 수정·삭제·공지 지정·비밀글 열람은 각 게시판에 관리자로 로그인한 상태에서 바로 할 수 있습니다.</p>
  <h3>게시판 바로가기</h3>
  <ul class="devlist">
    <?php foreach (get_boards() as $b): ?>
      <li><a href="<?= e(url('index.php?board=' . $b['id'])) ?>"><?= e(board_title($b)) ?></a> <span class="muted">(<?= $b['type'] === 'notice' ? '관리자' : '누구나' ?>_<?= $b['status'] === 'archived' ? '보관' : '사용' ?>)</span></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
