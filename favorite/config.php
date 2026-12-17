<?php
/* ---------------------------------------------------------
 *  즐겨찾기 바 설정
 *  사이트 루트(www)에 favorite 폴더로 올렸다면 그대로 사용하세요.
 * --------------------------------------------------------- */

// 웹에서 이 폴더에 접근하는 경로
define('KFAV_BASE_URL', '/favorite');

// 저장 위치 (data 폴더는 .htaccess로 외부 접근 차단)
define('KFAV_DATA_FILE',   __DIR__ . '/data/favorites.json');
define('KFAV_PASS_FILE',   __DIR__ . '/data/admin.pass');
define('KFAV_TOKEN_FILE',  __DIR__ . '/data/tokens.json');
define('KFAV_ICON_DIR',    __DIR__ . '/icons');

// 링크 추가 시 파비콘 자동 수집
define('KFAV_ICON_FETCH', true);

// 업로드 아이콘 최대 크기 (바이트)
define('KFAV_ICON_MAX', 512 * 1024);

// "이 브라우저 기억" 유지 기간 (일)
define('KFAV_REMEMBER_DAYS', 365);
