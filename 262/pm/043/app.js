(() => {
  'use strict';
  const designs = [
    {id:'bg-rose', title:'로즈, 깊은 명암', style:'blackgray', position:'0% 0%', size:'6–10 cm', price:'15–30만원', description:'꽃잎의 겹과 빛의 방향을 부드러운 명암으로 표현한 장미. 섬세한 분위기를 좋아하신다면 이 도안으로 이야기를 시작해 보세요.'},
    {id:'os-rose', title:'클래식 레드 로즈', style:'oldschool', position:'0% 0%', size:'6–10 cm', price:'15–30만원', description:'또렷한 검은 선과 깊은 붉은색의 조합. 올드스쿨 특유의 간결한 형태와 선명한 인상을 담은 장미 도안입니다.'},
    {id:'bg-moth', title:'고요한 날갯짓', style:'blackgray', position:'100% 0%', size:'6–10 cm', price:'15–30만원', description:'대칭을 이루는 날개와 작은 패턴을 검정과 회색으로 표현했습니다. 전체 비율과 디테일은 원하는 부위에 맞춰 상담할 수 있어요.'},
    {id:'os-swallow', title:'자유로운 제비', style:'oldschool', position:'100% 0%', size:'6–10 cm', price:'15–30만원', description:'펼쳐진 날개와 곡선이 만드는 경쾌한 움직임. 전통적인 올드스쿨의 선과 절제된 색으로 표현한 제비입니다.'},
    {id:'bg-bust', title:'빛과 그림자, 석고상', style:'blackgray', position:'0% 100%', size:'11–15 cm', price:'30–50만원', description:'조각의 입체감과 질감을 명암으로 담은 블랙앤그레이 예시입니다. 선의 밀도와 크기를 함께 정하며 구체화할 수 있습니다.'},
    {id:'os-dagger', title:'하트 앤 대거', style:'oldschool', position:'0% 100%', size:'11–15 cm', price:'30–50만원', description:'하트와 단검의 대비가 인상적인 올드스쿨 조합. 자신만의 의미를 더하거나 색 배치를 바꾸는 방향으로 상담할 수 있습니다.'},
    {id:'bg-snake', title:'뱀과 꽃의 흐름', style:'blackgray', position:'100% 100%', size:'11–15 cm', price:'30–50만원', description:'유연한 곡선과 꽃의 디테일이 자연스럽게 이어지는 도안입니다. 부위에 따른 흐름과 전체 길이를 상담에서 조정해 보세요.'},
    {id:'os-anchor', title:'앵커, 나만의 중심', style:'oldschool', position:'100% 100%', size:'6–10 cm', price:'15–30만원', description:'닻과 로프, 작은 장미를 또렷한 선으로 묶었습니다. 클래식한 올드스쿨 형태를 좋아하는 분들을 위한 스타일 예시입니다.'}
  ];
  const styleName = s => s === 'blackgray' ? 'BLACK & GRAY' : 'OLD SCHOOL';
  const styleKorean = s => s === 'blackgray' ? '블랙앤그레이' : '올드스쿨';
  const assetPath = s => s === 'blackgray' ? './assets/black-gray-sheet.png' : './assets/old-school-sheet.png';
  const grid = document.getElementById('design-grid');
  let selectedId = '';
  let currentFilter = 'all';
  let modalDesign = null;
  const dialog = document.getElementById('design-dialog');
  const toast = document.getElementById('toast');
  let toastTimer;

  function showToast(message) {
    toast.textContent = message;
    toast.classList.add('visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.remove('visible'), 4000);
  }
  window.PumoToast = showToast;

  function renderGallery() {
    const filtered = designs.filter(d => currentFilter === 'all' || currentFilter === d.style);
    grid.replaceChildren();
    filtered.forEach(d => {
      const card = document.createElement('article');
      card.className = `design-card${selectedId === d.id ? ' is-selected' : ''}`;
      card.dataset.designId = d.id;
      const imageButton = document.createElement('button');
      imageButton.type = 'button';
      imageButton.className = 'design-image-button';
      imageButton.setAttribute('aria-label', `${d.title} 도안 크게 보기`);
      const art = document.createElement('span');
      art.className = `artwork art-${d.style}`;
      art.style.backgroundImage = `url('${assetPath(d.style)}')`;
      art.style.backgroundPosition = d.position;
      art.setAttribute('role', 'img');
      art.setAttribute('aria-label', `${styleKorean(d.style)} ${d.title} 예시 도안`);
      const mark = document.createElement('span');
      mark.className = 'design-selected-mark';
      mark.textContent = '선택한 도안';
      const zoom = document.createElement('span');
      zoom.className = 'zoom-mark';
      zoom.textContent = '+';
      zoom.setAttribute('aria-hidden','true');
      imageButton.append(art, mark, zoom);
      imageButton.addEventListener('click', () => openDesign(d));
      const info = document.createElement('div');
      info.className = 'design-info';
      const eyebrow = document.createElement('p');
      eyebrow.className = 'design-style';
      eyebrow.textContent = styleName(d.style);
      const h3 = document.createElement('h3');
      h3.textContent = d.title;
      const meta = document.createElement('p');
      meta.className = 'design-meta';
      meta.textContent = `${d.size} · ${d.price} 예시`;
      const select = document.createElement('button');
      select.type = 'button';
      select.className = 'design-select';
      select.setAttribute('aria-label',`${d.title} 도안으로 상담하기`);
      select.textContent = selectedId === d.id ? '상담에 담긴 도안' : '이 도안으로 상담';
      select.addEventListener('click', () => chooseDesign(d));
      info.append(eyebrow,h3,meta,select);
      card.append(imageButton,info);
      grid.append(card);
    });
  }
  function openDesign(d) {
    modalDesign = d;
    const art = document.getElementById('dialog-design-art');
    art.style.backgroundImage = `url('${assetPath(d.style)}')`;
    art.style.backgroundPosition = d.position;
    art.setAttribute('aria-label',`${styleKorean(d.style)} ${d.title} 예시 도안`);
    document.getElementById('dialog-design-title').textContent = d.title;
    document.getElementById('dialog-design-style').textContent = styleName(d.style);
    document.getElementById('dialog-design-description').textContent = d.description;
    document.getElementById('dialog-design-size').textContent = d.size;
    document.getElementById('dialog-design-price').textContent = d.price;
    dialog.showModal();
    document.body.classList.add('dialog-open');
  }
  function chooseDesign(d) {
    if (window.PumoConsult) {
      if (dialog.open) dialog.close();
      window.PumoConsult.selectDesign(d);
      showToast(`‘${d.title}’ 도안을 상담에 담았습니다.`);
    }
  }
  document.querySelectorAll('[data-filter]').forEach(button => button.addEventListener('click', () => {
    currentFilter = button.dataset.filter;
    document.querySelectorAll('[data-filter]').forEach(b => {
      const active = b === button;
      b.classList.toggle('active',active);
      b.setAttribute('aria-pressed',String(active));
    });
    renderGallery();
  }));
  window.addEventListener('pumo:design-selected', event => {
    selectedId = event.detail?.id || '';
    renderGallery();
  });
  document.querySelectorAll('[data-start-custom]').forEach(b => b.addEventListener('click', () => {
    window.PumoConsult?.startCustom();
  }));
  document.querySelector('.dialog-close').addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => document.body.classList.remove('dialog-open'));
  dialog.addEventListener('click', event => {
    if (event.target === dialog) {
      const rect = dialog.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
    }
  });
  document.getElementById('dialog-select').addEventListener('click', () => modalDesign && chooseDesign(modalDesign));
  const toggle = document.querySelector('.menu-toggle');
  const nav = document.getElementById('mobile-nav');
  function closeMenu() { nav.hidden = true; toggle.setAttribute('aria-expanded','false'); toggle.setAttribute('aria-label','메뉴 열기'); }
  toggle.addEventListener('click', () => {
    const isOpen = toggle.getAttribute('aria-expanded') === 'true';
    nav.hidden = isOpen;
    toggle.setAttribute('aria-expanded',String(!isOpen));
    toggle.setAttribute('aria-label',isOpen?'메뉴 열기':'메뉴 닫기');
  });
  nav.querySelectorAll('a').forEach(a => a.addEventListener('click',closeMenu));
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMenu(); });
  document.getElementById('copyright-year').textContent = String(new Date().getFullYear());
  const mobileBar = document.querySelector('.mobile-consult-bar');
  if ('IntersectionObserver' in window && mobileBar) {
    new IntersectionObserver(entries => {
      mobileBar.hidden = entries[0].isIntersecting;
    }, { threshold: 0.01 }).observe(document.getElementById('consultation'));
  }
  renderGallery();
})();
