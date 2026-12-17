<?php
declare(strict_types=1);

/* ==========================================================
   공통 함수
   - API Key 사용 안 함
   - 소스 타입: youtube(유튜브 링크) / site(사이트 링크)
========================================================== */

const YT_SOURCE_TYPES = ['youtube', 'site'];

function yt_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function yt_source_label(string $type): string {
    return $type === 'site' ? '사이트 링크' : '유튜브 링크';
}

function yt_default_descriptions(): array {
    return [
        'youtube' => '유튜브 영상 링크를 모아 보는 갤러리',
        'site'    => '사이트 링크를 모아 보는 목록',
    ];
}

/* 예전 버전에서 자동으로 들어간 설명문. 이 문구면 새 기본 설명으로 바꿔 보여줌 */
function yt_legacy_descriptions(): array {
    return [
        '직접 추가한 즐겨찾기 영상 모음',
        '지정 YouTube 개별 링크를 보여주는 갤러리',
        '지정 YouTube 및 일반 URL 링크를 보여주는 갤러리',
        '지정 Channel의 영상을 자동으로 불러오는 갤러리',
        '지정 Playlist의 영상을 자동으로 불러오는 갤러리',
        'YouTube Channel의 업로드 영상을 자동으로 불러오는 갤러리',
        'YouTube Playlist의 영상을 자동으로 불러오는 갤러리',
        '3분 이하 영상을 Shorts 후보로 분류하여 표시하는 갤러리',
    ];
}

function yt_display_description(array $config): string {
    $type = yt_source_type($config);
    $desc = trim((string)($config['description'] ?? ''));
    if ($desc === '' || in_array($desc, yt_legacy_descriptions(), true)) {
        return yt_default_descriptions()[$type];
    }
    return $desc;
}

function yt_extract_video_id(string $input): string {
    $input = trim($input);
    if (preg_match('/^[A-Za-z0-9_-]{11}$/', $input)) return $input;
    if (preg_match('~(?:youtu\.be/|youtube\.com/(?:watch\?.*?v=|shorts/|embed/|live/))([A-Za-z0-9_-]{11})~i', $input, $m)) return $m[1];
    $parts = @parse_url($input);
    if (is_array($parts)) {
        if (!empty($parts['host']) && stripos($parts['host'], 'youtu.be') !== false && !empty($parts['path'])) {
            $candidate = explode('/', trim($parts['path'], '/'))[0] ?? '';
            if (preg_match('/^[A-Za-z0-9_-]{11}$/', $candidate)) return $candidate;
        }
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $q);
            if (!empty($q['v']) && preg_match('/^[A-Za-z0-9_-]{11}$/', (string)$q['v'])) return (string)$q['v'];
        }
    }
    return '';
}

function yt_is_web_url(string $url): bool {
    $url = trim($url);
    if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) return false;
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true);
}

function yt_url_host(string $url): string {
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if (str_starts_with($host, 'www.')) $host = substr($host, 4);
    return $host !== '' ? $host : $url;
}

/*
 * 소스 타입 정규화
 * - youtube / site 는 그대로
 * - 예전 manual : 유튜브 링크가 더 많으면 youtube, 아니면 site
 * - 예전 channel / playlist : youtube
 */
function yt_source_type(array $config): string {
    $type = (string)($config['sourceType'] ?? '');
    if (in_array($type, YT_SOURCE_TYPES, true)) return $type;
    if ($type === 'channel' || $type === 'playlist') return 'youtube';

    $yt = 0;
    $web = 0;
    foreach ((is_array($config['manualVideos'] ?? null) ? $config['manualVideos'] : []) as $row) {
        $url = trim((string)($row['url'] ?? ''));
        if ($url === '') continue;
        if (yt_extract_video_id($url) !== '') $yt++;
        elseif (yt_is_web_url($url)) $web++;
    }
    return ($web > $yt) ? 'site' : 'youtube';
}

/* 유튜브 링크 갤러리에서 표시되지 않는(유튜브가 아닌) 줄 수 */
function yt_hidden_count(array $config): int {
    if (yt_source_type($config) !== 'youtube') return 0;
    $n = 0;
    foreach ((is_array($config['manualVideos'] ?? null) ? $config['manualVideos'] : []) as $row) {
        $url = trim((string)($row['url'] ?? ''));
        if ($url !== '' && yt_extract_video_id($url) === '') $n++;
    }
    return $n;
}

