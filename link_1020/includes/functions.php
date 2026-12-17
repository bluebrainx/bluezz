<?php
declare(strict_types=1);

function yt_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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

function yt_parse_playlist_id(string $input): string {
    $input = trim($input);
    if ($input === '') return '';
    $parts = @parse_url($input);
    if (is_array($parts) && !empty($parts['query'])) {
        parse_str($parts['query'], $q);
        if (!empty($q['list'])) return (string)$q['list'];
    }
    return $input;
}

function yt_api_request(string $path, array $params, string $apiKey): array {
    if ($apiKey === '') throw new RuntimeException('YouTube Data API Key가 필요합니다.');
    $params['key'] = $apiKey;
    $url = 'https://www.googleapis.com/youtube/v3/' . ltrim($path, '/') . '?' . http_build_query($params);
    $body = false;
    $status = 0;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT => 'YouTubeGallery/1.0',
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            $msg = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('YouTube API 연결 실패: ' . $msg);
        }
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $context = stream_context_create(['http' => ['timeout' => 20, 'ignore_errors' => true, 'header' => "User-Agent: YouTubeGallery/1.0\r\n"]]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) throw new RuntimeException('YouTube API 연결에 실패했습니다.');
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $status = (int)$m[1];
    } else {
        throw new RuntimeException('서버에 cURL 또는 allow_url_fopen 설정이 필요합니다.');
    }

    $data = json_decode((string)$body, true);
    if (!is_array($data)) throw new RuntimeException('YouTube API 응답을 해석할 수 없습니다.');
    if ($status >= 400 || isset($data['error'])) {
        $msg = $data['error']['message'] ?? ('YouTube API 오류 (' . $status . ')');
        throw new RuntimeException((string)$msg);
    }
    return $data;
}

function yt_resolve_channel_id(string $input, string $apiKey): string {
    $input = trim($input);
    if ($input === '') throw new RuntimeException('Channel ID / @Handle / 채널명을 입력해 주세요.');
    if (preg_match('/^UC[A-Za-z0-9_-]{20,}$/', $input)) return $input;
    if (preg_match('~youtube\.com/channel/(UC[A-Za-z0-9_-]+)~i', $input, $m)) return $m[1];

    $handle = '';
    if (preg_match('~youtube\.com/@([^/?#]+)~i', $input, $m)) $handle = '@' . $m[1];
    elseif (str_starts_with($input, '@')) $handle = $input;

    if ($handle !== '') {
        $data = yt_api_request('channels', ['part' => 'id,snippet', 'forHandle' => $handle, 'maxResults' => 1], $apiKey);
        $id = $data['items'][0]['id'] ?? '';
        if ($id !== '') return (string)$id;
    }

    $data = yt_api_request('search', ['part' => 'snippet', 'type' => 'channel', 'q' => ltrim($input, '@'), 'maxResults' => 1], $apiKey);
    $id = $data['items'][0]['snippet']['channelId'] ?? $data['items'][0]['id']['channelId'] ?? '';
    if ($id === '') throw new RuntimeException('채널을 찾지 못했습니다. UC로 시작하는 Channel ID 또는 @Handle 사용을 권장합니다.');
    return (string)$id;
}

function yt_iso_duration_seconds(string $iso): int {
    try {
        $interval = new DateInterval($iso);
        $days = $interval->days !== false ? (int)$interval->days : (int)$interval->d;
        return $days * 86400 + (int)$interval->h * 3600 + (int)$interval->i * 60 + (int)$interval->s;
    } catch (Throwable $e) {
        return 0;
    }
}

function yt_duration_label(int $seconds): string {
    $seconds = max(0, $seconds);
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
}

