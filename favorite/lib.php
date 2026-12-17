<?php
require_once __DIR__ . '/config.php';

const KFAV_SESSION = 'KFAVSESS';
const KFAV_COOKIE  = 'kfav_owner';

/* ================= 데이터 ================= */

function kfav_default_settings() {
    return [
        'icon_size'      => 16,      // 크롬 즐겨찾기와 같은 크기
        'show_titles'    => true,
        'sticky'         => false,
        'align'          => 'left',  // left | center | right
        'theme'          => 'auto',  // auto | light | dark
        'compact_mobile' => true,    // 좁은 화면에서는 아이콘만
    ];
}

function kfav_new_id() { return bin2hex(random_bytes(6)); }

function kfav_norm_item($it) {
    return [
        'id'        => preg_match('/^[a-f0-9]{6,32}$/', (string)($it['id'] ?? '')) ? $it['id'] : kfav_new_id(),
        'type'      => ($it['type'] ?? 'link') === 'folder' ? 'folder' : 'link',
        'title'     => (string)($it['title'] ?? ''),
        'url'       => (string)($it['url'] ?? ''),
        'icon'      => (string)($it['icon'] ?? ''),
        'icon_only' => !empty($it['icon_only']),
        'hidden'    => !empty($it['hidden']),
        'private'   => !empty($it['private']),
        'parent'    => (string)($it['parent'] ?? ''),
    ];
}

function kfav_ensure_dirs() {
    foreach ([dirname(KFAV_DATA_FILE), KFAV_ICON_DIR] as $d) {
        if (!is_dir($d)) @mkdir($d, 0755, true);
    }
}

function kfav_load() {
    $data = ['settings' => kfav_default_settings(), 'items' => []];
    if (is_file(KFAV_DATA_FILE)) {
        $json = json_decode((string)file_get_contents(KFAV_DATA_FILE), true);
        if (is_array($json)) {
            $data['settings'] = array_merge($data['settings'], (array)($json['settings'] ?? []));
            foreach ((array)($json['items'] ?? []) as $it) $data['items'][] = kfav_norm_item($it);
        }
    }
    // 폴더 안의 폴더 금지, 없는 폴더를 가리키면 최상단으로
    $folders = [];
    foreach ($data['items'] as $it) if ($it['type'] === 'folder') $folders[$it['id']] = true;
    foreach ($data['items'] as &$it) {
        if ($it['type'] === 'folder' || !isset($folders[$it['parent']])) $it['parent'] = '';
    }
    unset($it);
    return $data;
}

function kfav_save($data) {
    kfav_ensure_dirs();
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) return false;
    $tmp = KFAV_DATA_FILE . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    return rename($tmp, KFAV_DATA_FILE);
}

/* 바에 보낼 트리. $owner=false 이면 비공개 항목 제외 */
function kfav_tree($data, $owner) {
    $visible = function ($it) use ($owner) {
        return empty($it['hidden']) && ($owner || empty($it['private']));
    };
    $node = function ($it) use ($owner) {
        $n = ['type' => $it['type'], 'title' => $it['title'], 'icon' => $it['icon'], 'icon_only' => $it['icon_only']];
        if ($it['type'] === 'link') $n['url'] = $it['url'];
        if ($owner && $it['private']) $n['private'] = true;
        return $n;
    };
    $children = [];
    foreach ($data['items'] as $it) {
        if ($it['parent'] !== '' && $visible($it)) $children[$it['parent']][] = $node($it);
    }
    $out = [];
    foreach ($data['items'] as $it) {
        if ($it['parent'] !== '' || !$visible($it)) continue;
        $n = $node($it);
        if ($it['type'] === 'folder') {
            if (empty($children[$it['id']])) continue;   // 빈 폴더는 바에 표시 안 함
            $n['children'] = $children[$it['id']];
        }
        $out[] = $n;
    }
    return $out;
}

function kfav_valid_url($url) {
    return (bool)filter_var($url, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $url);
}

/* ================= 로그인 / 비공개 표시 ================= */

