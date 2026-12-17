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
