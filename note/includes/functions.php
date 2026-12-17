<?php
// 공통 함수 (설정·세션·권한·CSRF·출력·게시판/글 처리)
if (defined('BOARD_FUNCS')) return;
define('BOARD_FUNCS', true);
define('ROOT', dirname(__DIR__));

$config = require ROOT . '/config.php';
if (is_file(ROOT . '/config.local.php')) $config = array_merge($config, require ROOT . '/config.local.php');
date_default_timezone_set($config['timezone']);
mb_internal_encoding('UTF-8');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true,
        'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

// 설치 폴더 주소 (admin 폴더 안에서도 동일하게 계산)
$__dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
if (substr($__dir, -6) === '/admin') $__dir = substr($__dir, 0, -6);
define('BASE', $__dir);

require_once __DIR__ . '/storage.php';

function installed(): bool {
    global $config;
    return !empty($config['admin_hash']) && !empty($config['data_dir']) && is_dir(ROOT . '/' . $config['data_dir']);
}
if (!installed() && !defined('BOARD_SETUP')) {
    if (is_file(ROOT . '/setup.php')) { header('Location: ' . BASE . '/setup.php'); exit; }
    http_response_code(503);
    echo '<!doctype html><meta charset="utf-8"><p>설치가 완료되지 않았습니다. 설치 안내서를 확인해 주세요.</p>';
    exit;
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function url(string $path): string {
    if ($path === '' || $path[0] === '/' || $path[0] === '#' || preg_match('~^https?://~', $path)) {
        if ($path === '/') return BASE . '/';
        return $path;
    }
    return BASE . '/' . $path;
}
function redirect(string $path): void { header('Location: ' . url($path)); exit; }

// ---- 관리자 / CSRF / 안내(flash) ----
function is_admin(): bool { return !empty($_SESSION['is_admin']); }

function csrf_token(): string {
    if (empty($_SESSION['csrf']) || (time() - ($_SESSION['csrf_at'] ?? 0)) > 7200) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        $_SESSION['csrf_at'] = time();
    }
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_ok(): bool { return !empty($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf']); }

function flash_set(string $msg): void { $_SESSION['flash'] = $msg; }
function flash_get(): string { $m = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); return $m; }

// ---- 게시판 ----
function valid_board_id($id): bool { return (bool)preg_match('/^[a-z0-9][a-z0-9-]{0,30}$/', (string)$id); }
function get_boards(): array { return store_read('boards', ['boards' => []])['boards'] ?? []; }
function get_board(string $id): ?array {
    if (!valid_board_id($id)) return null;
    $b = get_boards();
    return $b[$id] ?? null;
}
// 보관 게시판도 제목은 이름만 표시 (보관 안내는 목록 상단 안내 문구로 대신함)
function board_title(array $b): string { return $b['name']; }
function can_write(array $b): bool {
    if ($b['status'] !== 'active') return false;
    return $b['type'] === 'general' || is_admin();
}

// ---- 게시글 ----
function get_posts(string $bid): array {
    $d = store_read('posts_' . $bid, ['next_id' => 1, 'posts' => []]);
    $views = store_read('views_' . $bid, ['v' => []])['v'] ?? [];
    $posts = $d['posts'] ?? [];
    foreach ($posts as &$p) $p['view_count'] = (int)($views[$p['id']] ?? 0);
    return $posts;
}
function get_post(string $bid, int $id): ?array {
    foreach (get_posts($bid) as $p) if ($p['id'] === $id) return $p;
    return null;
}
function can_edit_post(array $b, array $p): bool {
    if ($b['status'] !== 'active') return false;
    if (is_admin()) return true;
    return $b['type'] === 'general' && empty($p['is_admin']);
}
function can_delete_post(array $b, array $p): bool {
    if (is_admin()) return true;                 // 보관 게시판에서도 관리자는 삭제 가능
    return can_edit_post($b, $p);
}

// 조회수는 글 저장과 다른 파일에 기록. 잠금을 못 잡으면 그냥 건너뜀.
function inc_view(string $bid, int $id): void {
    store_update('views_' . $bid, function (array &$d, bool &$w) use ($id) {
        $d['v'][$id] = (int)($d['v'][$id] ?? 0) + 1;
    }, ['v' => []], 0.4);
}

// 새 글 저장 (같은 내용 10초 내 재전송은 무시하고 기존 글 번호를 돌려줌)
function create_post(string $bid, array $p): array {
    global $config;
    return store_update('posts_' . $bid, function (array &$d, bool &$write) use ($p, $config) {
        $now = time();
        foreach (array_reverse($d['posts']) as $x) {
            if ($now - strtotime($x['created_at']) > $config['dup_secs']) break;
            if ($x['author'] === $p['author'] && $x['title'] === $p['title'] && $x['content'] === $p['content']) {
                $write = false;
                return ['id' => $x['id'], 'dup' => true];
            }
        }
        $id = (int)$d['next_id'];
        $d['next_id'] = $id + 1;
        $p['id'] = $id;
        $p['created_at'] = date('Y-m-d H:i:s');
        $p['updated_at'] = $p['created_at'];
        $p['fail_count'] = 0;
        $p['locked_until'] = 0;
        $d['posts'][] = $p;
        return ['id' => $id, 'dup' => false];
    }, ['next_id' => 1, 'posts' => []]);
}

/**
 * 비밀번호 확인 + (선택) 수정/삭제를 한 번의 잠금 안에서 처리.
 *  - $apply 가 null 이면 비밀번호 확인만 함. 'delete' 를 돌려주면 글 삭제.
 *  - 실패 5회 → 해당 글 10분 잠금 (잠금 중에는 맞는 비밀번호도 거부)
 * 반환 status: ok | wrong | locked | denied | notfound | busy
 */
function post_guarded_update(string $bid, int $id, ?string $pw, bool $admin, ?callable $apply): array {
    global $config;
    $r = store_update('posts_' . $bid, function (array &$d, bool &$write) use ($id, $pw, $admin, $apply, $config) {
        $write = false;
        $idx = null;
        foreach ($d['posts'] as $i => $x) if ($x['id'] === $id) { $idx = $i; break; }
        if ($idx === null) return ['status' => 'notfound'];
        $p = &$d['posts'][$idx];
        if (!$admin) {
            if (($p['password_hash'] ?? '') === '') return ['status' => 'denied'];
            $now = time();
            if (($p['locked_until'] ?? 0) > $now) return ['status' => 'locked', 'until' => $p['locked_until']];
            if (!password_verify((string)$pw, $p['password_hash'])) {
                $p['fail_count'] = (int)($p['fail_count'] ?? 0) + 1;
                $write = true;
                if ($p['fail_count'] >= $config['pw_fail_max']) {
                    $p['fail_count'] = 0;
                    $p['locked_until'] = $now + $config['lock_minutes'] * 60;
                    return ['status' => 'locked', 'until' => $p['locked_until']];
                }
                return ['status' => 'wrong', 'remaining' => $config['pw_fail_max'] - $p['fail_count']];
            }
            if (!empty($p['fail_count']) || !empty($p['locked_until'])) { $p['fail_count'] = 0; $p['locked_until'] = 0; $write = true; }
        }
        if ($apply) {
            $out = $apply($p);
            $write = true;
            if ($out === 'delete') { unset($p); array_splice($d['posts'], $idx, 1); }
        }
        return ['status' => 'ok'];
    }, ['next_id' => 1, 'posts' => []]);
    return $r['ok'] ? $r['result'] : ['status' => 'busy'];
}

// 비밀번호 결과 → 사용자 안내 문구
function pw_result_message(array $r): string {
    global $config;
    switch ($r['status']) {
        case 'wrong':    return '비밀번호가 일치하지 않습니다. (남은 시도 횟수 ' . (int)$r['remaining'] . '회)';
        case 'locked':   return lock_message((int)$r['until']);
        case 'denied':   return '이 글은 관리자만 수정·삭제할 수 있습니다.';
        case 'notfound': return '존재하지 않는 게시글입니다.';
        case 'busy':     return '현재 접속자가 많아 처리하지 못했습니다. 입력하신 내용은 유지되어 있으니 잠시 후 다시 시도해 주세요.';
    }
    return '처리하지 못했습니다.';
}
function lock_message(int $until): string {
    global $config;
    $min = max(1, (int)ceil(($until - time()) / 60));
    return '비밀번호를 ' . $config['pw_fail_max'] . '회 틀려 ' . $config['lock_minutes'] . '분간 입력할 수 없습니다. (남은 시간 ' . $min . '분)';
}

// ---- 관리자 로그인 (전체 단위 잠금) ----
function admin_login_attempt(string $pw): array {
    global $config;
    $r = store_update('admin_lock', function (array &$d, bool &$write) use ($pw, $config) {
        $now = time();
        if (($d['until'] ?? 0) > $now) { $write = false; return ['status' => 'locked', 'until' => $d['until']]; }
        if (password_verify($pw, (string)$config['admin_hash'])) {
            $write = !empty($d['fail']) || !empty($d['until']);
            $d = ['fail' => 0, 'until' => 0];
            return ['status' => 'ok'];
        }
        $d['fail'] = (int)($d['fail'] ?? 0) + 1;
        if ($d['fail'] >= $config['admin_fail_max']) {
            $d = ['fail' => 0, 'until' => $now + $config['lock_minutes'] * 60];
            return ['status' => 'locked', 'until' => $d['until']];
        }
        return ['status' => 'wrong', 'remaining' => $config['admin_fail_max'] - $d['fail']];
    }, ['fail' => 0, 'until' => 0]);
    return $r['ok'] ? $r['result'] : ['status' => 'busy'];
}
function admin_lock_message(int $until): string {
    global $config;
    $min = max(1, (int)ceil(($until - time()) / 60));
    return '로그인을 ' . $config['admin_fail_max'] . '회 실패하여 ' . $config['lock_minutes'] . '분간 로그인할 수 없습니다. (남은 시간 ' . $min . '분)';
}

// ---- 관리자 표시명 (관리자가 글을 쓸 때 작성자명으로 자동 사용) ----
function admin_name(): string {
    $n = trim((string)(store_read('settings', [])['admin_name'] ?? ''));
    return $n !== '' ? $n : 'BLUE';
}
function name_key(string $n): string { return mb_strtolower(preg_replace('/\s+/u', '', $n)); }
// 일반 사용자가 쓸 수 없는 이름: 현재 관리자 표시명 + config.php 의 reserved_names
function is_reserved_name(string $n): bool {
    global $config;
    $k = name_key($n);
    if ($k === name_key(admin_name())) return true;
    foreach ($config['reserved_names'] as $r) if ($k === name_key($r)) return true;
    return false;
}

// ---- 게시판 컬러톤 (목록 표 머리줄의 배경·글자색·상단 바만 바뀜) ----
// 키 => [이름, 상단 바, 머리줄 배경, 머리줄 글자]
function tone_list(): array {
    return [
        'blue'   => ['블루',   '#16305c', '#eaf2fc', '#16305c'],
        'green'  => ['초록',   '#2f5d4b', '#e7f0ea', '#24493a'],
        'gray'   => ['회색', '#4a5260', '#eceef1', '#3a4350'],
        'yellow' => ['노랑', '#7d6c2c', '#f6f0d8', '#5c4d14'],
        'pink'   => ['빨강',   '#8b4c5e', '#f6e8ec', '#5e2d3c'],
        'lime'   => ['연두',   '#5f7b36', '#edf2dc', '#44591f'],
        'purple' => ['보라',   '#5b4e8a', '#ece9f5', '#43386b'],
        'orange' => ['주황',   '#97592b', '#f8ebdf', '#6a3d17'],
    ];
}
function valid_tone($t): bool { return is_string($t) && isset(tone_list()[$t]); }
function board_tone(array $b): string { return valid_tone($b['tone'] ?? null) ? $b['tone'] : 'blue'; }   // 지정 안 된 기존 게시판은 블루

function fmt_date(string $d): string { return date('Y.m.d', strtotime($d)); }

// ---- 본문 서식 (미니 마크업) ----
// 순서: ① 전체 이스케이프(URL은 조각으로 분리해 따로 처리) → ② **굵게**, [big], [small]만 허용 태그로 치환 → ③ 줄바꿈
function render_content(string $text): string {
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $re = '~(https?://[A-Za-z0-9\-._\~:/?#@!$&()+,;=%]+)~u';
    $parts = preg_split($re, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    $out = '';
    foreach ($parts as $i => $part) {
        if ($i % 2 === 1) {
            $trail = '';
            while ($part !== '' && strpos('.,;:!?)', substr($part, -1)) !== false) { $trail = substr($part, -1) . $trail; $part = substr($part, 0, -1); }
            $out .= '<a href="' . e($part) . '" target="_blank" rel="noopener noreferrer nofollow">' . e($part) . '</a>' . e($trail);
        } else {
            $out .= e($part);
        }
    }
    $out = preg_replace('/\*\*(.+?)\*\*/su', '<strong>$1</strong>', $out);
    $out = preg_replace('/\[big\](.+?)\[\/big\]/su', '<span class="t-big">$1</span>', $out);
    $out = preg_replace('/\[small\](.+?)\[\/small\]/su', '<span class="t-small">$1</span>', $out);
    return nl2br($out, false);
}

// 비밀번호 입력창: type=password 를 쓰지 않아 브라우저(Chrome 등)의 비밀번호 저장/자동완성 팝업이 뜨지 않음.
function pw_input(string $id, string $name, array $o = []): string {
    $max = (int)($o['max'] ?? 20);
    return '<input id="' . e($id) . '" name="' . e($name) . '" type="text" class="pw-mask" maxlength="' . $max . '"'
         . ' autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" inputmode="latin"'
         . ' data-lpignore="true" data-1p-ignore="true" data-form-type="other"'
         . (!empty($o['pattern']) ? ' pattern="' . e($o['pattern']) . '"' : '')
         . ' required' . (!empty($o['autofocus']) ? ' autofocus' : '') . '>';
}

function icon_lock(): string {
    return '<svg class="ico-lock" width="14" height="14" viewBox="0 0 24 24" aria-label="비밀글" role="img"><path fill="currentColor" d="M17 9V7a5 5 0 0 0-10 0v2H5v12h14V9h-2zm-8-2a3 3 0 0 1 6 0v2H9V7z"/></svg>';
}

// 안내 화면 출력 후 종료
function show_message(string $title, string $msg, string $back_url = '', string $back_label = '돌아가기'): void {
    global $config;
    $page_title = $title;
    require __DIR__ . '/header.php';
    echo '<section class="panel msg"><h2>' . e($title) . '</h2><p>' . nl2br(e($msg)) . '</p>';
    if ($back_url !== '') echo '<p><a class="btn" href="' . e($back_url) . '">' . e($back_label) . '</a></p>';
    echo '</section>';
    require __DIR__ . '/footer.php';
    exit;
}
