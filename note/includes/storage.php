<?php
// JSON 파일 저장 처리 (저장 코드는 이 파일에만 둡니다. 나중에 DB로 바꿀 때 이 파일만 교체)
//  - 데이터 파일은 .php 이고 첫 줄이 exit 코드라서 주소로 직접 열어도 내용이 보이지 않습니다.
//  - 저장은 '잠금 파일 → 최신 내용 다시 읽기 → 임시 파일에 쓰기 → 이름 바꾸기(rename)' 순서로 처리합니다.
const STORE_HEAD = "<?php exit; ?>\n";

function store_dir(): string {
    global $config;
    return ROOT . '/' . $config['data_dir'];
}
function store_path(string $name): string {
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $name)) throw new InvalidArgumentException('bad store name');
    return store_dir() . '/' . $name . '.php';
}

// 읽기: 파일이 없으면 null, 깨졌으면 false
function store_read_strict(string $name) {
    $f = store_path($name);
    if (!is_file($f)) return null;
    $raw = @file_get_contents($f);
    if ($raw === false) return false;
    if (strncmp($raw, STORE_HEAD, strlen(STORE_HEAD)) === 0) $raw = substr($raw, strlen(STORE_HEAD));
    $d = json_decode($raw, true);
    return is_array($d) ? $d : false;
}
// 읽기 전용 (없거나 깨졌으면 기본값)
function store_read(string $name, array $default = []): array {
    $d = store_read_strict($name);
    return is_array($d) ? $d : $default;
}

function store_write(string $name, array $data): bool {
    $f = store_path($name);
    // JSON_HEX_TAG: 꺾쇠를 \u003C 형태로 저장해서, 본문에 PHP 시작 태그가 있어도 파일이 코드로 해석되지 않게 함
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    if ($json === false) return false;
    $tmp = store_dir() . '/tmp_' . bin2hex(random_bytes(6)) . '.php';
    if (@file_put_contents($tmp, STORE_HEAD . $json, LOCK_EX) === false) return false;
    if (!@rename($tmp, $f)) { @unlink($tmp); return false; }
    return true;
}

/**
 * 안전한 갱신: $fn(array &$data, bool &$write) 가 최신 데이터를 고쳐서 돌려준다.
 * 반환: ['ok'=>true,'result'=>...]  또는 ['ok'=>false,'error'=>'busy|corrupt|write|lock-open']
 */
function store_update(string $name, callable $fn, array $default = [], ?float $wait = null): array {
    global $config;
    $wait = $wait ?? (float)($config['store_wait'] ?? 5.0);
    $lh = @fopen(store_dir() . '/lock_' . $name . '.php', 'c');
    if (!$lh) return ['ok' => false, 'error' => 'lock-open'];
    $deadline = microtime(true) + $wait;
    $got = false;
    do {
        if (flock($lh, LOCK_EX | LOCK_NB)) { $got = true; break; }
        usleep(50000);
    } while (microtime(true) < $deadline);
    if (!$got) { fclose($lh); return ['ok' => false, 'error' => 'busy']; }
    try {
        $data = store_read_strict($name);
        if ($data === false) return ['ok' => false, 'error' => 'corrupt'];   // 깨진 파일을 덮어쓰지 않음
        if ($data === null) $data = $default;
        $write = true;
        $result = $fn($data, $write);
        if ($write && !store_write($name, $data)) return ['ok' => false, 'error' => 'write'];
        return ['ok' => true, 'result' => $result];
    } finally {
        flock($lh, LOCK_UN);
        fclose($lh);
    }
}
