<?php
// 게시판 관리: 생성 / 수정(이름·색상·상태 등) / 삭제
require __DIR__ . '/../includes/functions.php';
if (!is_admin()) redirect('admin/login.php');

const TYPE_LABEL = ['general' => '누구나 게시판', 'notice' => '관리자 게시판'];
const STATUS_LABEL = ['active' => '사용', 'archived' => '보관'];

// 컬러톤 선택 칸 (견본: 목록 표 머리줄 모양)
function tone_picker(string $current): string {
    $h = '<div class="tones">';
    foreach (tone_list() as $k => $t) {
        $h .= '<label class="tone-opt"><span><input type="radio" name="tone" value="' . e($k) . '"' . ($k === $current ? ' checked' : '') . '>' . e($t[0]) . '</span>'
            . '<span class="tone-chip" style="background:' . $t[2] . ';color:' . $t[3] . ';border-top:3px solid ' . $t[1] . '">번호 제목</span></label>';
    }
    return $h . '</div>';
}

function board_post_count(string $id): int { return count(store_read('posts_' . $id, ['posts' => []])['posts'] ?? []); }
function clamp_per_page($v): int { $n = (int)$v; return ($n < 5 || $n > 50) ? 10 : $n; }

$errors = [];
$form = ['type' => 'general', 'name' => '', 'id' => '', 'per_page' => 10, 'show_author' => 0, 'show_date' => 0, 'tone' => 'blue'];
$created_id = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!csrf_ok()) {
        $errors[] = '페이지가 만료되었습니다. 다시 시도해 주세요.';
    } elseif ($action === 'create') {
        $form = [
            'type' => ($_POST['type'] ?? '') === 'notice' ? 'notice' : 'general',
            'name' => trim((string)($_POST['name'] ?? '')),
            'id' => strtolower(trim((string)($_POST['id'] ?? ''))),
            'per_page' => clamp_per_page($_POST['per_page'] ?? 10),
            'show_author' => !empty($_POST['show_author']) ? 1 : 0,
            'show_date' => !empty($_POST['show_date']) ? 1 : 0,
            'tone' => valid_tone($_POST['tone'] ?? null) ? $_POST['tone'] : 'blue',
        ];
        if ($form['name'] === '' || mb_strlen($form['name']) > 40) $errors[] = '게시판 이름을 40자 이내로 입력해 주세요.';
        if (!valid_board_id($form['id'])) $errors[] = 'URL 이름은 영문 소문자·숫자·하이픈(-)만 사용해 31자 이내로 입력해 주세요. (예: 2027-1)';
        if (!$errors) {
            $b = $form;
            $r = store_update('boards', function (array &$d, bool &$w) use ($b) {
                if (isset($d['boards'][$b['id']])) { $w = false; return 'dup'; }
                $d['boards'][$b['id']] = [
                    'id' => $b['id'], 'name' => $b['name'], 'type' => $b['type'], 'status' => 'active',
                    'per_page' => $b['per_page'], 'tone' => $b['tone'],
                    'show_author' => $b['type'] === 'notice' ? $b['show_author'] : 1,
                    'show_date' => $b['type'] === 'notice' ? $b['show_date'] : 1,
                    'created_at' => date('Y-m-d H:i:s'),
                ];
                return 'ok';
            }, ['boards' => []]);
            if (!$r['ok']) $errors[] = '저장하지 못했습니다. 잠시 후 다시 시도해 주세요.';
            elseif ($r['result'] === 'dup') $errors[] = '이미 사용 중인 URL 이름입니다.';
            else {
                if (!is_file(store_path('posts_' . $b['id']))) store_write('posts_' . $b['id'], ['next_id' => 1, 'posts' => []]);
                if (!is_file(store_path('views_' . $b['id']))) store_write('views_' . $b['id'], ['v' => []]);
                flash_set('게시판을 만들었습니다.');
                redirect('admin/boards.php?created=' . $b['id']);
            }
        }
    } elseif ($action === 'update') {
        $id = (string)($_POST['id'] ?? '');
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 40) {
            $errors[] = '게시판 이름을 40자 이내로 입력해 주세요.';
            $_GET['edit'] = $id;
        } else {
            $pp = clamp_per_page($_POST['per_page'] ?? 10);
            $sa = !empty($_POST['show_author']) ? 1 : 0;
            $sd = !empty($_POST['show_date']) ? 1 : 0;
            $tn = valid_tone($_POST['tone'] ?? null) ? $_POST['tone'] : 'blue';
            $st = ($_POST['status'] ?? '') === 'archived' ? 'archived' : 'active';
            $r = store_update('boards', function (array &$d, bool &$w) use ($id, $name, $pp, $sa, $sd, $tn, $st) {
                if (!isset($d['boards'][$id])) { $w = false; return 'none'; }
                $d['boards'][$id]['name'] = $name;
                $d['boards'][$id]['per_page'] = $pp;
                $d['boards'][$id]['tone'] = $tn;
                $d['boards'][$id]['status'] = $st;
                if ($d['boards'][$id]['type'] === 'notice') { $d['boards'][$id]['show_author'] = $sa; $d['boards'][$id]['show_date'] = $sd; }
                return 'ok';
            }, ['boards' => []]);
            flash_set(($r['ok'] && $r['result'] === 'ok') ? '게시판 정보를 수정했습니다.' : '수정하지 못했습니다.');
            redirect('admin/boards.php');
        }
    } elseif ($action === 'delete') {
        $id = (string)($_POST['id'] ?? '');
        if (($_POST['confirm_id'] ?? '') !== $id) {
            $errors[] = '확인을 위해 URL 이름을 정확히 입력해 주세요.';
            $_GET['delete'] = $id;
        } else {
            $r = store_update('boards', function (array &$d, bool &$w) use ($id) {
                if (!isset($d['boards'][$id])) { $w = false; return 'none'; }
                unset($d['boards'][$id]); return 'ok';
            }, ['boards' => []]);
            if ($r['ok'] && $r['result'] === 'ok') {
                // 데이터는 바로 지우지 않고 이름만 바꿔 보관 (실수 방지). 필요 없으면 FTP로 삭제.
                $stamp = date('Ymd_His');
                foreach (['posts_' . $id, 'views_' . $id] as $n) {
                    $f = store_path($n);
                    if (is_file($f)) @rename($f, store_dir() . '/trash_' . $stamp . '_' . $n . '.php');
                }
                foreach (['lock_posts_' . $id, 'lock_views_' . $id] as $n) @unlink(store_dir() . '/' . $n . '.php');
                flash_set("게시판을 삭제했습니다. 글 데이터 파일은 'trash_{$stamp}_' 로 시작하는 이름으로 data 폴더에 남겨 두었습니다. 필요 없으면 FTP에서 삭제하세요.");
            } else flash_set('삭제하지 못했습니다.');
            redirect('admin/boards.php');
        }
    }
}

