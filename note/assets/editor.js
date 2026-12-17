(function () {
  var ta = document.getElementById('content');
  // 서식 버튼: 선택한 글자 앞뒤에 코드 삽입
  var bar = document.querySelector('.toolbar');
  if (bar && ta) {
    bar.addEventListener('click', function (ev) {
      var b = ev.target.closest('button[data-open]');
      if (!b) return;
      var o = b.getAttribute('data-open'), c = b.getAttribute('data-close');
      var s = ta.selectionStart, e = ta.selectionEnd, v = ta.value;
      ta.value = v.slice(0, s) + o + v.slice(s, e) + c + v.slice(e);
      ta.focus();
      var pos = s === e ? s + o.length : e + o.length + c.length;
      ta.setSelectionRange(s === e ? pos : s + o.length, s === e ? pos : e + o.length);
    });
  }
  // 공지와 비밀글은 동시에 선택할 수 없음
  var sec = document.getElementById('is_secret'), no = document.getElementById('is_notice');
  if (sec && no) {
    sec.addEventListener('change', function () { if (sec.checked) no.checked = false; });
    no.addEventListener('change', function () { if (no.checked) sec.checked = false; });
  }
  // 중복 제출 방지: 등록 버튼 비활성화
  var f = document.getElementById('writeForm'), btn = document.getElementById('submitBtn');
  if (f && btn) {
    f.addEventListener('submit', function () {
      setTimeout(function () { btn.disabled = true; btn.textContent = '등록 중...'; }, 0);
    });
  }
  // 게시판 만들기: 관리자 게시판일 때만 '목록 표시' 옵션 보이기
  var types = document.querySelectorAll('input[name="type"]');
  var only = document.querySelectorAll('.only-notice');
  if (types.length && only.length) {
    var sync = function () {
      var v = (document.querySelector('input[name="type"]:checked') || {}).value;
      for (var i = 0; i < only.length; i++) only[i].hidden = (v !== 'notice');
    };
    for (var i = 0; i < types.length; i++) types[i].addEventListener('change', sync);
    sync();
  }
})();