function yt_video_details(array $ids, string $apiKey): array {
    $map = [];
    $ids = array_values(array_unique(array_filter($ids)));

    foreach (array_chunk($ids, 50) as $chunk) {
        /*
         * Request the player part with a square max bounding box.
         * YouTube returns embedWidth/embedHeight while preserving the
         * video's display aspect ratio when that ratio is known.
         *
         * Classification:
         *   width > height  => Longform
         *   height >= width => Shorts
         *
         * Duration is still retrieved only for the visible duration label.
         * It is NOT used to classify Longform / Shorts.
         */
        $data = yt_api_request('videos', [
            'part' => 'snippet,contentDetails,status,player',
            'id' => implode(',', $chunk),
            'maxResults' => 50,
            'maxWidth' => 1920,
            'maxHeight' => 1920,
        ], $apiKey);

        foreach (($data['items'] ?? []) as $item) {
            $id = (string)($item['id'] ?? '');
            if ($id === '') continue;

            $snippet = $item['snippet'] ?? [];
            $seconds = yt_iso_duration_seconds(
                (string)($item['contentDetails']['duration'] ?? 'PT0S')
            );

            $thumbs = $snippet['thumbnails'] ?? [];
            $thumbnail =
                $thumbs['maxres']['url']
                ?? $thumbs['standard']['url']
                ?? $thumbs['high']['url']
                ?? $thumbs['medium']['url']
                ?? ('https://i.ytimg.com/vi/' . rawurlencode($id) . '/hqdefault.jpg');

            $embedWidth = (int)($item['player']['embedWidth'] ?? 0);
            $embedHeight = (int)($item['player']['embedHeight'] ?? 0);
            $aspectKnown = $embedWidth > 0 && $embedHeight > 0;

            // Square video is grouped with Shorts.
            $form = ($aspectKnown && $embedHeight >= $embedWidth)
                ? 'shorts'
                : 'long';

            $map[$id] = [
                'id' => $id,
                'title' => (string)($snippet['title'] ?? 'YouTube Video'),
                'description' => (string)($snippet['description'] ?? ''),
                'thumbnail' => (string)$thumbnail,
                'publishedAt' => (string)($snippet['publishedAt'] ?? ''),
                'durationSeconds' => $seconds,
                'duration' => $seconds > 0 ? yt_duration_label($seconds) : '',
                'form' => $form,
                'aspectWidth' => $embedWidth,
                'aspectHeight' => $embedHeight,
                'aspectRatio' => $aspectKnown ? ($embedWidth / $embedHeight) : null,
                'aspectKnown' => $aspectKnown,
                'embeddable' => (($item['status']['embeddable'] ?? true) !== false),
            ];
        }
    }

    return $map;
}

function yt_load_playlist_ids(string $playlistId, string $apiKey, int $limit): array {
    $ids = [];
    $pageToken = '';
    $limit = max(1, min(200, $limit));
    do {
        $params = ['part' => 'contentDetails', 'playlistId' => $playlistId, 'maxResults' => min(50, $limit - count($ids))];
        if ($pageToken !== '') $params['pageToken'] = $pageToken;
        $data = yt_api_request('playlistItems', $params, $apiKey);
        foreach (($data['items'] ?? []) as $item) {
            $id = (string)($item['contentDetails']['videoId'] ?? '');
            if ($id !== '') $ids[] = $id;
            if (count($ids) >= $limit) break;
        }
        $pageToken = (string)($data['nextPageToken'] ?? '');
    } while ($pageToken !== '' && count($ids) < $limit);
    return array_values(array_unique($ids));
}

function yt_load_channel_videos(array $config): array {
    $key = trim((string)($config['apiKey'] ?? ''));
    $channelInput = trim((string)($config['channel'] ?? ''));
    $limit = (int)($config['limit'] ?? 30);
    $channelId = yt_resolve_channel_id($channelInput, $key);
    $channel = yt_api_request('channels', ['part' => 'contentDetails,snippet', 'id' => $channelId, 'maxResults' => 1], $key);
    $uploads = $channel['items'][0]['contentDetails']['relatedPlaylists']['uploads'] ?? '';
    if ($uploads === '') throw new RuntimeException('채널의 Uploads Playlist를 찾지 못했습니다.');
    $ids = yt_load_playlist_ids((string)$uploads, $key, $limit);
    $details = yt_video_details($ids, $key);
    $videos = [];
    foreach ($ids as $id) if (isset($details[$id])) $videos[] = $details[$id];
    return $videos;
}