$boards = get_boards();
$edit = isset($_GET['edit']) && isset($boards[(string)$_GET['edit']]) ? $boards[(string)$_GET['edit']] : null;
$del  = isset($_GET['delete']) && isset($boards[(string)$_GET['delete']]) ? $boards[(string)$_GET['delete']] : null;
$created_id = (string)($_GET['created'] ?? '');
$created = ($created_id !== '' && isset($boards[$created_id])) ? $boards[$created_id] : null;

$page_title = '게시판 관리';
require __DIR__ . '/../includes/header.php';
?>
<section class="panel">
  <div class="panel-head plain"><h2>게시판 관리</h2><a class="btn" href="<?= e(url('admin/index.php')) ?>">관리자 홈</a></div>
  <?php if ($errors): ?><div class="err-box" role="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($created): ?>
  <div class="notice-bar ok">
    <strong><?= e($created['name']) ?></strong> 게시판이 만들어졌습니다. 상단 메뉴에 넣으려면 <code>includes/menu.php</code> 의 <code>$menu</code> 목록에 아래 한 줄을 추가하세요.<br>
    <code>['<?= e($created['name']) ?>', 'index.php?board=<?= e($created['id']) ?>'],</code>
  </div>
<?php endif; ?>

<?php if ($del): ?>
  <h3 class="sub-title">게시판 삭제</h3>
  <p><strong><?= e($del['name']) ?></strong> (<code><?= e($del['id']) ?></code>) · 글 <?= board_post_count($del['id']) ?>건</p>
  <p class="muted">삭제하면 이 게시판과 글이 화면에서 사라집니다. 데이터 파일은 이름만 바꿔 data 폴더에 남겨 두며, FTP로 직접 삭제하거나 복구할 수 있습니다. 학기가 끝났다면 삭제 대신 <strong>보관 게시판</strong>으로 바꾸는 것을 권장합니다.</p>
  <form method="post" class="write-form wide-label">
    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($del['id']) ?>">
    <div class="row"><label for="confirm_id">확인 입력</label>
      <div><input id="confirm_id" name="confirm_id" type="text" autocomplete="off" required><p class="hint">삭제하려면 URL 이름 <code><?= e($del['id']) ?></code> 을 그대로 입력하세요.</p></div></div>
    <div class="actions"><a class="btn" href="<?= e(url('admin/boards.php')) ?>">취소</a><span class="grow"></span><button class="btn danger" type="submit">삭제</button></div>
  </form>

