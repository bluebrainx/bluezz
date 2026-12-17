<?php
// ==========================================================
//  사이트 설정 파일 - FTP로 이 파일만 고치면 됩니다.
//  링크가 http 또는 / 로 시작하면 그대로, 아니면 설치 폴더 기준 주소로 사용됩니다.
// ==========================================================
$site_name    = 'BLUEzz';
$site_slogan  = 'Education Center';
$logo         = 'images/candy_128.png';          // FTP로 올린 로고 이미지 경로
$banner_title = 'Right Now';
$banner_sub   = '지금, 내 인생에서 가장 빛나는 시간';

// 상단 메뉴: [제목, 링크]  (개수 제한 없음)
$menu = [
    ['HOME',         '/'],
    ['CAUTION',     'index.php?board=notice'],
    ['화요일 오전',  'index.php?board=2026-2'],
    ['화요일 오후',  'index.php?board=2026-1'],
];

// 푸터 정보 (예시입니다. 실제 정보로 바꾸세요)
$footer_links = [
    ['Terms of service |',    '#'],
    ['Privacy policy |',     '#'],
    ['CScenter |',        '#'],
];
$footer_lines = [
    'URL : https://bluezz.co.kr',
    'Base : Keimyung College University',
];
$footer_copy  = '© 2026 BLUEzz. All rights reserved.';