/*
 * 표시할 항목 목록 (관리자 입력 순서 그대로)
 * - youtube : 유튜브 링크만, 썸네일 카드
 * - site    : 모든 http(s) 링크, 문서형 목록
 */
function yt_load_items(array $config): array {
    $type = yt_source_type($config);
    $rows = is_array($config['manualVideos'] ?? null) ? $config['manualVideos'] : [];
    $items = [];
    $seen = [];

    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $url = trim((string)($row['url'] ?? ''));
        if ($url === '') continue;

        $title = trim((string)($row['title'] ?? ''));
        $desc  = trim((string)($row['description'] ?? ''));

        if ($type === 'youtube') {
            $id = yt_extract_video_id($url);
            if ($id === '' || isset($seen[$id])) continue;
            $seen[$id] = true;
            $items[] = [
                'type' => 'youtube',
                'id' => $id,
                'url' => $url,
                'title' => $title !== '' ? $title : 'YouTube Video',
                'description' => $desc,
                'duration' => (int)($row['duration'] ?? 0),
                'published' => (string)($row['published'] ?? ''),
                'thumbnail' => 'https://i.ytimg.com/vi/' . rawurlencode($id) . '/hqdefault.jpg',
            ];
        } else {
            if (!yt_is_web_url($url) || isset($seen[$url])) continue;
            $seen[$url] = true;
            $items[] = [
                'type' => 'site',
                'url' => $url,
                'host' => yt_url_host($url),
                'title' => $title !== '' ? $title : yt_url_host($url),
                'description' => $desc,
            ];
        }
    }

    return $items;
}

function yt_apply_gallery_order(array $galleries, array $order): array {
    if (!$galleries) return [];
    $order = array_values(array_unique(array_filter(array_map('strval', $order))));
    if (!$order) return array_values($galleries);

    $rank = [];
    foreach ($order as $i => $folder) $rank[$folder] = $i;

    usort($galleries, function(array $a, array $b) use ($rank): int {
        $af = (string)($a['folder'] ?? '');
        $bf = (string)($b['folder'] ?? '');
        $ar = $rank[$af] ?? PHP_INT_MAX;
        $br = $rank[$bf] ?? PHP_INT_MAX;
        if ($ar === $br) return strnatcasecmp($af, $bf);
        return $ar <=> $br;
    });

    return array_values($galleries);
}

function yt_list_galleries(string $rootDir): array {
    $items = [];
    foreach (glob(rtrim($rootDir, '/\\') . '/*/config.php') ?: [] as $configFile) {
        $folder = basename(dirname($configFile));
        if (yt_is_reserved_folder($folder)) continue;
        $cfg = @include $configFile;
        if (!is_array($cfg)) continue;

        [$group, $section] = yt_gallery_group($folder, $cfg);

        $items[] = [
            'folder' => $folder,
            'id' => (string)($cfg['id'] ?? $folder),
            'name' => (string)($cfg['name'] ?? $folder),
            'description' => yt_display_description($cfg),
            'sourceType' => yt_source_type($cfg),
            'group' => $group,
            'section' => $section,
            'visibility' => yt_effective_visibility($cfg, $group),
        ];
    }
    usort($items, fn($a, $b) => strnatcasecmp($a['folder'], $b['folder']));
    return $items;
}

function yt_write_config(string $path, array $config): bool {
    $php = "<?php\nreturn " . var_export($config, true) . ";\n";
    return file_put_contents($path, $php, LOCK_EX) !== false;
}

/* 관리자 입력 : URL | 제목 | 설명  (한 줄에 하나) */
function yt_parse_manual_text(string $text): array {
    $out = [];
    $lines = preg_split('/\R/u', $text) ?: [];

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;

        $parts = array_map('trim', explode('|', $line));
        $url = $parts[0] ?? '';
        if (yt_extract_video_id($url) === '' && !yt_is_web_url($url)) continue;

        $out[] = [
            'url' => $url,
            'title' => $parts[1] ?? '',
            'description' => isset($parts[2]) ? implode(' | ', array_slice($parts, 2)) : '',
        ];
    }
    return $out;
}