<?php elseif ($edit): ?>
  <h3 class="sub-title">게시판 수정</h3>
  <form method="post" class="write-form wide-label">
    <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= e($edit['id']) ?>">
    <div class="row"><span class="lbl">종류</span><div class="static"><?= e(TYPE_LABEL[$edit['type']] ?? '') ?> <span class="muted">(변경할 수 없음)</span></div></div>
    <div class="row"><span class="lbl">URL 이름</span><div class="static"><code>index.php?board=<?= e($edit['id']) ?></code> <span class="muted">(변경할 수 없음)</span></div></div>
    <div class="row"><label for="name">게시판 이름 <b>*</b></label><div><input id="name" name="name" type="text" maxlength="40" value="<?= e($edit['name']) ?>" required></div></div>
    <div class="row"><span class="lbl">상태</span>
      <div class="radios">
        <label><input type="radio" name="status" value="active"<?= $edit['status'] === 'active' ? ' checked' : '' ?>> 사용 <span class="muted">— 글쓰기·수정·삭제 가능</span></label>
        <label><input type="radio" name="status" value="archived"<?= $edit['status'] === 'archived' ? ' checked' : '' ?>> 보관 <span class="muted">— 열람만 가능</span></label>
      </div></div>
    <div class="row"><span class="lbl">색상</span><div><?= tone_picker(board_tone($edit)) ?><p class="hint">목록 표 머리줄의 색만 바뀝니다. 저장하면 바로 반영됩니다.</p></div></div>
    <div class="row"><label for="per_page">페이지당 글 수</label><div><input id="per_page" name="per_page" type="number" min="5" max="50" value="<?= (int)$edit['per_page'] ?>"><p class="hint">5~50</p></div></div>
    <?php if ($edit['type'] === 'notice'): ?>
    <div class="row"><span class="lbl">목록에 표시</span>
      <div class="checks"><label><input type="checkbox" name="show_author" value="1"<?= !empty($edit['show_author']) ? ' checked' : '' ?>> 작성자</label>
      <label><input type="checkbox" name="show_date" value="1"<?= !empty($edit['show_date']) ? ' checked' : '' ?>> 날짜</label>
      <p class="hint">조회수는 항상 표시됩니다. 글을 열었을 때는 작성자·날짜·조회수가 모두 보입니다.</p></div></div>
    <?php endif; ?>
    <div class="actions"><a class="btn" href="<?= e(url('admin/boards.php')) ?>">취소</a><span class="grow"></span><button class="btn primary" type="submit">저장</button></div>
  </form>

