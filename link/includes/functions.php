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
        if (in_array($folder, ['admin', 'includes'], true)) continue;
        $cfg = @include $configFile;
        if (!is_array($cfg)) continue;
        $visibility = (string)($cfg['visibility'] ?? 'public');
        if (!in_array($visibility, ['public', 'private'], true)) $visibility = 'public';

        $items[] = [
            'folder' => $folder,
            'id' => (string)($cfg['id'] ?? $folder),
            'name' => (string)($cfg['name'] ?? $folder),
            'description' => yt_display_description($cfg),
            'sourceType' => yt_source_type($cfg),
            'visibility' => $visibility,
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
