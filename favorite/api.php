<?php
/* favbar.js가 즐겨찾기 목록을 읽어가는 주소.
 * 관리자로 로그인한 브라우저에는 비공개 항목까지, 그 외에는 공개 항목만 보냅니다. */
require_once __DIR__ . '/lib.php';

$owner = kfav_is_owner();
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
if (($_GET['view'] ?? '') === 'public') $owner = false;   // 관리 화면의 "방문자 화면" 미리보기

$data = kfav_load();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Vary: Cookie');
echo json_encode([
    'settings' => $data['settings'],
    'owner'    => $owner,
    'items'    => kfav_tree($data, $owner),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