<?php else: ?>
  <h3 class="sub-title">게시판 만들기</h3>
  <form method="post" class="write-form wide-label">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="row"><span class="lbl">종류 <b>*</b></span>
      <div class="radios">
        <label><input type="radio" name="type" value="general"<?= $form['type'] === 'general' ? ' checked' : '' ?>> 누구나 게시판 <span class="muted">— 누구나 글쓰기</span></label>
        <label><input type="radio" name="type" value="notice"<?= $form['type'] === 'notice' ? ' checked' : '' ?>> 관리자 게시판 <span class="muted">— 관리자만 글쓰기</span></label>
      </div></div>
    <div class="row"><label for="name">게시판 이름 <b>*</b></label>
      <div><input id="name" name="name" type="text" maxlength="40" value="<?= e($form['name']) ?>" required placeholder="예: 2027-1학기 AI 수업"><p class="hint">화면 제목으로 표시됩니다.</p></div></div>
    <div class="row"><label for="id">URL 이름 <b>*</b></label>
      <div><div class="url-line"><code>index.php?board=</code><input id="id" name="id" type="text" maxlength="31" value="<?= e($form['id']) ?>" required placeholder="2027-1" autocomplete="off"></div>
      <p class="hint">주소에 들어가는 이름입니다. 영문 소문자·숫자·하이픈(-), 31자 이내. 만든 뒤에는 바꿀 수 없습니다.</p></div></div>
    <div class="row"><span class="lbl">색상</span><div><?= tone_picker($form['tone']) ?><p class="hint">목록 표 머리줄의 색만 바뀝니다. 나중에 수정 화면에서 바꿀 수 있습니다.</p></div></div>
    <div class="row"><label for="per_page">페이지당 글 수</label><div><input id="per_page" name="per_page" type="number" min="5" max="50" value="<?= (int)$form['per_page'] ?>"><p class="hint">5~50 (기본 10)</p></div></div>
    <div class="row only-notice"><span class="lbl">목록에 표시</span>
      <div class="checks"><label><input type="checkbox" name="show_author" value="1"<?= $form['show_author'] ? ' checked' : '' ?>> 작성자</label>
      <label><input type="checkbox" name="show_date" value="1"<?= $form['show_date'] ? ' checked' : '' ?>> 날짜</label>
      <p class="hint">관리자 게시판 전용 선택 항목입니다. 조회수는 항상 표시됩니다.</p></div></div>
    <div class="actions"><span class="grow"></span><button class="btn primary" type="submit">게시판 만들기</button></div>
  </form>

  <h3 class="sub-title">게시판 목록</h3>
  <div class="table-wrap">
  <table class="list admin-tbl">
    <caption class="sr">게시판 목록</caption>
    <thead><tr><th>이름</th><th>URL 이름</th><th>종류</th><th>색상</th><th>글 수</th><th>상태</th><th>관리</th></tr></thead>
    <tbody>
    <?php foreach ($boards as $b): ?>
      <tr>
        <td class="c-title"><a href="<?= e(url('index.php?board=' . $b['id'])) ?>"><?= e($b['name']) ?></a></td>
        <td><code><?= e($b['id']) ?></code></td>
        <td><?= $b['type'] === 'notice' ? '관리자' : '누구나' ?></td>
        <td><?php $tt = tone_list()[board_tone($b)]; ?><span class="chip-sm" style="background:<?= $tt[2] ?>;color:<?= $tt[3] ?>;border-top:2px solid <?= $tt[1] ?>"><?= e($tt[0]) ?></span></td>
        <td><?= board_post_count($b['id']) ?></td>
        <td><?= $b['status'] === 'archived' ? '<span class="muted">보관</span>' : '사용' ?></td>
        <td><div class="tbl-actions"><a class="btn sm" href="<?= e(url('admin/boards.php?edit=' . $b['id'])) ?>">수정</a><a class="btn sm danger" href="<?= e(url('admin/boards.php?delete=' . $b['id'])) ?>">삭제</a></div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$boards): ?><tr><td colspan="7" class="empty">만들어진 게시판이 없습니다.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