function yt_load_playlist_videos(array $config): array {
    $key = trim((string)($config['apiKey'] ?? ''));
    $playlist = yt_parse_playlist_id((string)($config['playlistId'] ?? ''));
    if ($playlist === '') throw new RuntimeException('Playlist ID 또는 URL을 입력해 주세요.');
    $ids = yt_load_playlist_ids($playlist, $key, (int)($config['limit'] ?? 30));
    $details = yt_video_details($ids, $key);
    $videos = [];
    foreach ($ids as $id) if (isset($details[$id])) $videos[] = $details[$id];
    return $videos;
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

function yt_load_manual_videos(array $config): array {
    $manual = is_array($config['manualVideos'] ?? null) ? $config['manualVideos'] : [];
    $key = trim((string)($config['apiKey'] ?? ''));

    $youtubeIds = [];
    $base = [];
    $order = [];

    foreach ($manual as $row) {
        if (!is_array($row)) continue;

        $url = trim((string)($row['url'] ?? ''));
        if ($url === '') continue;

        $videoId = yt_extract_video_id($url);

        // YouTube manual favorite.
        if ($videoId !== '') {
            $itemKey = 'youtube:' . $videoId;
            if (!isset($base[$itemKey])) $order[] = $itemKey;

            $youtubeIds[] = $videoId;
            $form = str_contains($url, '/shorts/')
                ? 'shorts'
                : (string)($row['form'] ?? 'long');

            $base[$itemKey] = [
                'id' => $videoId,
                'type' => 'youtube',
                'url' => $url,
                'host' => 'youtube.com',
                'title' => trim((string)($row['title'] ?? '')),
                'description' => trim((string)($row['description'] ?? '')),
                'text' => trim((string)($row['text'] ?? '')),
                'thumbnail' => 'https://i.ytimg.com/vi/' . rawurlencode($videoId) . '/hqdefault.jpg',
                'publishedAt' => '',
                'durationSeconds' => 0,
                'duration' => '',
                'form' => in_array($form, ['long','shorts'], true) ? $form : 'long',
                'embeddable' => true,
            ];
            continue;
        }

        // General web URL favorite.
        if (yt_is_web_url($url)) {
            $itemKey = 'url:' . sha1($url);
            if (!isset($base[$itemKey])) $order[] = $itemKey;

            $host = yt_url_host($url);
            $title = trim((string)($row['title'] ?? ''));

            $base[$itemKey] = [
                'id' => $itemKey,
                'type' => 'url',
                'url' => $url,
                'host' => $host,
                'title' => $title !== '' ? $title : $host,
                'description' => trim((string)($row['description'] ?? '')),
                'text' => trim((string)($row['text'] ?? '')),
                'thumbnail' => '',
                'publishedAt' => '',
                'durationSeconds' => 0,
                'duration' => '',
                // General URL favorites are visible under All only.
                'form' => 'link',
                'embeddable' => false,
            ];
        }
    }

    // Enrich only YouTube items when API Key is available.
    if ($key !== '' && $youtubeIds) {
        try {
            $details = yt_video_details(array_values(array_unique($youtubeIds)), $key);

            foreach ($details as $videoId => $detail) {
                $itemKey = 'youtube:' . $videoId;
                if (!isset($base[$itemKey])) continue;

                if ($base[$itemKey]['title'] === '') {
                    $base[$itemKey]['title'] = $detail['title'];
                }
                if ($base[$itemKey]['description'] === '') {
                    $base[$itemKey]['description'] = $detail['description'];
                }

                $base[$itemKey]['thumbnail'] = $detail['thumbnail'];
                $base[$itemKey]['publishedAt'] = $detail['publishedAt'];
                $base[$itemKey]['durationSeconds'] = $detail['durationSeconds'];
                $base[$itemKey]['duration'] = $detail['duration'];
                $base[$itemKey]['form'] = $detail['form'];
                $base[$itemKey]['embeddable'] = $detail['embeddable'];
                $base[$itemKey]['aspectWidth'] = $detail['aspectWidth'] ?? 0;
                $base[$itemKey]['aspectHeight'] = $detail['aspectHeight'] ?? 0;
                $base[$itemKey]['aspectRatio'] = $detail['aspectRatio'] ?? null;
                $base[$itemKey]['aspectKnown'] = $detail['aspectKnown'] ?? false;
            }
        } catch (Throwable $e) {
            // Manual YouTube favorites still work without API enrichment.
        }
    }

    $items = [];
    foreach ($order as $itemKey) {
        if (!isset($base[$itemKey])) continue;

        if (($base[$itemKey]['type'] ?? '') === 'youtube' && $base[$itemKey]['title'] === '') {
            $base[$itemKey]['title'] = 'YouTube Video';
        }

        $items[] = $base[$itemKey];
    }

    return $items;
}

function yt_load_videos(array $config): array {
    $source = (string)($config['sourceType'] ?? 'manual');

    if ($source === 'channel') {
        $videos = yt_load_channel_videos($config);
    } elseif ($source === 'playlist') {
        $videos = yt_load_playlist_videos($config);
    } else {
        $videos = yt_load_manual_videos($config);
    }

    $form = (string)($config['videoForm'] ?? 'all');
    if (in_array($form, ['long','shorts'], true)) {
        // array_filter preserves the original Manual text-field order.
        $videos = array_values(array_filter(
            $videos,
            fn($v) => ($v['form'] ?? 'long') === $form
        ));
    }

    /*
     * Manual source:
     * Always preserve the administrator text field's top-to-bottom order.
     * YouTube API enrichment may add title/date/aspect information, but it
     * must never reorder manually entered favorites.
     */
    if ($source === 'manual') {
        return $videos;
    }

    $sort = (string)($config['sort'] ?? 'latest');

    if ($sort === 'title') {
        usort(
            $videos,
            fn($a, $b) => strnatcasecmp(
                (string)($a['title'] ?? ''),
                (string)($b['title'] ?? '')
            )
        );
    } elseif ($sort === 'oldest') {
        usort(
            $videos,
            fn($a, $b) => strcmp(
                (string)($a['publishedAt'] ?? ''),
                (string)($b['publishedAt'] ?? '')
            )
        );
    } elseif ($source !== 'playlist') {
        usort(
            $videos,
            fn($a, $b) => strcmp(
                (string)($b['publishedAt'] ?? ''),
                (string)($a['publishedAt'] ?? '')
            )
        );
    }

    return $videos;
}


function yt_apply_gallery_order(array $galleries, array $order): array {
    if (!$galleries) return [];
    $order = array_values(array_unique(array_filter(array_map('strval', $order))));
    if (!$order) return array_values($galleries);

    $rank = [];
    foreach ($order as $i => $folder) {
        $rank[$folder] = $i;
    }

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
        if (in_array($folder, ['admin','includes'], true)) continue;
        $cfg = @include $configFile;
        if (!is_array($cfg)) continue;
        $visibility = (string)($cfg['visibility'] ?? 'public');
        if (!in_array($visibility, ['public', 'private'], true)) $visibility = 'public';

        $items[] = [
            'folder' => $folder,
            'id' => (string)($cfg['id'] ?? $folder),
            'name' => (string)($cfg['name'] ?? $folder),
            'description' => (string)($cfg['description'] ?? ''),
            'sourceType' => (string)($cfg['sourceType'] ?? 'manual'),
            'visibility' => $visibility,
        ];
    }
    usort($items, fn($a,$b) => strnatcasecmp($a['folder'], $b['folder']));
    return $items;
}

function yt_write_config(string $path, array $config): bool {
    $php = "<?php\nreturn " . var_export($config, true) . ";\n";
    return file_put_contents($path, $php, LOCK_EX) !== false;
}

function yt_parse_manual_text(string $text): array {
    $out = [];
    $lines = preg_split('/\R/u', $text) ?: [];

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;

        $parts = array_map('trim', explode('|', $line));
        $url = $parts[0] ?? '';

        $isYouTube = yt_extract_video_id($url) !== '';
        $isWebUrl = yt_is_web_url($url);

        if (!$isYouTube && !$isWebUrl) continue;

        $out[] = [
            'url' => $url,
            'title' => $parts[1] ?? '',
            'description' => isset($parts[2]) ? implode(' | ', array_slice($parts, 2)) : '',
            'text' => '',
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
