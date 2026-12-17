<?php
// 관리자 설정: 관리자 표시명(관리자 ID) 정하기
require __DIR__ . '/../includes/functions.php';
if (!is_admin()) redirect('admin/login.php');

$errors = [];
$name = admin_name();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string)($_POST['admin_name'] ?? ''));
    $apply_old = !empty($_POST['apply_old']);
    if (!csrf_ok()) $errors[] = '페이지가 만료되었습니다. 다시 시도해 주세요.';
    if ($name === '' || mb_strlen($name) > $config['author_max']) $errors[] = "관리자 표시명을 {$config['author_max']}자 이내로 입력해 주세요.";

    if (!$errors) {
        $old = admin_name();
        $r = store_update('settings', function (array &$d, bool &$w) use ($name) { $d['admin_name'] = $name; }, []);
        if (!$r['ok']) {
            $errors[] = '저장하지 못했습니다. 잠시 후 다시 시도해 주세요.';
        } else {
            $changed = 0;
            // 이미 작성된 관리자 글의 작성자명도 함께 바꾸기 (선택)
            if ($apply_old && $old !== $name) {
                foreach (array_keys(get_boards()) as $bid) {
                    $rr = store_update('posts_' . $bid, function (array &$d, bool &$w) use ($name, &$changed) {
                        $w = false;
                        foreach ($d['posts'] as &$p) if (!empty($p['is_admin']) && $p['author'] !== $name) { $p['author'] = $name; $w = true; $changed++; }
                    }, ['next_id' => 1, 'posts' => []]);
                }
            }
            flash_set('관리자 표시명을 저장했습니다.' . ($changed ? " (기존 관리자 글 {$changed}건의 작성자명도 변경)" : ''));
            redirect('admin/settings.php');
        }
    }
}
$page_title = '관리자 설정';
require __DIR__ . '/../includes/header.php';
?>
<section class="panel">
  <div class="panel-head plain"><h2>관리자 설정</h2><a class="btn" href="<?= e(url('admin/index.php')) ?>">관리자 홈</a></div>
  <?php if ($errors): ?><div class="err-box" role="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" class="write-form wide-label">
    <?= csrf_field() ?>
    <div class="row">
      <label for="admin_name">관리자 ID(표시명) <b>*</b></label>
      <div>
        <input id="admin_name" name="admin_name" type="text" maxlength="<?= (int)$config['author_max'] ?>" value="<?= e($name) ?>" required>
        <p class="hint">관리자가 글을 쓸 때 작성자명으로 자동 사용됩니다.<br>일반 사용자는 이 이름(대소문자·공백 무시)을 작성자명으로 쓸 수 없습니다.</p>
      </div>
    </div>
    <div class="row">
      <span class="lbl">기존 글</span>
      <div class="checks"><label><input type="checkbox" name="apply_old" value="1"> 이미 작성된 관리자 글의 작성자명도 새 이름으로 바꾸기</label>
      <p class="hint">체크하지 않으면 예전 글에는 작성 당시의 이름이 그대로 남습니다.</p></div>
    </div>
    <div class="actions"><span class="grow"></span><button class="btn primary" type="submit">저장</button></div>
  </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