function yt_manual_to_text(array $manual): string {
    $lines = [];
    foreach ($manual as $row) {
        if (!is_array($row)) continue;
        $url = trim((string)($row['url'] ?? ''));
        if ($url === '') continue;
        $title = trim((string)($row['title'] ?? ''));
        $desc = trim((string)($row['description'] ?? ''));
        $line = $url;
        if ($title !== '' || $desc !== '') $line .= ' | ' . $title;
        if ($desc !== '') $line .= ' | ' . $desc;
        $lines[] = $line;
    }
    return implode("\n", $lines);
}

/* ==========================================================
   영상 정보 (러닝타임 / 업로드 날짜)
   - API Key 없이 YouTube 영상 페이지를 읽어 가져옴
   - 관리자에서 저장할 때만 가져와 config.php에 기록
     (방문자 페이지는 저장된 값만 사용하므로 느려지지 않음)
========================================================== */

function yt_http_get(string $url, int $timeout = 6): string {
    $headers = [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36',
        'Accept-Language: ko-KR,ko;q=0.9,en;q=0.8',
        'Cookie: CONSENT=YES+1; SOCS=CAI',
    ];

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_ENCODING => '',
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return (is_string($body) && $code >= 200 && $code < 400) ? $body : '';
    }

    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        return is_string($body) ? $body : '';
    }

    return '';
}

/* ISO 8601 기간(PT1H2M3S) → 초 */
function yt_iso_duration_to_seconds(string $iso): int {
    if (!preg_match('/^P(?:(\d+)D)?T?(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/', $iso, $m)) return 0;
    return ((int)($m[1] ?? 0)) * 86400 + ((int)($m[2] ?? 0)) * 3600 + ((int)($m[3] ?? 0)) * 60 + (int)($m[4] ?? 0);
}

/* 영상 페이지 HTML에서 러닝타임(초)과 업로드 날짜(Y-m-d) 추출 */
function yt_parse_watch_meta(string $html): array {
    $duration = 0;
    $published = '';

    if (preg_match('/"lengthSeconds"\s*:\s*"(\d+)"/', $html, $m)) {
        $duration = (int)$m[1];
    } elseif (preg_match('/itemprop="duration"\s+content="([^"]+)"/', $html, $m)) {
        $duration = yt_iso_duration_to_seconds($m[1]);
    }

    foreach ([
        '/"publishDate"\s*:\s*"(\d{4}-\d{2}-\d{2})/',
        '/"uploadDate"\s*:\s*"(\d{4}-\d{2}-\d{2})/',
        '/itemprop="datePublished"\s+content="(\d{4}-\d{2}-\d{2})/',
        '/itemprop="uploadDate"\s+content="(\d{4}-\d{2}-\d{2})/',
    ] as $re) {
        if (preg_match($re, $html, $m)) { $published = $m[1]; break; }
    }

    return ['duration' => $duration, 'published' => $published];
}

function yt_fetch_video_meta(string $id): array {
    $html = yt_http_get('https://www.youtube.com/watch?v=' . rawurlencode($id) . '&hl=ko&gl=KR');
    if ($html === '') return [];
    $meta = yt_parse_watch_meta($html);
    return ($meta['duration'] > 0 || $meta['published'] !== '') ? $meta : [];
}

/*
 * 저장할 링크 목록에 영상 정보를 채움
 * - 예전 config에 이미 있는 값은 그대로 재사용 (다시 가져오지 않음)
 * - $force = true 이면 전부 다시 가져옴
 * - 시간 제한($budget 초) 안에서만 가져오고, 나머지는 다음 저장 때 이어서
 */
