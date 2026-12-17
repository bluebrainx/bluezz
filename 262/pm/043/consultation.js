(function () {
  'use strict';

  const KAKAO_URL = 'https://open.kakao.com/o/stwjymVi';
  const DESIGNS = [
    { id: 'bg-rose', title: '로즈, 깊은 명암', style: 'blackgray' },
    { id: 'bg-moth', title: '고요한 날갯짓', style: 'blackgray' },
    { id: 'bg-bust', title: '빛과 그림자, 석고상', style: 'blackgray' },
    { id: 'bg-snake', title: '뱀과 꽃의 흐름', style: 'blackgray' },
    { id: 'os-rose', title: '클래식 레드 로즈', style: 'oldschool' },
    { id: 'os-swallow', title: '자유로운 제비', style: 'oldschool' },
    { id: 'os-dagger', title: '하트 앤 대거', style: 'oldschool' },
    { id: 'os-anchor', title: '앵커, 나만의 중심', style: 'oldschool' }
  ];
  const DESIGN_MAP = new Map(DESIGNS.map((design) => [design.id, design]));
  const STYLE_LABELS = { blackgray: '블랙앤그레이', oldschool: '올드스쿨', together: '함께 정하기' };
  const SIZE_LABELS = { small: '3–5cm', medium: '6–10cm', large: '11–15cm', extra: '16cm 이상', custom: '직접 입력', together: '함께 정하기' };
  const EXAMPLE_PRICES = { small: '8–15만원', medium: '15–30만원', large: '30–50만원', extra: '50만원 이상' };
  const BUDGET_LABELS = { under10: '10만원 이하', b10to20: '10–20만원', b20to40: '20–40만원', b40to60: '40–60만원', over60: '60만원 이상', custom: '직접 입력', together: '상담 후 결정' };
  let form;
  let currentStep = 0;
  let pendingAction = null;
  let attachments = [];
  let sending = false;

  function scrollToConsultation() {
    const section = document.getElementById('consultation');
    const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (section) section.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
  }

  function emitSelection(id) {
    window.dispatchEvent(new CustomEvent('pumo:design-selected', { detail: { id: id || null } }));
  }

  function selectDesign(design) {
    const chosen = design && DESIGN_MAP.get(design.id);
    if (!chosen) return false;
    if (!form) {
      pendingAction = { type: 'design', design: chosen };
      return true;
    }
    form.elements.namedItem('designId').value = chosen.id;
    form.querySelector('input[name="designMode"][value="example"]').checked = true;
    form.querySelector('input[name="style"][value="' + chosen.style + '"]').checked = true;
    clearErrors();
    refresh();
    showStep(0, false);
    emitSelection(chosen.id);
    scrollToConsultation();
    return true;
  }

  function startCustom() {
    if (!form) {
      pendingAction = { type: 'custom' };
      return;
    }
    form.querySelector('input[name="designMode"][value="custom"]').checked = true;
    clearErrors();
    refresh();
    showStep(0, false);
    emitSelection(null);
    scrollToConsultation();
  }

  window.PumoConsult = { selectDesign: selectDesign, startCustom: startCustom, getMessage: getMessage };

  function value(name) {
    if (!form) return '';
    const item = form.elements.namedItem(name);
    return item && typeof item.value === 'string' ? item.value.trim() : '';
  }

  function data() {
    const mode = value('designMode') || 'together';
    const design = DESIGN_MAP.get(value('designId'));
    const part = value('bodyPart');
    const customPart = value('bodyCustom');
    const size = value('size') || 'together';
    const width = value('width');
    const height = value('height');
    const budget = value('budget') || 'together';
    const exactBudget = value('budgetCustom');
    return {
      style: STYLE_LABELS[value('style')] || '함께 정하기',
      body: part === '기타' ? (customPart || '직접 입력 전') : (part || '선택 전'),
      side: value('side') || '함께 정하기',
      mode: mode,
      design: mode === 'custom' ? ('주문제작' + (value('customTheme') ? ' · ' + value('customTheme') : '')) : mode === 'example' ? (design ? design.title : '예시 도안 선택 전') : '함께 정하기',
      customStory: mode === 'custom' ? value('customStory') : '',
      size: size === 'custom' ? (width && height ? '가로 ' + width + ' × 세로 ' + height + 'cm' : '직접 입력 전') : (SIZE_LABELS[size] || '함께 정하기'),
      examplePrice: EXAMPLE_PRICES[size] || '상담 후 안내',
      budget: budget === 'custom' ? (exactBudget ? Number(exactBudget).toLocaleString('ko-KR') + '만원' : '직접 입력 전') : (BUDGET_LABELS[budget] || '상담 후 결정'),
      nickname: value('nickname'),
      date: value('preferredDate'),
      request: value('request')
    };
  }

  function getMessage() {
    const d = data();
    const lines = [
      '안녕하세요, PUMO TATTOO 상담을 받고 싶어요.',
      '',
      '[원하는 타투]',
      '스타일: ' + d.style,
      '부위: ' + d.body,
      '방향: ' + d.side,
      '도안: ' + d.design,
      '크기: ' + d.size,
      '희망 예산: ' + d.budget
    ];
    if (d.customStory) lines.push('', '[주문제작 아이디어]', d.customStory);
    if (d.nickname) lines.push('', '이름 / 닉네임: ' + d.nickname);
    if (d.date) lines.push('희망 날짜: ' + d.date + ' (가능 여부 상담)');
    if (d.request) lines.push('', '[추가 요청]', d.request);
    if (attachments.length) {
      lines.push('', '[참고 이미지]', attachments.map((item) => item.file.name).join(', '), '위 참고 이미지는 채팅창에 별도로 첨부하겠습니다.');
    }
    lines.push('', '사이트의 예시 금액은 참고했으며, 최종 견적과 일정은 상담으로 확인하고 싶어요.');
    return lines.join('\n');
  }

  function init() {
    const mount = document.getElementById('consult-form');
    const summary = document.getElementById('consult-summary');
    if (!mount || !summary || form) return;
    const designOptions = DESIGNS.map((design) => '<option value="' + design.id + '">' + design.title + ' · ' + STYLE_LABELS[design.style] + '</option>').join('');

    mount.innerHTML = `
      <form id="pumo-consultation-form" novalidate>
        <nav class="form-progress" aria-label="상담 작성 단계">
          <button class="step-button" type="button" data-step="0" aria-controls="consult-step-0" aria-current="step"><span class="step-number" aria-hidden="true">1</span>부위와 도안</button>
          <button class="step-button" type="button" data-step="1" aria-controls="consult-step-1"><span class="step-number" aria-hidden="true">2</span>크기와 예산</button>
          <button class="step-button" type="button" data-step="2" aria-controls="consult-step-2"><span class="step-number" aria-hidden="true">3</span>나의 이야기</button>
        </nav>

        <section id="consult-step-0" class="form-panel" aria-labelledby="consult-step-title-0">
          <h3 id="consult-step-title-0" tabindex="-1">어떤 타투를 생각하고 있나요?</h3>
          <p class="field-hint">아직 정하지 못한 부분은 ‘함께 정하기’를 선택해 주세요.</p>
          <fieldset class="field">
            <legend class="field-label">관심 있는 스타일</legend>
            <div class="choice-grid style-choices">
              <label class="choice-chip"><input type="radio" name="style" value="blackgray"><span>블랙앤그레이</span></label>
              <label class="choice-chip"><input type="radio" name="style" value="oldschool"><span>올드스쿨</span></label>
              <label class="choice-chip selected"><input type="radio" name="style" value="together" checked><span>함께 정하기</span></label>
            </div>
          </fieldset>
          <div class="field-row">
            <div class="field">
              <label class="field-label" for="consult-body">원하는 부위</label>
              <select class="form-select" id="consult-body" name="bodyPart" aria-describedby="consult-body-error">
                <option value="">부위를 선택해 주세요</option>
                <option value="함께 정하기">함께 정하기</option><option>팔</option><option>손목</option><option>어깨</option><option>등</option><option>가슴</option><option>다리</option><option>발목</option><option>기타</option>
              </select>
              <p class="form-error" id="consult-body-error" hidden></p>
            </div>
            <div class="field">
              <label class="field-label" for="consult-side">방향</label>
              <select class="form-select" id="consult-side" name="side">
                <option>함께 정하기</option><option>왼쪽</option><option>오른쪽</option><option>중앙</option><option>양쪽</option>
              </select>
            </div>
          </div>
          <div class="field" id="consult-body-custom-wrap" hidden>
            <label class="field-label" for="consult-body-custom">부위를 직접 적어 주세요</label>
            <input class="form-input" id="consult-body-custom" name="bodyCustom" type="text" maxlength="100" placeholder="예: 왼쪽 팔 안쪽, 쇄골 아래" aria-describedby="consult-body-custom-error">
            <p class="form-error" id="consult-body-custom-error" hidden></p>
          </div>
          <fieldset class="field">
            <legend class="field-label">도안은 어떻게 준비할까요?</legend>
            <div class="choice-grid design-choices">
              <label class="design-option selected"><input type="radio" name="designMode" value="example" checked><span><strong>예시 도안</strong><small>마음에 드는 도안을 바탕으로</small></span></label>
              <label class="design-option"><input type="radio" name="designMode" value="custom"><span><strong>주문제작</strong><small>내 이야기를 새로운 도안으로</small></span></label>
              <label class="design-option"><input type="radio" name="designMode" value="together"><span><strong>함께 정하기</strong><small>상담하면서 천천히 결정</small></span></label>
            </div>
          </fieldset>
          <div class="field" id="consult-example-wrap">
            <label class="field-label" for="consult-design">원하는 예시 도안</label>
            <select class="form-select" id="consult-design" name="designId" aria-describedby="consult-design-hint consult-design-error">
              <option value="">도안을 선택해 주세요</option>${designOptions}
            </select>
            <p class="field-hint" id="consult-design-hint">위 도안 갤러리에서 선택해도 여기에 반영돼요.</p>
            <p class="form-error" id="consult-design-error" hidden></p>
          </div>
          <div id="consult-custom-wrap" hidden>
            <div class="field">
              <label class="field-label" for="consult-custom-theme">주문제작 소재 · 주제</label>
              <input class="form-input" id="consult-custom-theme" name="customTheme" type="text" maxlength="120" placeholder="예: 반려견과 장미, 나를 닮은 나비" aria-describedby="consult-custom-error">
            </div>
            <div class="field">
              <label class="field-label" for="consult-custom-story">어떤 느낌을 담고 싶나요?</label>
              <textarea class="form-textarea" id="consult-custom-story" name="customStory" rows="4" maxlength="1500" placeholder="담고 싶은 의미, 원하는 분위기, 꼭 들어갔으면 하는 요소를 편하게 적어 주세요." aria-describedby="consult-custom-hint consult-custom-error"></textarea>
              <p class="field-hint" id="consult-custom-hint">소재 또는 설명 중 하나만 적어도 괜찮아요.</p>
              <p class="form-error" id="consult-custom-error" hidden></p>
            </div>
          </div>
          <div class="form-actions"><button class="btn btn-dark" type="button" data-next="1">크기와 예산 정하기</button></div>
        </section>

        <section id="consult-step-1" class="form-panel" aria-labelledby="consult-step-title-1" hidden>
          <h3 id="consult-step-title-1" tabindex="-1">크기와 예산을 알려 주세요.</h3>
          <p class="field-hint">대략적인 범위만 정해도 상담을 시작할 수 있어요.</p>
          <div class="field">
            <label class="field-label" for="consult-size">원하는 크기</label>
            <select class="form-select" id="consult-size" name="size">
              <option value="together">함께 정하기</option><option value="small">3–5cm · 작은 포인트</option><option value="medium">6–10cm · 손바닥 안쪽 정도</option><option value="large">11–15cm · 존재감 있는 크기</option><option value="extra">16cm 이상 · 큰 작업</option><option value="custom">직접 입력</option>
            </select>
          </div>
          <div class="field" id="consult-size-custom-wrap" hidden>
            <span class="field-label">정확한 크기 (cm)</span>
            <div class="field-row">
              <div><label class="field-hint" for="consult-width">가로</label><input class="form-input" id="consult-width" name="width" type="number" min="1" max="200" step="0.1" inputmode="decimal" placeholder="예: 5" aria-describedby="consult-size-error"></div>
              <div><label class="field-hint" for="consult-height">세로</label><input class="form-input" id="consult-height" name="height" type="number" min="1" max="200" step="0.1" inputmode="decimal" placeholder="예: 8" aria-describedby="consult-size-error"></div>
            </div>
            <p class="form-error" id="consult-size-error" hidden></p>
          </div>
          <div class="form-example-price" aria-live="polite"><span>선택한 크기의 예시 금액</span><strong id="consult-inline-price">상담 후 안내</strong><p class="field-hint">상담용 예시 · 최종 견적은 도안·부위·작업 난이도 확인 후 안내해요.</p></div>
          <div class="field">
            <label class="field-label" for="consult-budget">희망 예산</label>
            <select class="form-select" id="consult-budget" name="budget">
              <option value="together">상담 후 결정</option><option value="under10">10만원 이하</option><option value="b10to20">10–20만원</option><option value="b20to40">20–40만원</option><option value="b40to60">40–60만원</option><option value="over60">60만원 이상</option><option value="custom">직접 입력</option>
            </select>
            <p class="field-hint">희망 예산은 상담을 위한 정보이며 확정 금액이 아니에요.</p>
          </div>
          <div class="field" id="consult-budget-custom-wrap" hidden>
            <label class="field-label" for="consult-budget-custom">예산 직접 입력 (만원)</label>
            <input class="form-input" id="consult-budget-custom" name="budgetCustom" type="number" min="1" max="10000" step="0.1" inputmode="decimal" placeholder="예: 25" aria-describedby="consult-budget-error">
            <p class="form-error" id="consult-budget-error" hidden></p>
          </div>
          <div class="form-actions"><button class="btn btn-light" type="button" data-prev="0">이전</button><button class="btn btn-dark" type="button" data-next="2">요청사항 적기</button></div>
        </section>

        <section id="consult-step-2" class="form-panel" aria-labelledby="consult-step-title-2" hidden>
          <h3 id="consult-step-title-2" tabindex="-1">마지막으로, 당신의 이야기를.</h3>
          <p class="field-hint">이 단계는 모두 선택 사항이에요. 궁금한 점을 편하게 남겨 주세요.</p>
          <div class="field-row">
            <div class="field"><label class="field-label" for="consult-nickname">이름 또는 닉네임 <span class="field-optional">선택</span></label><input class="form-input" id="consult-nickname" name="nickname" type="text" maxlength="40" autocomplete="nickname" placeholder="어떻게 불러드릴까요?"></div>
            <div class="field"><label class="field-label" for="consult-date">희망 날짜 <span class="field-optional">선택</span></label><input class="form-input" id="consult-date" name="preferredDate" type="date" aria-describedby="consult-date-hint consult-date-error"><p class="field-hint" id="consult-date-hint">예약 확정은 상담 후 안내해요.</p><p class="form-error" id="consult-date-error" hidden></p></div>
          </div>
          <div class="field"><label class="field-label" for="consult-request">추가 요청 · 궁금한 점 <span class="field-optional">선택</span></label><textarea class="form-textarea" id="consult-request" name="request" rows="5" maxlength="2000" placeholder="첫 타투라서 고민되는 점, 기존 타투와의 연결, 원하시는 컬러나 일정 등을 자유롭게 적어 주세요."></textarea></div>
          <div class="field">
            <span class="field-label">참고 이미지 <span class="field-optional">선택</span></span>
            <label class="upload-zone" for="consult-images"><span class="upload-plus" aria-hidden="true">+</span><strong>참고 이미지 추가하기</strong><span>JPG · PNG · WebP / 최대 3장, 각 8MB</span><input id="consult-images" name="images" type="file" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="consult-upload-hint consult-upload-error"></label>
            <div class="upload-previews" id="consult-upload-previews"></div>
            <p class="field-hint" id="consult-upload-hint">여기서는 미리보기만 제공해요. 참고 이미지는 카카오톡에서 직접 첨부해 주세요.</p>
            <p class="form-error" id="consult-upload-error" role="status" hidden></p>
          </div>
          <p class="consult-send-hint">아래 버튼을 누르면 상담 내용이 복사되고 카카오톡이 열려요.<br>채팅창에 내용을 붙여넣고, 참고 이미지도 함께 보내 주세요.</p>
          <div class="form-actions"><button class="btn btn-light" type="button" data-prev="1">이전</button><button class="btn btn-dark" id="consult-send" type="submit">내용 복사하고 카카오톡 열기</button></div>
        </section>
      </form>`;

    summary.innerHTML = `
      <p class="summary-kicker">YOUR TATTOO NOTE</p>
      <h3 class="summary-title">나의 상담 노트</h3>
      <div class="summary-design"><span>선택한 도안</span><strong id="consult-summary-design">예시 도안 선택 전</strong></div>
      <dl class="summary-list">
        <div><dt>스타일</dt><dd id="consult-summary-style">함께 정하기</dd></div>
        <div><dt>부위</dt><dd id="consult-summary-body">선택 전</dd></div>
        <div><dt>방향</dt><dd id="consult-summary-side">함께 정하기</dd></div>
        <div><dt>크기</dt><dd id="consult-summary-size">함께 정하기</dd></div>
        <div><dt>희망 예산</dt><dd id="consult-summary-budget">상담 후 결정</dd></div>
        <div><dt>참고 이미지</dt><dd id="consult-summary-files">없음</dd></div>
      </dl>
      <div class="summary-price"><span>크기 기준 예시 금액</span><strong id="consult-summary-price">상담 후 안내</strong></div>
      <p class="summary-note">상담용 예시 금액이에요. 최종 견적은 도안·부위·작업 난이도를 확인한 뒤 안내합니다.</p>
      <div class="summary-actions"><button class="btn btn-light" id="consult-copy" type="button">상담 내용만 복사하기</button><a class="btn btn-light consult-kakao-fallback" id="consult-kakao-fallback" href="${KAKAO_URL}" target="_blank" rel="noopener noreferrer" hidden>카카오톡 열기</a></div>
      <p class="summary-note consult-status" id="consult-status" role="status" aria-live="polite">작성한 내용을 복사해 카카오톡 채팅창에 붙여넣어 주세요.</p>
      <dialog class="copy-dialog" id="consult-copy-dialog" aria-labelledby="consult-copy-title" aria-describedby="consult-copy-description">
        <div class="copy-dialog-content">
          <h3 id="consult-copy-title">상담 내용을 직접 복사해 주세요</h3>
          <p id="consult-copy-description">자동 복사를 사용할 수 없어요. 아래 내용을 선택해 복사한 뒤 카카오톡에 붙여넣어 주세요.</p>
          <label class="field-label" for="consult-copy-text">복사할 상담 내용</label>
          <textarea class="form-textarea" id="consult-copy-text" rows="12" readonly></textarea>
          <div class="form-actions"><button class="btn btn-light" id="consult-select-text" type="button">전체 선택</button><a class="btn btn-dark" href="${KAKAO_URL}" target="_blank" rel="noopener noreferrer">카카오톡 열기</a><button class="btn btn-light" id="consult-close-dialog" type="button">닫기</button></div>
        </div>
      </dialog>`;

    form = document.getElementById('pumo-consultation-form');
    const now = new Date();
    const today = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-');
    document.getElementById('consult-date').min = today;

    form.addEventListener('input', function (event) {
      if (event.target.type === 'file') return;
      clearFieldError(event.target);
      refresh();
    });
    form.addEventListener('change', function (event) {
      const target = event.target;
      if (target.name === 'images') {
        handleFiles(target.files);
        target.value = '';
        return;
      }
      if (target.name === 'designId') {
        const chosen = DESIGN_MAP.get(target.value);
        if (chosen) form.querySelector('input[name="style"][value="' + chosen.style + '"]').checked = true;
      }
      refresh();
      if (target.name === 'designId' || target.name === 'designMode') emitSelection(value('designMode') === 'example' ? value('designId') : null);
    });
    form.addEventListener('click', function (event) {
      const next = event.target.closest('[data-next]');
      const prev = event.target.closest('[data-prev]');
      const step = event.target.closest('[data-step]');
      if (next && validateStep(currentStep)) showStep(Number(next.dataset.next), true);
      if (prev) showStep(Number(prev.dataset.prev), true);
      if (step) {
        const destination = Number(step.dataset.step);
        if (destination <= currentStep) showStep(destination, true);
        else {
          for (let i = 0; i < destination; i += 1) {
            if (!validateStep(i)) return;
          }
          showStep(destination, true);
        }
      }
    });
    form.addEventListener('submit', sendToKakao);
    document.getElementById('consult-copy').addEventListener('click', copyOnly);
    document.getElementById('consult-select-text').addEventListener('click', function () {
      const field = document.getElementById('consult-copy-text');
      field.focus();
      field.select();
      field.setSelectionRange(0, field.value.length);
    });
    document.getElementById('consult-close-dialog').addEventListener('click', function () {
      document.getElementById('consult-copy-dialog').close();
    });
    window.addEventListener('beforeunload', function () {
      attachments.forEach((item) => URL.revokeObjectURL(item.url));
    });
    refresh();
    if (pendingAction) {
      const action = pendingAction;
      pendingAction = null;
      if (action.type === 'custom') startCustom();
      else selectDesign(action.design);
    }
  }

  function refresh() {
    if (!form) return;
    document.getElementById('consult-body-custom-wrap').hidden = value('bodyPart') !== '기타';
    document.getElementById('consult-example-wrap').hidden = value('designMode') !== 'example';
    document.getElementById('consult-custom-wrap').hidden = value('designMode') !== 'custom';
    document.getElementById('consult-size-custom-wrap').hidden = value('size') !== 'custom';
    document.getElementById('consult-budget-custom-wrap').hidden = value('budget') !== 'custom';
    form.querySelectorAll('.choice-chip, .design-option').forEach(function (label) {
      const radio = label.querySelector('input[type="radio"]');
      label.classList.toggle('selected', Boolean(radio && radio.checked));
    });
    const d = data();
    ['design', 'style', 'body', 'side', 'size', 'budget'].forEach(function (key) {
      document.getElementById('consult-summary-' + key).textContent = d[key];
    });
    document.getElementById('consult-summary-price').textContent = d.examplePrice;
    document.getElementById('consult-inline-price').textContent = d.examplePrice;
    document.getElementById('consult-summary-files').textContent = attachments.length ? attachments.length + '장 · 채팅에서 첨부' : '없음';
  }

  function showStep(index, focus) {
    if (!form || index < 0 || index > 2) return;
    currentStep = index;
    form.querySelectorAll('.form-panel').forEach(function (panel, i) { panel.hidden = i !== index; });
    form.querySelectorAll('.step-button').forEach(function (button, i) {
      if (i === index) button.setAttribute('aria-current', 'step');
      else button.removeAttribute('aria-current');
      button.classList.toggle('completed', i < index);
    });
    if (focus) {
      const heading = document.getElementById('consult-step-title-' + index);
      heading.focus({ preventScroll: true });
      const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      form.querySelector('.form-progress').scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
    }
  }

  function clearErrors() {
    if (!form) return;
    form.querySelectorAll('.form-error:not(#consult-upload-error)').forEach(function (error) { error.hidden = true; error.textContent = ''; });
    form.querySelectorAll('[aria-invalid]').forEach(function (field) { field.removeAttribute('aria-invalid'); });
  }

  function clearFieldError(field) {
    field.removeAttribute('aria-invalid');
    const described = (field.getAttribute('aria-describedby') || '').split(' ');
    described.forEach(function (id) {
      const element = document.getElementById(id);
      if (element && element.classList.contains('form-error')) { element.hidden = true; element.textContent = ''; }
    });
  }

  function fail(step, fieldId, errorId, message) {
    showStep(step, false);
    const field = document.getElementById(fieldId);
    const error = document.getElementById(errorId);
    error.textContent = message;
    error.hidden = false;
    field.setAttribute('aria-invalid', 'true');
    field.focus();
    return false;
  }

  function validNumber(str, min, max) {
    const number = Number(str);
    return str !== '' && Number.isFinite(number) && number >= min && number <= max;
  }

  function validateStep(step) {
    if (step === 0) {
      if (!value('bodyPart')) return fail(0, 'consult-body', 'consult-body-error', '원하는 부위 또는 ‘함께 정하기’를 선택해 주세요.');
      if (value('bodyPart') === '기타' && !value('bodyCustom')) return fail(0, 'consult-body-custom', 'consult-body-custom-error', '원하는 부위를 적어 주세요.');
      if (value('designMode') === 'example' && !DESIGN_MAP.has(value('designId'))) return fail(0, 'consult-design', 'consult-design-error', '예시 도안을 선택하거나 ‘함께 정하기’를 선택해 주세요.');
      if (value('designMode') === 'custom' && !value('customTheme') && !value('customStory')) return fail(0, 'consult-custom-theme', 'consult-custom-error', '떠올리는 소재나 원하는 분위기를 한 가지 이상 적어 주세요.');
    }
    if (step === 1) {
      if (value('size') === 'custom' && !validNumber(value('width'), 1, 200)) return fail(1, 'consult-width', 'consult-size-error', '가로 크기를 1–200cm 사이의 숫자로 적어 주세요.');
      if (value('size') === 'custom' && !validNumber(value('height'), 1, 200)) return fail(1, 'consult-height', 'consult-size-error', '세로 크기를 1–200cm 사이의 숫자로 적어 주세요.');
      if (value('budget') === 'custom' && !validNumber(value('budgetCustom'), 1, 10000)) return fail(1, 'consult-budget-custom', 'consult-budget-error', '희망 예산을 1–10,000만원 사이의 숫자로 적어 주세요.');
    }
    if (step === 2 && value('preferredDate')) {
      const dateField = document.getElementById('consult-date');
      if (!dateField.validity.valid) return fail(2, 'consult-date', 'consult-date-error', '오늘 이후의 희망 날짜를 선택해 주세요.');
    }
    return true;
  }

  function handleFiles(fileList) {
    const errors = [];
    Array.from(fileList || []).forEach(function (file) {
      const isAllowed = ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || (!file.type && /\.(jpe?g|png|webp)$/i.test(file.name));
      if (!isAllowed) { errors.push(file.name + ': JPG, PNG, WebP 파일만 선택할 수 있어요.'); return; }
      if (file.size > 8 * 1024 * 1024) { errors.push(file.name + ': 각 파일은 8MB 이하여야 해요.'); return; }
      if (attachments.some((item) => item.file.name === file.name && item.file.size === file.size && item.file.lastModified === file.lastModified)) return;
      if (attachments.length >= 3) { errors.push('이미지는 최대 3장까지 선택할 수 있어요.'); return; }
      attachments.push({ id: Date.now().toString(36) + Math.random().toString(36).slice(2, 8), file: file, url: URL.createObjectURL(file) });
    });
    const error = document.getElementById('consult-upload-error');
    error.textContent = Array.from(new Set(errors)).join(' ');
    error.hidden = !errors.length;
    renderAttachments();
    refresh();
  }

  function renderAttachments() {
    const container = document.getElementById('consult-upload-previews');
    container.replaceChildren();
    attachments.forEach(function (item) {
      const wrapper = document.createElement('div');
      wrapper.className = 'upload-item';
      const img = document.createElement('img');
      img.src = item.url;
      img.alt = item.file.name + ' 미리보기';
      const caption = document.createElement('span');
      caption.textContent = item.file.name;
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'upload-remove';
      remove.textContent = '삭제';
      remove.setAttribute('aria-label', item.file.name + ' 삭제');
      remove.addEventListener('click', function () {
        URL.revokeObjectURL(item.url);
        attachments = attachments.filter((other) => other.id !== item.id);
        renderAttachments();
        refresh();
        document.getElementById('consult-images').focus();
      });
      wrapper.append(img, caption, remove);
      container.append(wrapper);
    });
  }

  async function writeClipboard(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      try { await navigator.clipboard.writeText(text); return true; } catch (error) { /* Try a user-gesture-compatible fallback. */ }
    }
    const previous = document.activeElement;
    const buffer = document.createElement('textarea');
    buffer.value = text;
    buffer.setAttribute('readonly', '');
    buffer.style.position = 'fixed';
    buffer.style.left = '-9999px';
    buffer.style.top = '0';
    document.body.append(buffer);
    buffer.focus();
    buffer.select();
    buffer.setSelectionRange(0, buffer.value.length);
    let copied = false;
    try { copied = document.execCommand('copy') === true; } catch (error) { copied = false; }
    buffer.remove();
    if (previous && typeof previous.focus === 'function') previous.focus({ preventScroll: true });
    return copied;
  }

  function manualCopy(text) {
    const dialog = document.getElementById('consult-copy-dialog');
    const field = document.getElementById('consult-copy-text');
    field.value = text;
    if (!dialog.open) dialog.showModal();
    field.focus();
    field.select();
  }

  async function copyOnly() {
    const button = document.getElementById('consult-copy');
    button.disabled = true;
    const message = getMessage();
    const copied = await writeClipboard(message);
    document.getElementById('consult-status').textContent = copied ? '상담 내용을 복사했어요. 카카오톡에 붙여넣어 주세요.' : '자동 복사를 사용할 수 없어요. 열린 창에서 내용을 직접 복사해 주세요.';
    if (!copied) manualCopy(message);
    button.disabled = false;
  }

  async function sendToKakao(event) {
    event.preventDefault();
    if (sending) return;
    if (currentStep < 2) {
      if (validateStep(currentStep)) showStep(currentStep + 1, true);
      return;
    }
    clearErrors();
    for (let i = 0; i < 3; i += 1) if (!validateStep(i)) return;
    const message = getMessage();
    const button = document.getElementById('consult-send');
    sending = true;
    button.disabled = true;
    button.textContent = '상담 내용을 준비하고 있어요';
    // Begin the clipboard request while this page still has focus and the click
    // gesture is active. Open the destination tab before the first await.
    const copyRequest = writeClipboard(message);
    let popup = null;
    try {
      popup = window.open('about:blank', '_blank');
      if (popup) {
        popup.opener = null;
        popup.document.title = '카카오톡 상담 준비';
        popup.document.body.textContent = '상담 내용을 복사한 뒤 카카오톡으로 이동합니다.';
      }
    } catch (error) { popup = null; }
    const copied = await copyRequest;
    const status = document.getElementById('consult-status');
    const fallback = document.getElementById('consult-kakao-fallback');
    if (copied) {
      let opened = false;
      if (popup && !popup.closed) {
        try { popup.location.replace(KAKAO_URL); opened = true; } catch (error) { try { popup.close(); } catch (closeError) { /* No window remains to close. */ } }
      }
      fallback.hidden = opened;
      status.textContent = opened ? '상담 내용을 복사했어요. 열린 카카오톡 채팅창에 붙여넣어 주세요. 참고 이미지는 직접 첨부해 주세요.' : '상담 내용을 복사했어요. ‘카카오톡 열기’를 눌러 채팅창에 붙여넣어 주세요.';
    } else {
      if (popup && !popup.closed) popup.close();
      status.textContent = '자동 복사를 사용할 수 없어요. 열린 창에서 상담 내용을 직접 복사해 주세요.';
      manualCopy(message);
    }
    sending = false;
    button.disabled = false;
    button.textContent = '내용 복사하고 카카오톡 열기';
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
  else init();
})();
