<?php
// 설정 파일 (직접 열어도 아무것도 출력되지 않음)
// ※ 관리자 비밀번호·데이터 폴더 이름은 설치(setup.php) 때 config.local.php 에 자동 저장됩니다.
return [
    'timezone'       => 'Asia/Seoul',
    // 일반 사용자가 쓸 수 없는 작성자명 (관리자 표시명 사칭 방지)
    'reserved_names' => ['BLUE', '관리자', 'admin'],
    // 게시글 입력 제한
    'pw_min'         => 4,
    'pw_max'         => 20,
    'author_max'     => 20,
    'title_max'      => 100,
    'content_max'    => 5000,
    // 스팸 방지
    'min_write_secs' => 3,      // 글쓰기 화면을 연 뒤 최소 이 시간(초)이 지나야 등록 가능
    'dup_secs'       => 10,     // 같은 작성자+제목+내용이 이 시간(초) 안에 다시 오면 무시(중복 제출 방지)
    // 잠금 (IP를 저장하지 않으므로 글 단위 / 관리자 전체 단위)
    'pw_fail_max'    => 5,      // 글 비밀번호 연속 실패 허용 횟수
    'admin_fail_max' => 3,      // 관리자 로그인 연속 실패 허용 횟수
    'lock_minutes'   => 10,     // 잠금 시간(분)
    // 저장 잠금 대기 (동시 작성 대응)
    'store_wait'     => 5.0,    // 다른 요청이 저장 중일 때 최대 기다리는 시간(초)
];