function yt_fill_video_meta(array $rows, array $oldRows, bool $force = false, int $budget = 25): array {
    $known = [];
    foreach ($oldRows as $row) {
        if (!is_array($row)) continue;
        $id = yt_extract_video_id((string)($row['url'] ?? ''));
        if ($id === '') continue;
        if (!empty($row['duration']) || !empty($row['published'])) {
            $known[$id] = [
                'duration' => (int)($row['duration'] ?? 0),
                'published' => (string)($row['published'] ?? ''),
            ];
        }
    }

    $started = microtime(true);
    $stat = ['fetched' => 0, 'failed' => 0, 'pending' => 0];
    $cache = [];

    foreach ($rows as $i => $row) {
        $id = yt_extract_video_id((string)($row['url'] ?? ''));
        if ($id === '') continue;

        $meta = null;
        if (isset($cache[$id])) {
            $meta = $cache[$id];
        } elseif (!$force && isset($known[$id])) {
            $meta = $known[$id];
        } elseif ((microtime(true) - $started) < $budget) {
            $meta = yt_fetch_video_meta($id);
            if ($meta) $stat['fetched']++; else $stat['failed']++;
            $cache[$id] = $meta;
        } else {
            $stat['pending']++;
            $meta = $known[$id] ?? [];
        }

        if (!empty($meta['duration'])) $rows[$i]['duration'] = (int)$meta['duration'];
        if (!empty($meta['published'])) $rows[$i]['published'] = (string)$meta['published'];
    }

    return [$rows, $stat];
}


/* ==========================================================
   그룹 (now / post / exhibit / blue)
   - 그룹은 각 갤러리 config.php의 'group' 값
   - now 그룹은 'section' 값으로 수업용(class) / 수업 공용(common) 구분
   - 그룹 표시 설정(제목, 부제, 오른쪽 상자, 모바일 배열)은 admin/groups.php
========================================================== */

const YT_GROUPS = ['now', 'post', 'exhibit', 'blue'];
const YT_SECTIONS = ['class', 'common'];

function yt_group_label(string $group): string {
    return [
        'now' => 'now · 수업',
        'post' => 'post · 지난 수업',
        'exhibit' => 'exhibit · 전시',
        'blue' => 'blue · 개인',
    ][$group] ?? $group;
}

function yt_section_label(string $section): string {
    return $section === 'common' ? '수업 공용' : '수업용';
}

function yt_is_reserved_folder(string $folder): bool {
    return in_array(strtolower($folder), array_merge(['admin', 'includes'], YT_GROUPS), true);
}

function yt_group_defaults(): array {
    return [
        'now'     => ['title' => 'Now class',  'subtitle' => '', 'badge' => '', 'mobileCols' => 2],
        'post'    => ['title' => 'post class', 'subtitle' => '', 'badge' => '', 'mobileCols' => 2],
        'exhibit' => ['title' => 'exhibit',    'subtitle' => '', 'badge' => '', 'mobileCols' => 2],
        'blue'    => ['title' => 'captain',    'subtitle' => '', 'badge' => '', 'mobileCols' => 2],
    ];
}

function yt_load_groups(string $rootDir): array {
    $file = rtrim($rootDir, '/\\') . '/admin/groups.php';
    $saved = is_file($file) ? @include $file : [];
    if (!is_array($saved)) $saved = [];

    $out = [];
    foreach (yt_group_defaults() as $key => $def) {
        $row = is_array($saved[$key] ?? null) ? $saved[$key] : [];
        $out[$key] = [
            'title' => trim((string)($row['title'] ?? $def['title'])) ?: $def['title'],
            'subtitle' => trim((string)($row['subtitle'] ?? $def['subtitle'])),
            'badge' => trim((string)($row['badge'] ?? $def['badge'])),
            'mobileCols' => ((int)($row['mobileCols'] ?? $def['mobileCols'])) === 1 ? 1 : 2,
        ];
    }
    return $out;
}

function yt_write_groups(string $rootDir, array $groups): bool {
    $file = rtrim($rootDir, '/\\') . '/admin/groups.php';
    return file_put_contents($file, "<?php\nreturn " . var_export($groups, true) . ";\n", LOCK_EX) !== false;
}

/*
 * 갤러리의 그룹 / 구역
 * - config에 저장된 값이 있으면 그 값
 * - 없으면 기존 갤러리 초기 배정표, 그 외 새 폴더는 now · 수업용
 */
