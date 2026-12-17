<?php
// 게시판 목록 및 검색
require __DIR__ . '/includes/functions.php';

$bid = (string)($_GET['board'] ?? '');
if ($bid === '') {
    // 게시판 코드가 없을 때: 간단한 게시판 목록 (관리자가 상단 메뉴에 주소를 넣어두면 보통 이 화면은 쓰지 않음)
    $page_title = '게시판';
    require __DIR__ . '/includes/header.php';
    echo '<section class="panel"><div class="panel-head plain"><h2>게시판</h2></div><ul class="devlist">';
    foreach (get_boards() as $b) echo '<li><a href="' . e(url('index.php?board=' . $b['id'])) . '">' . e(board_title($b)) . '</a>' . ($b['status'] === 'archived' ? ' <span class="muted">(보관)</span>' : '') . '</li>';
    echo '</ul></section>';
    require __DIR__ . '/includes/footer.php';
    exit;
}
$board = get_board($bid);
if (!$board) show_message('존재하지 않는 게시판', '존재하지 않는 게시판입니다.');

$field = (string)($_GET['field'] ?? 'all');
if (!in_array($field, ['all', 'title', 'content', 'author'], true)) $field = 'all';
$q = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$per = max(1, (int)$board['per_page']);

$posts = get_posts($bid);
if ($q !== '') {
    $posts = array_filter($posts, function ($p) use ($q, $field) {
        if ($p['is_secret']) return false;   // 비밀글은 검색 결과에서 제외
        $hit = fn($s) => mb_stripos($s, $q) !== false;
        return match ($field) {
            'title' => $hit($p['title']), 'content' => $hit($p['content']), 'author' => $hit($p['author']),
            default => $hit($p['title']) || $hit($p['content']) || $hit($p['author']),
        };
    });
}
$notices = array_values(array_filter($posts, fn($p) => $p['is_notice']));
$normals = array_values(array_filter($posts, fn($p) => !$p['is_notice']));
usort($normals, fn($a, $b) => $b['id'] <=> $a['id']);
$total = count($normals);
$pages = max(1, (int)ceil($total / $per));
$page = min($page, $pages);
$rows = array_slice($normals, ($page - 1) * $per, $per);
$show_notices = ($page === 1) ? $notices : [];   // 공지는 첫 페이지에만
// 관리자 게시판은 '작성자 표시' / '날짜 표시'를 따로 선택 (누구나 게시판은 항상 표시, 조회수는 항상 표시)
$is_gen = $board['type'] === 'general';
$show_author = $is_gen || (isset($board['show_author']) ? !empty($board['show_author']) : !empty($board['list_meta']));
$show_date   = $is_gen || (isset($board['show_date'])   ? !empty($board['show_date'])   : !empty($board['list_meta']));
$cols = ['author' => $show_author, 'date' => $show_date];
$colspan = 3 + (int)$show_author + (int)$show_date;

$qs = fn(array $x) => '?' . http_build_query(array_filter(array_merge(['board' => $bid, 'field' => $field, 'q' => $q], $x), fn($v) => $v !== '' && $v !== null));

$page_title = board_title($board);
require __DIR__ . '/includes/header.php';

function row(array $p, string $bid, string $numLabel, bool $notice, array $cols) {
    echo '<tr' . ($notice ? ' class="is-notice"' : '') . '>';
    echo '<td class="c-no">' . ($notice ? '<span class="badge">공지</span>' : e($numLabel)) . '</td>';
    echo '<td class="c-title"><a href="' . e(url('view.php?board=' . $bid . '&id=' . $p['id'])) . '">';
    if ($notice) echo '<span class="badge m-only">공지</span> ';
    if ($p['is_secret']) echo icon_lock() . ' ';
    echo e($p['title']) . '</a></td>';
    if ($cols['author']) echo '<td class="c-author">' . e($p['author']) . '</td>';
    if ($cols['date']) echo '<td class="c-date">' . e(fmt_date($p['created_at'])) . '</td>';
    echo '<td class="c-views">' . (int)$p['view_count'] . '</td></tr>';
}
?>
<section class="panel">
  <div class="panel-head plain">
    <h2><?= e(board_title($board)) ?></h2>
    <?php if (can_write($board)): ?>
      <a class="btn primary" href="<?= e(url('write.php?board=' . $bid)) ?>">글쓰기</a>
    <?php endif; ?>
  </div>
  <?php if ($board['status'] === 'archived'): ?>
    <p class="notice-bar">보관된 게시판입니다. 열람만 가능합니다.</p>
  <?php endif; ?>

  <div class="table-wrap">
  <table class="list tone-<?= e(board_tone($board)) ?>">
    <caption class="sr">게시글 목록</caption>
    <thead><tr><th class="c-no">번호</th><th>제목</th><?php if ($show_author): ?><th class="c-author">작성자</th><?php endif; ?><?php if ($show_date): ?><th class="c-date">작성일</th><?php endif; ?><th class="c-views">조회수</th></tr></thead>
    <tbody>
    <?php foreach ($show_notices as $p) row($p, $bid, '', true, $cols); ?>
    <?php foreach ($rows as $p) row($p, $bid, (string)$p['id'], false, $cols); ?>
    <?php if (!$show_notices && !$rows): ?>
      <tr><td colspan="<?= $colspan ?>" class="empty"><?= $q !== '' ? '검색 결과가 없습니다.' : '등록된 게시글이 없습니다.' ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table>
  </div>

  <nav class="paging" aria-label="페이지 이동">
    <?php
    $start = max(1, $page - 2); $end = min($pages, $start + 4); $start = max(1, $end - 4);
    echo $page > 1 ? '<a href="' . e($qs(['page' => $page - 1])) . '" aria-label="이전">&lsaquo;</a>' : '<span class="dis">&lsaquo;</span>';
    for ($i = $start; $i <= $end; $i++) echo $i === $page ? '<span class="cur" aria-current="page">' . $i . '</span>' : '<a href="' . e($qs(['page' => $i])) . '">' . $i . '</a>';
    echo $page < $pages ? '<a href="' . e($qs(['page' => $page + 1])) . '" aria-label="다음">&rsaquo;</a>' : '<span class="dis">&rsaquo;</span>';
    ?>
  </nav>

  <form class="search" method="get" action="<?= e(url('index.php')) ?>">
    <input type="hidden" name="board" value="<?= e($bid) ?>">
    <label class="sr" for="field">검색 조건</label>
    <select id="field" name="field">
      <?php foreach (['all' => '전체', 'title' => '제목', 'content' => '내용', 'author' => '작성자'] as $k => $v): ?>
        <option value="<?= $k ?>"<?= $field === $k ? ' selected' : '' ?>><?= $v ?></option>
      <?php endforeach; ?>
    </select>
    <label class="sr" for="q">검색어</label>
    <input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="검색어를 입력하세요">
    <button class="btn" type="submit">검색</button>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
