(() => {
  'use strict';
  const articles = window.NOWEAR_ARTICLES;
  const byId = new Map(articles.map(article => [article.id, article]));
  const $ = selector => document.querySelector(selector);
  const $$ = selector => [...document.querySelectorAll(selector)];
  const escape = value => String(value).replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
  const icon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h12v17l-6-4-6 4z"/></svg>';
  const formatDate = value => value.replaceAll('-', '.');
  const storageKey = 'nowear.saved.v1';
  let saved = new Set();
  let filter = 'all';
  let toastTimer;
  let storageAvailable = true;
  try {
    const parsed = JSON.parse(localStorage.getItem(storageKey) || '[]');
    saved = new Set(Array.isArray(parsed) ? parsed.filter(id => byId.has(id)) : []);
  } catch { storageAvailable = false; }

  const saveButton = (article, className = 'card-save') => `<button class="${className}${saved.has(article.id) ? ' saved' : ''}" data-save="${article.id}" aria-pressed="${saved.has(article.id)}" aria-label="${escape(article.title)} ${saved.has(article.id) ? '저장 해제' : '저장'}">${icon}</button>`;
  const card = article => `<article class="article-card"><div class="card-visual"><button class="card-image-button" data-open="${article.id}" aria-label="${escape(article.title)} 자세히 보기"><img src="${article.image}" alt="${escape(article.alt)}" style="object-position:${article.position}" loading="lazy" width="600" height="720"></button><span class="card-badge">${article.badge}</span>${saveButton(article)}</div><div class="card-meta"><span>${article.categoryLabel}</span><time datetime="${article.date}">${formatDate(article.date)}</time></div><h3 class="card-title"><button data-open="${article.id}">${article.title}</button></h3><p class="card-description">${article.summary}</p><div class="card-bottom"><span>${article.source}</span><button class="card-read" data-open="${article.id}">스타일 노트 읽기</button></div></article>`;
  const nextCard = article => `<article class="next-card"><button class="next-image" data-open="${article.id}" aria-label="${escape(article.title)} 자세히 보기"><img src="${article.image}" alt="${escape(article.alt)}" style="object-position:${article.position}" loading="lazy" width="500" height="600"></button><div class="next-card-content"><span class="next-season-badge">${article.badge}</span><h3 class="card-title"><button data-open="${article.id}">${article.title}</button></h3><p class="card-description">${article.summary}</p><div class="card-bottom"><button class="card-read" data-open="${article.id}">프리뷰 읽기</button>${saveButton(article,'small-save')}</div></div></article>`;
  const compactCard = article => `<div class="compact-item"><button class="compact-item-main" data-open="${article.id}"><img src="${article.image}" alt="" style="object-position:${article.position}" loading="lazy" width="73" height="87"><span><small>${article.season} · ${article.categoryLabel}</small><strong>${article.title}</strong><small>${formatDate(article.date)} · ${article.source}</small></span></button>${saveButton(article,'small-save')}</div>`;

  function renderTrends() {
    const items = articles.filter(article => !article.future && (filter === 'all' || article.categories.includes(filter)));
    $('#trendGrid').innerHTML = items.map(card).join('');
    $('#resultCount').textContent = `${items.length} EDITS`;
    $$('.filter').forEach(button => {
      const active = button.dataset.filter === filter;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', String(active));
    });
  }
  function showToast(message) {
    clearTimeout(toastTimer);
    const toast = $('#toast');
    toast.textContent = message;
    toast.classList.add('show');
    toastTimer = setTimeout(() => toast.classList.remove('show'), 2800);
  }
  function syncSaved() {
    $('#savedCount').textContent = saved.size;
    $('#savedCtaCount').textContent = saved.size;
    $('#savedButton').setAttribute('aria-label', `내 스크랩 열기, ${saved.size}개 저장됨`);
    $$('[data-save]').forEach(button => {
      const id = button.dataset.save;
      const article = byId.get(id);
      if (!article) return;
      const active = saved.has(id);
      button.classList.toggle('saved', active);
      button.setAttribute('aria-pressed', String(active));
      button.setAttribute('aria-label', `${article.title} ${active ? '저장 해제' : '저장'}`);
      if (button.classList.contains('article-save')) button.innerHTML = `${icon}${active ? '내 에디트에 저장됨' : '내 에디트에 저장'}`;
    });
  }
  function toggleSaved(id) {
    if (!byId.has(id)) return;
    const wasSaved = saved.has(id);
    if (wasSaved) saved.delete(id); else saved.add(id);
    try { localStorage.setItem(storageKey, JSON.stringify([...saved])); storageAvailable = true; }
    catch { storageAvailable = false; }
    syncSaved();
    if ($('#savedDialog').open) renderSaved();
    showToast(storageAvailable ? (wasSaved ? '내 에디트에서 삭제했습니다.' : '내 에디트에 저장했습니다.') : '현재 화면에서만 저장됩니다. 브라우저 저장 공간을 사용할 수 없어요.');
  }
  function openDialog(dialog) {
    $$('dialog[open]').forEach(open => open.close());
    dialog.showModal();
    dialog.scrollTop = 0;
  }
  function openArticle(id) {
    const article = byId.get(id);
    if (!article) return;
    const credit = article.imageSource ? `<a href="${article.imageSource}" target="_blank" rel="noopener noreferrer">${article.imageCredit}</a>` : article.imageCredit;
    $('#articleContent').innerHTML = `<div class="article-top"><img class="article-detail-image" src="${article.image}" alt="${escape(article.alt)}" style="object-position:${article.position}"><div class="article-intro"><p class="eyebrow">${article.season} · ${article.categoryLabel}</p><h2 id="articleTitle">${article.title}</h2><p class="article-summary">${article.detail}</p><p class="article-date">참고 기사 ${formatDate(article.date)} · ${article.source}</p><button class="button button-dark article-save" data-save="${article.id}" aria-pressed="false">${icon}내 에디트에 저장</button></div></div><div class="article-body"><h3>이렇게 입어보세요.</h3><ul class="styling-list">${article.tips.map(([label, tip]) => `<li><strong>${label}</strong>${tip}</li>`).join('')}</ul><div class="article-source"><p>참고한 원문<br><strong>${article.source} · ${article.sourceTitle}</strong><br>위 스타일링 팁은 NOWEAR의 응용 제안입니다.</p><a href="${article.url}" target="_blank" rel="noopener noreferrer">원문에서 더 읽기</a></div><p class="image-credit">이미지: ${credit}<br>스타일 이해를 위한 참고 이미지입니다. 해당 기사나 컬렉션의 실제 보도사진이 아닙니다.</p></div>`;
    openDialog($('#articleDialog'));
    syncSaved();
  }
  function renderSaved() {
    const items = [...saved].map(id => byId.get(id)).filter(Boolean).reverse();
    $('#savedResults').innerHTML = items.length ? items.map(compactCard).join('') : `<div class="empty-state">${icon}<h3>나만의 에디트를 시작해보세요.</h3><p>마음에 드는 트렌드의 북마크를 누르면<br>이곳에 차곡차곡 모아드릴게요.</p><button class="button button-dark" id="exploreFromSaved">트렌드 둘러보기</button></div>`;
  }
  function openSaved() { renderSaved(); openDialog($('#savedDialog')); }
  function renderSearch() {
    const query = $('#searchInput').value.toLocaleLowerCase('ko').trim();
    const terms = query.split(/\s+/).filter(Boolean);
    const items = articles.filter(article => {
      const haystack = [article.title, article.shortTitle, article.summary, article.keywords, article.season, article.categoryLabel, article.source].join(' ').toLocaleLowerCase('ko');
      return terms.every(term => haystack.includes(term));
    });
    $('#searchStatus').textContent = query ? `“${$('#searchInput').value.trim()}” 검색 결과 ${items.length}개` : '이번 에디션의 모든 스타일 노트';
    $('#searchResults').innerHTML = items.length ? items.map(compactCard).join('') : '<div class="empty-state"><h3>아직 준비되지 않은 스타일이에요.</h3><p>‘코트’, ‘데님’, ‘머플러’처럼<br>조금 더 간단한 단어로 찾아보세요.</p><button class="text-button" id="resetSearch">전체 에디트 보기</button></div>';
  }
  function openSearch() {
    $('#searchInput').value = '';
    renderSearch();
    openDialog($('#searchDialog'));
    $('#searchInput').focus();
  }
  const slides = [
    {id:'coat', badge:'THE COAT EDIT', season:'WINTER 2026', title:'새로운 겨울은,<br>더 긴 실루엣으로.',position:'65% center'},
    {id:'animal', badge:'A LITTLE WILD', season:'THE DETAILS EDIT', title:'작은 디테일,<br>선명한 존재감.',position:'center'},
    {id:'denim', badge:'DENIM, REDEFINED', season:'2027 S/S PREVIEW', title:'다음 계절을 여는,<br>데님의 새로운 비율.',position:'center'}
  ];
  function changeSlide(index) {
    const slide = slides[index];
    if (!slide) return;
    const article = byId.get(slide.id);
    $('#heroImage').src = article.image;
    $('#heroImage').alt = article.alt;
    $('#heroImage').style.objectPosition = slide.position;
    $('#heroBadge').textContent = slide.badge;
    $('#heroSeason').textContent = slide.season;
    $('#heroStoryButton').innerHTML = slide.title;
    $('#heroStoryButton').dataset.open = slide.id;
    $('#heroSave').dataset.save = slide.id;
    $$('.hero-tab').forEach(button => {
      const active = Number(button.dataset.slide) === index;
      button.classList.toggle('active',active);
      button.setAttribute('aria-pressed',String(active));
    });
    syncSaved();
  }
  const palettes = [
    {name:'CHARCOAL + CREAM',colors:['#353737','#EEE9DF'],description:'차분한 차콜에 크림 한 겹. 선명한 대비를 부드럽게 풀어보세요.'},
    {name:'BURGUNDY + DENIM BLUE',colors:['#6E2E3A','#8093A9'],description:'바랜 데님에 깊은 버건디 한 점. 가방이나 스카프로 색의 온도를 더해보세요.'},
    {name:'CHOCOLATE + DUSTY PINK',colors:['#594336','#D5C0CA'],description:'브라운의 깊이에 옅은 핑크의 가벼움을. 니트와 머플러로 시작하기 좋은 조합이에요.'}
  ];
  let paletteIndex = 0;
  function changePalette(index) {
    if (!palettes[index]) return;
    paletteIndex = index;
    $('#paletteName').textContent = palettes[index].name;
    $('#paletteDescription').textContent = palettes[index].description;
    $$('.pairing-option').forEach(button => {
      const active = Number(button.dataset.palette) === index;
      button.classList.toggle('active',active);
      button.setAttribute('aria-pressed',String(active));
    });
  }
  async function copyPalette() {
    const palette = palettes[paletteIndex];
    const text = `${palette.name}: ${palette.colors.join(' + ')}`;
    try { await navigator.clipboard.writeText(text); showToast(`복사했습니다 · ${palette.colors.join(' + ')}`); }
    catch {
      $('#infoTitle').textContent = '컬러 코드';
      $('#infoContent').innerHTML = `<p>아래 코드를 선택해서 복사해주세요.</p><p><strong>${text}</strong></p>`;
      openDialog($('#infoDialog'));
    }
  }
  function showAbout() {
    $('#infoTitle').textContent = 'ABOUT NOWEAR';
    $('#infoContent').innerHTML = '<h3>지금, 입고 싶은 것들.</h3><p>NOWEAR는 런웨이와 거리의 아이디어를 일상에서 적용할 수 있는 스타일 노트로 소개하는 독립 패션 큐레이션 웹사이트입니다.</p><p>이번 에디션은 <strong>2026년 11월 24일</strong>까지 확인한 자료를 바탕으로 구성했습니다. 지금 입는 2026 F/W와 다음 시즌의 2027 S/S 프리뷰, 2027 스타일 전망을 나누어 소개합니다.</p><h3>읽고, 고르고, 모아보세요.</h3><p>카테고리와 검색으로 관심 있는 스타일을 찾고, 북마크로 내 에디트에 저장할 수 있어요. 저장한 목록은 이 기기의 현재 브라우저에 남습니다.</p><h3>에디션 안내</h3><p>기사는 자동으로 갱신되지 않습니다. 각 상세보기에서 원문의 발행일과 출처 링크를 확인할 수 있습니다. 트렌드 요약은 원문을 참고해 새로 작성했으며, 스타일링 팁과 컬러 조합은 NOWEAR의 응용 제안입니다.</p>';
    openDialog($('#infoDialog'));
  }
  function showCredits() {
    const stock = [
      ['Laura Chouette','https://unsplash.com/photos/a-woman-walking-down-the-street-in-a-long-coat-P8BQJGV1UNs'],
      ['Dino Sabic','https://unsplash.com/photos/woman-in-black-blazer-and-blue-denim-jeans-standing-on-road-during-daytime-VIp6NQztDu8'],
      ['Dung Anh','https://unsplash.com/photos/woman-in-crop-top-and-jeans-lUJyfcMQLfA']
    ];
    $('#infoTitle').textContent = '콘텐츠·이미지 출처';
    $('#infoContent').innerHTML = `<h3>트렌드 기사</h3><p>2026.11.24 기준으로 확인한 원문입니다. 요약은 독립적으로 작성했으며 상세보기에서 스타일링 응용 제안을 함께 제공합니다.</p><ul>${articles.map(article => `<li><a href="${article.url}" target="_blank" rel="noopener noreferrer">${article.source} · ${article.sourceTitle}</a><br><small>${formatDate(article.date)}</small></li>`).join('')}</ul><h3>이미지</h3><p>코트 메인 이미지, 액세서리 정물, 튤 스커트와 머플러 이미지는 NOWEAR를 위해 AI로 제작한 스타일 참고 이미지입니다. 실제 브랜드 컬렉션 사진이 아닙니다.</p><p>스톡 사진은 <a href="https://unsplash.com/license" target="_blank" rel="noopener noreferrer">Unsplash License</a>에 따라 사용했습니다.</p><ul>${stock.map(([name,url]) => `<li><a href="${url}" target="_blank" rel="noopener noreferrer">${name} / Unsplash</a></li>`).join('')}</ul><p>NOWEAR는 위 매체 및 사진가와 제휴한 공식 서비스가 아닙니다.</p>`;
    openDialog($('#infoDialog'));
  }
  document.addEventListener('click', event => {
    const button = event.target.closest('button, a');
    if (!button) return;
    if (button.dataset.open) { openArticle(button.dataset.open); return; }
    if (button.dataset.save) { toggleSaved(button.dataset.save); return; }
    if (button.hasAttribute('data-close')) { button.closest('dialog')?.close(); return; }
    if (button.dataset.filter) { filter = button.dataset.filter; renderTrends(); return; }
    if (button.dataset.filterLink) { filter = button.dataset.filterLink; renderTrends(); $('#trends').scrollIntoView({behavior:'smooth'}); return; }
    if (button.dataset.slide !== undefined) { changeSlide(Number(button.dataset.slide)); return; }
    if (button.dataset.palette !== undefined) { changePalette(Number(button.dataset.palette)); return; }
    if (button.dataset.search) { $('#searchInput').value = button.dataset.search; renderSearch(); $('#searchInput').focus(); return; }
    if (button.id === 'exploreFromSaved') { $('#savedDialog').close(); $('#trends').scrollIntoView({behavior:'smooth'}); return; }
    if (button.id === 'resetSearch') { $('#searchInput').value = ''; renderSearch(); $('#searchInput').focus(); return; }
    if (button.classList.contains('nav-link')) { $('#mainNav').classList.remove('open'); $('#menuButton').setAttribute('aria-expanded','false'); }
  });
  $('#searchButton').addEventListener('click',openSearch);
  $('#savedButton').addEventListener('click',openSaved);
  $('#savedCta').addEventListener('click',openSaved);
  $('#searchInput').addEventListener('input',renderSearch);
  $('#copyPalette').addEventListener('click',copyPalette);
  $('#aboutButton').addEventListener('click',showAbout);
  $('#creditsButton').addEventListener('click',showCredits);
  $('#menuButton').addEventListener('click', () => {
    const open = $('#mainNav').classList.toggle('open');
    $('#menuButton').setAttribute('aria-expanded',String(open));
    $('#menuButton').setAttribute('aria-label',open ? '메뉴 닫기' : '메뉴 열기');
  });
  $$('dialog').forEach(dialog => {
    dialog.addEventListener('click',event => {
      if (event.target !== dialog) return;
      const rect = dialog.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
    });
  });
  document.addEventListener('keydown',event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') { event.preventDefault(); openSearch(); }
  });
  window.addEventListener('storage', event => {
    if (event.key !== storageKey) return;
    try { const values = JSON.parse(event.newValue || '[]'); saved = new Set(Array.isArray(values) ? values.filter(id => byId.has(id)) : []); syncSaved(); if ($('#savedDialog').open) renderSaved(); } catch { /* Keep the current selection when another tab writes invalid data. */ }
  });
  renderTrends();
  $('#nextGrid').innerHTML = articles.filter(article => article.future).map(nextCard).join('');
  syncSaved();
})();