function yt_gallery_group(string $folder, array $cfg): array {
    $group = (string)($cfg['group'] ?? '');
    $section = (string)($cfg['section'] ?? '');

    if (!in_array($group, YT_GROUPS, true)) {
        $initial = [
            'm_11' => ['now', 'class'],  'm_13' => ['now', 'class'],
            'm_09' => ['now', 'common'], 'm_06' => ['now', 'common'], 'm_05' => ['now', 'common'],
            'm_08' => ['now', 'common'], 'm_03' => ['now', 'common'], 'm_01' => ['now', 'common'],
            'c_02' => ['blue', ''], 'm_07' => ['blue', ''], 'm_02' => ['blue', ''],
            'm_04' => ['blue', ''], 'p_01' => ['blue', ''], 'p_02' => ['blue', ''],
        ];
        [$group, $section] = $initial[$folder] ?? ['now', 'class'];
    }

    if ($group === 'now') {
        if (!in_array($section, YT_SECTIONS, true)) $section = 'class';
    } else {
        $section = '';
    }
    return [$group, $section];
}

/* blue 그룹은 항상 비공개(관리자 전용) */
function yt_effective_visibility(array $cfg, string $group): string {
    if ($group === 'blue') return 'private';
    $v = (string)($cfg['visibility'] ?? 'public');
    return in_array($v, ['public', 'private'], true) ? $v : 'public';
}

/* 같은 그룹 갤러리 목록 (관리자가 아니면 공개만) */
function yt_group_galleries(array $galleries, string $group, bool $isAdmin): array {
    return array_values(array_filter($galleries, fn(array $g): bool =>
        $g['group'] === $group && ($isAdmin || $g['visibility'] === 'public')
    ));
}

function yt_ordered_galleries(string $rootDir): array {
    $file = rtrim($rootDir, '/\\') . '/admin/site-settings.php';
    $settings = is_file($file) ? @include $file : [];
    if (!is_array($settings)) $settings = [];
    return yt_apply_gallery_order(
        yt_list_galleries($rootDir),
        is_array($settings['galleryOrder'] ?? null) ? $settings['galleryOrder'] : []
    );
}

/* ==========================================================
   조회수
   - 갤러리 폴더의 views.json : {"total":N,"date":"Y-m-d","today":n}
   - 같은 브라우저는 하루(한국 시간) 1회, 관리자·검색로봇 제외
========================================================== */

function yt_today_kst(): string {
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Seoul')))->format('Y-m-d');
}

function yt_views_read(string $galleryDir): array {
    $file = rtrim($galleryDir, '/\\') . '/views.json';
    $data = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (!is_array($data)) $data = [];
    $today = ($data['date'] ?? '') === yt_today_kst() ? (int)($data['today'] ?? 0) : 0;
    return ['today' => $today, 'total' => (int)($data['total'] ?? 0)];
}

function yt_views_hit(string $galleryDir): void {
    $file = rtrim($galleryDir, '/\\') . '/views.json';
    $fp = @fopen($file, 'c+');
    if (!$fp) return;
    if (flock($fp, LOCK_EX)) {
        $raw = stream_get_contents($fp);
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) $data = [];
        $today = yt_today_kst();
        if (($data['date'] ?? '') !== $today) {
            $data['date'] = $today;
            $data['today'] = 0;
        }
        $data['today'] = (int)($data['today'] ?? 0) + 1;
        $data['total'] = (int)($data['total'] ?? 0) + 1;
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data));
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

/* 헤더 출력 전에 호출해야 함 (쿠키 설정) */
function yt_count_view(string $galleryDir, string $folder, bool $isAdmin): void {
    if ($isAdmin) return;
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|daum|yeti|bingpreview|headless/i', $ua)) return;

    $today = yt_today_kst();
    $cookie = 'ytv_' . preg_replace('/[^A-Za-z0-9_-]/', '', $folder);
    if (($_COOKIE[$cookie] ?? '') === $today) return;

    $midnight = (new DateTimeImmutable('tomorrow', new DateTimeZone('Asia/Seoul')))->getTimestamp();
    if (!headers_sent()) {
        setcookie($cookie, $today, [
            'expires' => $midnight,
            'path' => '/',
            'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
    }
    yt_views_hit($galleryDir);
}
