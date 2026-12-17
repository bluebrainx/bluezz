YouTube Gallery - 폴더형 서버 버전

1. 서버 요구사항
- PHP 8.0 이상 권장
- Channel / Playlist 사용 시 PHP cURL 확장 또는 allow_url_fopen 필요
- 관리자에서 설정 저장 / 새 갤러리 생성 / 삭제를 사용하려면
  gallery 폴더와 admin/credentials.php에 PHP 쓰기 권한이 필요합니다.

2. 폴더 구조
/index.php                  일반 사용자 메인
/admin/                     중앙 관리자
/includes/                  공통 갤러리 엔진
/gallery01/                 즐겨찾기
/gallery02/                 강의용 롱폼
/gallery03/                 AI 참고자료
/gallery04/                 Shorts

각 gallery 폴더에는 다음 두 파일이 있습니다.
- index.php
- config.php     ← 해당 갤러리만의 API Key / Channel / Playlist / Manual 데이터

3. 접속 주소 예
이 전체 폴더를 https://example.com/youtube/ 에 업로드했다면:

일반 사용자 메인
https://example.com/youtube/

중앙 관리자
https://example.com/youtube/admin/

각 갤러리
https://example.com/youtube/gallery01/
https://example.com/youtube/gallery02/
https://example.com/youtube/gallery03/
https://example.com/youtube/gallery04/

각 갤러리 화면 상단에는 모든 갤러리 항목이 탭으로 표시됩니다.

4. 관리자 기본 계정
ID: admin
PASSWORD: admin1234

업로드 후 관리자 페이지 하단에서 반드시 변경하세요.

5. 관리자 저장 방식
1) /admin/ 접속
2) 왼쪽에서 갤러리 선택
3) Manual / Channel / Playlist 설정
4) '서버 파일에 저장' 클릭
5) 선택한 갤러리 폴더의 config.php가 즉시 갱신됨
6) '목록 보기 ↗' 클릭
7) 새로운 브라우저 탭에서 해당 갤러리 주소가 열림

따라서 localStorage가 아니라 서버 파일에 설정이 저장되어
다른 PC/모바일 사용자가 같은 주소로 접속해도 동일한 내용을 보게 됩니다.

6. Manual 방식
API Key 없이 사용 가능합니다.
관리자 입력 형식:
YouTube URL | 제목 | 설명

예:
https://youtu.be/VIDEO_ID | 영상 제목 | 영상 설명
https://youtube.com/shorts/VIDEO_ID | 쇼츠 제목 | 설명

실제 YouTube 썸네일이 표시됩니다.
썸네일 클릭 시 페이지를 벗어나지 않고 레이어 플레이어로 재생합니다.
썸네일 하단에는 MANUAL 같은 소스 표시는 넣지 않았습니다.

7. Channel 방식
필수:
- YouTube Data API v3 Key
- Channel ID / @Handle / 채널 URL / 채널명

처리 순서:
- UC... Channel ID면 직접 사용
- @Handle이면 channels.list(forHandle) 사용
- 일반 이름이면 search.list fallback
- Channel의 uploads playlist 확인
- playlistItems로 업로드 영상 ID 수집
- videos.list로 제목 / 설명 / 썸네일 / duration 확인

8. Playlist 방식
필수:
- YouTube Data API v3 Key
- Playlist ID 또는 Playlist URL

처리 순서:
- Playlist URL이면 list 파라미터 자동 추출
- playlistItems로 영상 ID 수집
- videos.list로 제목 / 설명 / 썸네일 / duration 확인

9. 롱폼 / Shorts
YouTube Data API에 공식 isShorts 필드가 없으므로 이 버전에서는
영상 duration 3분 이하 = Shorts 후보
영상 duration 3분 초과 = Long-form
으로 분류합니다.

10. API Key 보안
API Key는 각 gallery 폴더의 config.php에 저장됩니다.
정상적인 PHP 서버에서는 config.php를 URL로 요청해도 PHP가 실행될 뿐
소스 코드 내용이 그대로 노출되지는 않습니다.
그래도 Google Cloud Console에서 YouTube Data API v3만 허용하는 API 제한을 권장합니다.

11. 새 갤러리
관리자 왼쪽 아래 '+ 새 갤러리' 클릭
폴더명 예: gallery05

생성 시 서버에 자동으로
/gallery05/index.php
/gallery05/config.php
가 생성됩니다.
메인 사용자 페이지와 각 갤러리 상단 탭에도 자동으로 나타납니다.

12. 주의
이 버전은 PHP 서버용입니다.
GitHub Pages 같은 정적 HTML 전용 호스팅에서는 작동하지 않습니다.
PHP가 가능한 일반 웹호스팅, Apache/Nginx + PHP, 카페24 PHP 웹호스팅 등에서 사용하세요.