function kfav_https() {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function kfav_cookie_opts($expires) {
    return ['expires' => $expires, 'path' => KFAV_BASE_URL . '/', 'secure' => kfav_https(),
            'httponly' => true, 'samesite' => 'Lax'];
}

/* $force=false 이면 이미 세션 쿠키가 있을 때만 세션을 연다 (방문자에게 쿠키를 만들지 않음) */
function kfav_session_start($force = false) {
    if (session_status() === PHP_SESSION_ACTIVE) return true;
    if (!$force && empty($_COOKIE[KFAV_SESSION])) return false;
    session_name(KFAV_SESSION);
    $o = kfav_cookie_opts(0);
    unset($o['expires']);
    $o['lifetime'] = 0;
    session_set_cookie_params($o);
    session_start();
    return true;
}

function kfav_tokens_load() {
    $t = is_file(KFAV_TOKEN_FILE) ? json_decode((string)file_get_contents(KFAV_TOKEN_FILE), true) : [];
    $limit = time() - KFAV_REMEMBER_DAYS * 86400;
    return array_values(array_filter(is_array($t) ? $t : [], function ($x) use ($limit) {
        return isset($x['h'], $x['t']) && $x['t'] > $limit;
    }));
}

function kfav_tokens_save($t) {
    kfav_ensure_dirs();
    file_put_contents(KFAV_TOKEN_FILE, json_encode(array_values($t)), LOCK_EX);
}

function kfav_issue_token() {
    $raw = bin2hex(random_bytes(32));
    $t = kfav_tokens_load();
    $t[] = ['h' => hash('sha256', $raw), 't' => time()];
    kfav_tokens_save(array_slice($t, -20));
    setcookie(KFAV_COOKIE, $raw, kfav_cookie_opts(time() + KFAV_REMEMBER_DAYS * 86400));
}

function kfav_token_valid() {
    $raw = (string)($_COOKIE[KFAV_COOKIE] ?? '');
    if (strlen($raw) !== 64) return false;
    $h = hash('sha256', $raw);
    foreach (kfav_tokens_load() as $x) if (hash_equals($x['h'], $h)) return true;
    return false;
}

function kfav_revoke_token($all = false) {
    if ($all) {
        kfav_tokens_save([]);
    } else {
        $h = hash('sha256', (string)($_COOKIE[KFAV_COOKIE] ?? ''));
        kfav_tokens_save(array_filter(kfav_tokens_load(), function ($x) use ($h) { return !hash_equals($x['h'], $h); }));
    }
    setcookie(KFAV_COOKIE, '', kfav_cookie_opts(time() - 3600));
}

function kfav_login($remember) {
    kfav_session_start(true);
    session_regenerate_id(true);
    $_SESSION['kfav_auth'] = true;
    if ($remember) kfav_issue_token();
}

/* 지금 보고 있는 사람이 주인(관리자)인가 */
function kfav_is_owner() {
    if (kfav_session_start(false) && !empty($_SESSION['kfav_auth'])) return true;
    return kfav_token_valid();
}

/* ================= 아이콘 ================= */

function kfav_detect_ext($bin) {
    if (strncmp($bin, "\x89PNG", 4) === 0)                           return 'png';
    if (strncmp($bin, "\xFF\xD8\xFF", 3) === 0)                       return 'jpg';
    if (strncmp($bin, "GIF8", 4) === 0)                               return 'gif';
    if (substr($bin, 0, 4) === 'RIFF' && substr($bin, 8, 4) === 'WEBP') return 'webp';
    if (strncmp($bin, "\x00\x00\x01\x00", 4) === 0)                   return 'ico';
    return '';
}

function kfav_http_get($url) {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 6, CURLOPT_USERAGENT => 'Mozilla/5.0 (KFavBar)',
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($code >= 200 && $code < 300) ? $body : false;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 6, 'header' => "User-Agent: Mozilla/5.0 (KFavBar)\r\n"]]);
    return @file_get_contents($url, false, $ctx);
}

/* 파비콘 자동 수집: 성공하면 icons 폴더 안의 파일명, 실패하면 '' */
function kfav_fetch_icon($pageUrl, $id) {
    $host = parse_url($pageUrl, PHP_URL_HOST);
    if (!$host || !KFAV_ICON_FETCH) return '';
    kfav_ensure_dirs();
    $sources = [
        'https://www.google.com/s2/favicons?sz=64&domain=' . rawurlencode($host),
        'https://icons.duckduckgo.com/ip3/' . rawurlencode($host) . '.ico',
        parse_url($pageUrl, PHP_URL_SCHEME) . '://' . $host . '/favicon.ico',
    ];
    foreach ($sources as $src) {
        $bin = kfav_http_get($src);
        if (!$bin || strlen($bin) < 60) continue;
        $ext = kfav_detect_ext($bin);
        if (!$ext) continue;
        foreach (glob(KFAV_ICON_DIR . '/auto_' . $id . '.*') ?: [] as $old) @unlink($old);
        $name = 'auto_' . $id . '.' . $ext;
        if (file_put_contents(KFAV_ICON_DIR . '/' . $name, $bin) !== false) return $name;
    }
    return '';
}

function kfav_save_upload($file, $id) {
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) return '';
    if ($file['size'] > KFAV_ICON_MAX) return '';
    $ext = kfav_detect_ext((string)file_get_contents($file['tmp_name']));
    if (!$ext) return '';
    kfav_ensure_dirs();
    $name = 'up_' . $id . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    return move_uploaded_file($file['tmp_name'], KFAV_ICON_DIR . '/' . $name) ? $name : '';
}

function kfav_delete_icon($name) {
    if ($name && preg_match('/^[a-z0-9_]+\.(png|jpg|gif|webp|ico)$/', $name)) @unlink(KFAV_ICON_DIR . '/' . $name);
}

/* mbstring 확장이 없는 호스팅을 위한 대체 함수 */
if (!function_exists('mb_strlen')) {
    function mb_strlen($s) { return preg_match_all('/./us', (string)$s); }
}
if (!function_exists('mb_substr')) {
    function mb_substr($s, $start, $len = null) {
        $a = preg_split('//u', (string)$s, -1, PREG_SPLIT_NO_EMPTY);
        return implode('', array_slice($a, $start, $len));
    }
}
if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper($s) { return strtoupper((string)$s); }
}
if (!function_exists('mb_ord')) {
    function mb_ord($c) {
        $u = unpack('N', iconv('UTF-8', 'UCS-4BE', $c) ?: "\0\0\0\0");
        return $u ? $u[1] : 0;
    }
}
