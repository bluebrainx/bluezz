(() => {
  'use strict';

  const products = [
    { id: 'coat', name: '크림 더블 코트', price: 219000, category: 'outer', categoryName: 'OUTER', image: 'assets/coat.webp', color: '크림', hex: '#e4dccb', sizes: ['S', 'M', 'L'], featured: true, isNew: true, description: '차분한 크림 컬러와 여유로운 더블 실루엣. 니트 위에 가볍게 걸쳐, 단정하고 편안한 계절의 스타일을 완성해 보세요.', tags: '아우터 코트 재킷 자켓 cream coat outer' },
    { id: 'knit', name: '소프트 라운드 니트', price: 79000, category: 'knit', categoryName: 'KNITWEAR', image: 'assets/knit.webp', color: '토프', hex: '#9c8b77', sizes: ['S', 'M', 'L'], featured: true, isNew: true, description: '은은한 토프 컬러와 담백한 라운드넥. 데님부터 슬랙스까지 자연스럽게 어울리는, 매일 손이 가는 니트웨어입니다.', tags: '니트 스웨터 상의 라운드 taupe sweater knit' },
    { id: 'pants', name: '테일러드 와이드 팬츠', price: 98000, category: 'bottom', categoryName: 'BOTTOMS', image: 'assets/pants.webp', color: '샌드', hex: '#b7a58c', sizes: ['S', 'M', 'L'], featured: true, isNew: false, description: '차분한 샌드 컬러에 여유롭게 떨어지는 와이드 실루엣. 간결한 상의와 함께 입어도 균형 잡힌 스타일을 만들어 줍니다.', tags: '팬츠 바지 슬랙스 하의 와이드 beige sand wide pants trousers bottom' },
    { id: 'bag', name: '미니멀 브라운 백', price: 129000, category: 'accessory', categoryName: 'ACCESSORIES', image: 'assets/bag.webp', color: '브라운', hex: '#684632', sizes: ['ONE SIZE'], featured: true, isNew: false, description: '깊이 있는 브라운 컬러와 간결한 형태. 계절의 옷차림에 차분한 포인트가 되어 줄 데일리 백입니다.', tags: '가방 백 핸드백 액세서리 악세사리 브라운 brown bag handbag accessory' },
    { id: 'raglan', name: '오트밀 래글런 니트', price: 89000, category: 'knit', categoryName: 'KNITWEAR', image: 'assets/knit2.webp', color: '오트밀', hex: '#d2c6ad', sizes: ['S', 'M', 'L'], featured: false, isNew: true, description: '자연스럽게 이어지는 어깨선과 따뜻한 오트밀 컬러. 한 겹으로도, 코트 안에 겹쳐 입어도 편안한 분위기를 더합니다.', tags: '니트 스웨터 상의 래글런 오트밀 oatmeal raglan sweater knit' },
    { id: 'scarf', name: '소프트 프린지 머플러', price: 39000, category: 'accessory', categoryName: 'ACCESSORIES', image: 'assets/scarf.webp', color: '토프', hex: '#af9f8a', sizes: ['ONE SIZE'], featured: false, isNew: false, description: '차분한 토프 컬러와 가벼운 프린지 디테일. 어깨에 두르거나 자연스럽게 묶어, 나만의 계절감을 더해 보세요.', tags: '머플러 스카프 목도리 액세서리 악세사리 taupe scarf accessory' }
  ];
  const byId = new Map(products.map(product => [product.id, product]));
  const $ = selector => document.querySelector(selector);
  const $$ = selector => Array.from(document.querySelectorAll(selector));
  const money = value => `${value.toLocaleString('ko-KR')}원`;
  const icon = name => `<svg aria-hidden="true"><use href="#icon-${name}"/></svg>`;
  const escapeHTML = value => String(value).replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
  const storageKey = 'ouren-shop-v1';
  const sideDialog = $('#side-dialog');
  const productDialog = $('#product-dialog');
  const infoDialog = $('#info-dialog');
  const dialogs = [sideDialog, productDialog, infoDialog];
  const state = { filter: 'featured', sort: 'recommended', cart: [], wishlist: [], drawer: '', detail: null, size: '', quantity: 1 };
  let toastTimer;

  function readStorage() {
    try {
      const value = JSON.parse(localStorage.getItem(storageKey) || '{}');
      const cart = new Map();
      if (value && Array.isArray(value.cart)) value.cart.slice(0, 60).forEach(item => {
        if (!item || typeof item !== 'object') return;
        const product = byId.get(item.id);
        if (!product || !product.sizes.includes(item.size) || !Number.isInteger(item.quantity) || item.quantity < 1) return;
        const key = `${item.id}:${item.size}`;
        const quantity = Math.min(20, item.quantity + (cart.get(key)?.quantity || 0));
        cart.set(key, { id: item.id, size: item.size, quantity });
      });
      state.cart = Array.from(cart.values());
      state.wishlist = value && Array.isArray(value.wishlist) ? [...new Set(value.wishlist.filter(id => byId.has(id)))].slice(0, products.length) : [];
    } catch { state.cart = []; state.wishlist = []; }
  }
  function saveStorage() {
    try { localStorage.setItem(storageKey, JSON.stringify({ cart: state.cart, wishlist: state.wishlist })); } catch { /* Shopping remains available when browser storage is disabled. */ }
  }
  function updateCounts() {
    const quantity = state.cart.reduce((sum, item) => sum + item.quantity, 0);
    $$('.cart-count').forEach(el => { el.textContent = `(${quantity})`; });
    const bag = $('[data-action="cart"]');
    if (bag) bag.setAttribute('aria-label', `장바구니 열기, 상품 ${quantity}개`);
    $$('.wish-count').forEach(el => { el.textContent = state.wishlist.length; el.hidden = !state.wishlist.length; });
    $$('[data-action="toggle-wish"]').forEach(el => {
      const saved = state.wishlist.includes(el.dataset.id);
      el.classList.toggle('is-saved', saved);
      el.setAttribute('aria-pressed', String(saved));
      el.setAttribute('aria-label', `${byId.get(el.dataset.id)?.name || '상품'} ${saved ? '찜 취소' : '찜하기'}`);
    });
  }
  function lockBody() { document.body.classList.toggle('modal-open', dialogs.some(dialog => dialog.open)); }
  function openDialog(dialog) { if (!dialog.open) dialog.showModal(); lockBody(); }
  function closeDialog(dialog) { if (dialog.open) dialog.close(); lockBody(); }
  function closeAll() { dialogs.forEach(closeDialog); }
  function toast(message) {
    clearTimeout(toastTimer);
    const element = $('#toast');
    const top = [infoDialog, productDialog, sideDialog].find(dialog => dialog.open);
    (top || document.body).append(element);
    element.textContent = message;
    element.classList.add('visible');
    toastTimer = setTimeout(() => { element.classList.remove('visible'); }, 2800);
  }
  dialogs.forEach(dialog => {
    dialog.addEventListener('close', () => { lockBody(); if (dialog.contains($('#toast'))) document.body.append($('#toast')); });
    dialog.addEventListener('click', event => {
      if (event.target !== dialog) return;
      const rect = dialog.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) closeDialog(dialog);
    });
  });

  const headings = {
    featured: ['Everyday favorites', "THE PIECES YOU'LL REACH FOR"],
    all: ['The whole collection', 'YOUR EVERYDAY WARDROBE'],
    new: ['New season, new favorites', 'JUST ARRIVED · FALL / WINTER 2026'],
    outer: ['The outerwear edit', 'A LITTLE WARMTH, A LOT OF EASE'],
    knit: ['Soft essentials', 'KNITWEAR FOR EVERY DAY'],
    bottom: ['The perfect balance', 'EFFORTLESS SILHOUETTES'],
    accessory: ['Finishing touches', 'THE DETAILS THAT FEEL LIKE YOU']
  };
  function renderProducts() {
    let shown = products.filter(product => state.filter === 'all' || (state.filter === 'featured' ? product.featured : state.filter === 'new' ? product.isNew : product.category === state.filter));
    if (state.sort === 'low') shown.sort((a, b) => a.price - b.price);
    if (state.sort === 'high') shown.sort((a, b) => b.price - a.price);
    if (state.sort === 'name') shown.sort((a, b) => a.name.localeCompare(b.name, 'ko'));
    const heading = headings[state.filter] || headings.all;
    $('#products-title').textContent = heading[0];
    $('#products-eyebrow').textContent = heading[1];
    $('#product-grid').innerHTML = shown.map(product => `
      <article class="product-card">
        <div class="product-image">
          <button class="product-image-link" data-action="product" data-id="${product.id}" aria-label="${product.name} 상세 보기"><img src="${product.image}" alt="${product.color} 색상의 ${product.name}" width="600" height="800" loading="lazy"></button>
          ${product.isNew ? '<span class="product-tag">NEW SEASON</span>' : ''}
          <button class="product-heart" data-action="toggle-wish" data-id="${product.id}" aria-pressed="false" aria-label="${product.name} 찜하기">${icon('heart')}</button>
          <button class="quick-view" data-action="product" data-id="${product.id}">자세히 보기</button>
        </div>
        <div class="product-info"><p class="product-category">${product.categoryName}</p><button class="product-name" data-action="product" data-id="${product.id}">${product.name}</button><div class="product-meta"><span class="price">${money(product.price)}</span><span class="product-color"><i class="color-dot" style="background:${product.hex}"></i>${product.color}</span></div></div>
      </article>`).join('');
    $$('[data-action="filter"]').forEach(button => {
      const active = button.dataset.filter === state.filter;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', String(active));
    });
    $('#show-all-button').hidden = state.filter === 'all';
    $('#show-all-button').style.display = state.filter === 'all' ? 'none' : '';
    updateCounts();
  }
  function shop(filter, scroll) {
    state.filter = Object.hasOwn(headings, filter) ? filter : 'all';
    closeAll();
    renderProducts();
    if (scroll) $('#products').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  $('#sort').addEventListener('change', event => { state.sort = event.target.value; renderProducts(); });

  function showProduct(id) {
    const product = byId.get(id);
    if (!product) return;
    state.detail = product;
    state.size = product.sizes.length === 1 ? product.sizes[0] : '';
    state.quantity = 1;
    $('#product-detail').innerHTML = `<div class="product-detail-layout">
      <img class="product-detail-photo" src="${product.image}" alt="${product.color} 색상의 ${product.name}" width="600" height="800">
      <div class="product-detail-copy"><p class="eyebrow">OUREN / ${product.categoryName}</p><h2 id="product-detail-title">${product.name}</h2><p class="detail-price">${money(product.price)}</p><p class="detail-description">${product.description}</p>
      <div class="detail-options"><div class="option-label"><span>사이즈 선택</span><button class="size-guide-button" data-action="size-guide">사이즈 가이드</button></div><div class="size-options" role="group" aria-label="사이즈 선택">${product.sizes.map(size => `<button class="size-button${state.size === size ? ' selected' : ''}" data-action="size" data-size="${size}" aria-pressed="${state.size === size}">${size}</button>`).join('')}</div></div>
      <div class="detail-color">컬러 <i class="color-dot" style="background:${product.hex}"></i> ${product.color}</div>
      <div class="detail-quantity-row"><span>수량</span><div class="quantity-control"><button data-action="detail-minus" aria-label="상품 수량 줄이기">${icon('minus')}</button><output id="detail-quantity" aria-live="polite">1</output><button data-action="detail-plus" aria-label="상품 수량 늘리기">${icon('plus')}</button></div></div>
      <div class="detail-actions"><button class="button button-dark" data-action="add-to-cart">장바구니에 담기</button><button class="icon-button" data-action="toggle-wish" data-id="${product.id}" aria-label="${product.name} 찜하기" aria-pressed="false">${icon('heart')}</button></div>
      <p class="detail-help" id="detail-status" role="status">10만 원 이상 무료 배송 · 상품과 가격은 시연용입니다.</p>
      <details class="detail-accordion"><summary>상품 안내</summary><p>여유로운 실루엣과 차분한 색감을 제안하는 OUREN의 샘플 컬렉션입니다. 이미지는 스타일 참고용이며, 실제 판매 상품이나 소재 함유율을 나타내지 않습니다.</p></details>
      <details class="detail-accordion"><summary>배송 · 교환 안내</summary><p>시연 기준 배송비는 3,000원이며, 상품 합계 10만 원 이상이면 무료입니다. 교환·반품 안내는 수령 후 7일 이내를 기준으로 구성했습니다. 이 사이트에서는 실제 결제나 배송이 발생하지 않습니다.</p></details>
      </div></div>`;
    updateCounts();
    openDialog(productDialog);
    productDialog.scrollTop = 0;
  }
  function setSize(size) {
    if (!state.detail?.sizes.includes(size)) return;
    state.size = size;
    $$('.size-button').forEach(button => { const selected = button.dataset.size === size; button.classList.toggle('selected', selected); button.setAttribute('aria-pressed', String(selected)); });
    $('#detail-status').textContent = `${size} 사이즈를 선택했습니다.`;
  }
  function changeDetailQuantity(amount) {
    const next = state.quantity + amount;
    if (next < 1 || next > 20) { toast(next < 1 ? '수량은 1개 이상 선택해 주세요.' : '한 옵션당 최대 20개까지 담을 수 있습니다.'); return; }
    state.quantity = next;
    $('#detail-quantity').textContent = next;
  }
  function addToCart() {
    if (!state.detail) return;
    if (!state.size) {
      $('#detail-status').textContent = '먼저 사이즈를 선택해 주세요.';
      $('.size-button')?.focus();
      toast('사이즈를 선택해 주세요.');
      return;
    }
    const existing = state.cart.find(item => item.id === state.detail.id && item.size === state.size);
    if ((existing?.quantity || 0) + state.quantity > 20) { toast('장바구니의 같은 옵션은 최대 20개까지 담을 수 있습니다.'); return; }
    if (existing) existing.quantity += state.quantity;
    else state.cart.push({ id: state.detail.id, size: state.size, quantity: state.quantity });
    saveStorage(); updateCounts(); closeDialog(productDialog); showDrawer('cart'); toast('장바구니에 담았습니다.');
  }
  function toggleWish(id) {
    if (!byId.has(id)) return;
    const exists = state.wishlist.includes(id);
    state.wishlist = exists ? state.wishlist.filter(item => item !== id) : [...state.wishlist, id];
    saveStorage(); updateCounts();
    if (state.drawer === 'wishlist' && sideDialog.open) renderWishlist();
    toast(exists ? '찜한 상품에서 삭제했습니다.' : '찜한 상품에 저장했습니다.');
  }
  function totals() {
    const subtotal = state.cart.reduce((sum, item) => sum + byId.get(item.id).price * item.quantity, 0);
    const shipping = subtotal > 0 && subtotal < 100000 ? 3000 : 0;
    return { subtotal, shipping, total: subtotal + shipping };
  }
  function empty(iconName, title, text) {
    return `<div class="empty-state">${icon(iconName)}<h3>${title}</h3><p>${text}</p><button class="button button-dark" data-action="shop" data-filter="all">컬렉션 둘러보기</button></div>`;
  }
  function renderCart() {
    if (!state.cart.length) { $('#drawer-content').innerHTML = empty('bag', '아직 비어 있는 쇼핑백', '일상에 함께하고 싶은 아이템을<br>천천히 담아 보세요.'); return; }
    const sums = totals();
    $('#drawer-content').innerHTML = `<div class="drawer-items">${state.cart.map(item => {
      const product = byId.get(item.id);
      return `<article class="cart-item"><button data-action="product" data-id="${item.id}" aria-label="${product.name} 상세 보기"><img class="cart-item-image" src="${product.image}" alt="${product.name}" width="90" height="120"></button><div class="cart-item-details"><button class="cart-item-name" data-action="product" data-id="${item.id}">${product.name}</button><button class="remove-item" data-action="remove-cart" data-id="${item.id}" data-size="${item.size}" aria-label="${product.name} ${item.size} 삭제">${icon('close')}</button><p class="cart-item-option">${product.color} / ${item.size}</p><p class="cart-item-price">${money(product.price * item.quantity)}</p><div class="quantity-control"><button data-action="cart-minus" data-id="${item.id}" data-size="${item.size}" aria-label="${product.name} ${item.size} 수량 줄이기">${icon('minus')}</button><output aria-live="polite">${item.quantity}</output><button data-action="cart-plus" data-id="${item.id}" data-size="${item.size}" aria-label="${product.name} ${item.size} 수량 늘리기">${icon('plus')}</button></div></div></article>`;
    }).join('')}</div><div class="delivery-progress">${sums.subtotal >= 100000 ? '무료 배송 금액을 채웠어요.' : `${money(100000 - sums.subtotal)} 더 담으면 무료 배송입니다.`}<div class="progress-track"><div class="progress-fill" style="width:${Math.min(100, sums.subtotal / 1000)}%"></div></div></div><div class="cart-summary"><div><span>상품 금액</span><span>${money(sums.subtotal)}</span></div><div><span>배송비</span><span>${sums.shipping ? money(sums.shipping) : '무료'}</span></div><div class="cart-total"><span>합계</span><strong>${money(sums.total)}</strong></div><button class="button button-dark" data-action="checkout">주문 미리보기</button><p class="cart-note">디자인 시연용 쇼핑몰입니다.<br>실제 주문이나 결제는 진행되지 않습니다.</p></div>`;
  }
  function changeCart(id, size, amount, trigger) {
    const item = state.cart.find(row => row.id === id && row.size === size);
    if (!item) return;
    if (item.quantity + amount < 1) { toast('상품을 빼려면 삭제 버튼을 눌러 주세요.'); return; }
    if (item.quantity + amount > 20) { toast('한 옵션당 최대 20개까지 담을 수 있습니다.'); return; }
    item.quantity += amount;
    saveStorage(); updateCounts(); renderCart();
    const match = $$('[data-action]').find(button => button.dataset.action === trigger && button.dataset.id === id && button.dataset.size === size);
    match?.focus({ preventScroll: true });
  }
  function renderWishlist() {
    if (!state.wishlist.length) { $('#drawer-content').innerHTML = empty('heart', '마음이 머무는 아이템', '상품의 하트를 눌러<br>좋아하는 아이템을 모아 보세요.'); return; }
    $('#drawer-content').innerHTML = state.wishlist.map(id => {
      const product = byId.get(id);
      return `<article class="drawer-wish-item"><button data-action="product" data-id="${id}" aria-label="${product.name} 상세 보기"><img src="${product.image}" alt="${product.name}" width="84" height="110"></button><div><h3>${product.name}</h3><p>${money(product.price)}</p><button class="text-link" data-action="product" data-id="${id}">옵션 선택하기</button></div><button class="icon-button" data-action="toggle-wish" data-id="${id}" aria-label="${product.name} 찜 취소">${icon('close')}</button></article>`;
    }).join('');
  }
  function normalize(value) { return value.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\s+/g, ' ').trim(); }
  function renderSearch(query) {
    const words = normalize(query).split(' ').filter(Boolean);
    const matches = products.filter(product => words.every(word => normalize(`${product.name} ${product.color} ${product.categoryName} ${product.tags}`).includes(word)));
    $('#search-hint').textContent = words.length ? `검색 결과 ${matches.length}개` : '니트, 코트, 팬츠 등 원하는 아이템을 검색해 보세요.';
    $('#search-results').innerHTML = matches.length ? matches.map(product => `<button class="search-result" data-action="product" data-id="${product.id}"><img src="${product.image}" alt="${product.name}" width="70" height="90"><span><h3>${product.name}</h3><p>${product.categoryName} · ${money(product.price)}</p></span></button>`).join('') : '<div class="empty-state"><h3>검색 결과가 없습니다.</h3><p>다른 상품명이나 카테고리로 검색해 보세요.</p></div>';
  }
  function showDrawer(type) {
    state.drawer = type;
    const labels = { cart: ['Shopping bag', '나만의 쇼핑백'], wishlist: ['Your favorites', '마음에 담은 아이템'], search: ['Find your everyday', 'OUREN 상품 검색'], menu: ['Explore OUREN', '일상에 남는 아름다움'] };
    const label = labels[type] || labels.cart;
    $('#drawer-title').textContent = label[0];
    $('#drawer-eyebrow').textContent = label[1];
    if (type === 'cart') renderCart();
    if (type === 'wishlist') renderWishlist();
    if (type === 'search') {
      $('#drawer-content').innerHTML = `<div class="search-field"><label class="sr-only" for="product-search">상품명 또는 카테고리 검색</label><input id="product-search" type="search" placeholder="어떤 아이템을 찾으시나요?" autocomplete="off">${icon('search')}</div><p class="search-hint" id="search-hint" aria-live="polite"></p><div id="search-results"></div>`;
      $('#product-search').addEventListener('input', event => renderSearch(event.target.value));
      renderSearch('');
    }
    if (type === 'menu') $('#drawer-content').innerHTML = '<nav class="mobile-nav" aria-label="모바일 메인 메뉴"><button data-action="shop" data-filter="new">NEW IN <span>신상품</span></button><button data-action="shop" data-filter="all">SHOP <span>전체 상품</span></button><button data-action="jump" data-target="collection">COLLECTION <span>시즌 컬렉션</span></button><button data-action="jump" data-target="about">ABOUT OUREN <span>브랜드 이야기</span></button><button data-action="wishlist">FAVORITES <span>찜한 상품</span></button><button data-action="cart">SHOPPING BAG <span>장바구니</span></button></nav>';
    openDialog(sideDialog);
    $('#drawer-content').scrollTop = 0;
    if (type === 'search') $('#product-search').focus();
  }

  const info = {
    delivery: { title: '배송 안내', eyebrow: 'THOUGHTFUL DELIVERY', body: '<p>시연용 쇼핑 정책을 안내해 드립니다.</p><ul><li>상품 합계 10만 원 이상: 무료 배송</li><li>상품 합계 10만 원 미만: 배송비 3,000원</li><li>장바구니에서 수량을 바꾸면 배송비와 합계가 자동으로 계산됩니다.</li></ul><p>현재 페이지는 가상의 브랜드 쇼핑몰입니다. 실제 재고 확인, 주문 접수, 배송은 진행되지 않습니다.</p>' },
    returns: { title: '교환 · 반품 안내', eyebrow: 'A LITTLE MORE TIME', body: '<p>디자인 시연을 위해 구성한 교환·반품 안내입니다.</p><ul><li>수령 후 7일 이내 교환·반품 신청을 기준으로 안내합니다.</li><li>실제 판매 시에는 상품의 사용 여부, 상품 상태, 배송비 등의 세부 기준을 별도로 고지합니다.</li></ul><p>이 사이트에서는 실제 주문이 발생하지 않으므로 교환·반품을 접수하지 않습니다.</p>' },
    care: { title: '오래 입는 옷을 위해', eyebrow: 'MADE TO STAY', body: '<p>세탁 전에는 언제나 실제 상품 안쪽의 케어 라벨을 먼저 확인해 주세요.</p><ul><li>니트는 형태가 늘어나지 않도록 접어서 보관해 주세요.</li><li>코트는 입은 뒤 통풍이 잘되는 곳에서 잠시 쉬게 해 주세요.</li><li>가방과 액세서리는 습기와 강한 직사광선을 피해 보관해 주세요.</li><li>구체적인 세탁 방법은 실제 소재와 라벨의 지시를 따라 주세요.</li></ul><p>이미지는 스타일 참고용이며, 제품별 소재 및 세탁 사양을 뜻하지 않습니다.</p>' },
    shopping: { title: 'OUREN 이용 안내', eyebrow: 'EASY, EVERYDAY', body: '<p>OUREN는 의류 쇼핑몰 디자인을 체험할 수 있는 가상의 브랜드입니다.</p><ul><li>카테고리와 검색으로 마음에 드는 상품을 찾아보세요.</li><li>하트를 누르면 찜한 상품에서 다시 볼 수 있습니다.</li><li>상품의 사이즈와 수량을 선택해 장바구니에 담아보세요.</li><li>주문 미리보기에서 상품 금액과 배송비를 확인할 수 있습니다.</li></ul><p>찜과 장바구니는 현재 브라우저에 저장됩니다. 브라우저 데이터 삭제 시 초기화될 수 있습니다. 개인정보나 결제 정보는 입력받지 않으며 실제 결제는 발생하지 않습니다.</p>' }
  };
  function displayInfo(title, eyebrow, body, buttonText = '확인') {
    $('#info-content').innerHTML = `<p class="eyebrow">${eyebrow}</p><h2 id="info-title">${title}</h2>${body}<button class="button button-dark" data-action="close-info">${buttonText}</button>`;
    openDialog(infoDialog);
    infoDialog.scrollTop = 0;
  }
  function showInfo(key) { const content = info[key] || info.shopping; displayInfo(content.title, content.eyebrow, content.body); }
  function sizeGuide() {
    const product = state.detail;
    if (!product) return;
    let body;
    if (product.sizes.length === 1) body = '<p>이 아이템은 ONE SIZE 옵션으로 구성했습니다.</p><p>현재는 디자인 시연용 상품으로 실제 크기 정보는 제공하지 않습니다. 실제 판매 시에는 제품별 실측을 확인해 주세요.</p>';
    else {
      const isPants = product.category === 'bottom';
      const rows = isPants ? [['S', '32', '99'], ['M', '34', '101'], ['L', '36', '103']] : product.category === 'outer' ? [['S', '54', '109'], ['M', '57', '111'], ['L', '60', '113']] : [['S', '51', '58'], ['M', '54', '60'], ['L', '57', '62']];
      body = `<p>아래 수치는 화면 구성을 위한 예시이며, 실제 상품의 실측이 아닙니다.</p><table><caption class="sr-only">안내용 예시 사이즈 표, 단위 센티미터</caption><thead><tr><th scope="col">사이즈</th><th scope="col">${isPants ? '허리' : '가슴'} 단면</th><th scope="col">총장</th></tr></thead><tbody>${rows.map(row => `<tr>${row.map((cell, index) => index ? `<td>${cell} cm</td>` : `<th scope="row">${cell}</th>`).join('')}</tr>`).join('')}</tbody></table><p>실제 구매 시에는 평소 입는 옷과 상품별 실측을 비교해 선택해 주세요.</p>`;
    }
    displayInfo('사이즈 가이드', `${product.name} · 안내용 예시`, body);
  }
  function checkout() {
    if (!state.cart.length) { toast('먼저 상품을 장바구니에 담아 주세요.'); return; }
    const sums = totals();
    const lines = state.cart.map(item => `<p><span>${byId.get(item.id).name}<br><small>${item.size} / ${item.quantity}개</small></span><span>${money(byId.get(item.id).price * item.quantity)}</span></p>`).join('');
    displayInfo('주문 미리보기', 'YOUR OUREN EDIT', `<p>담아둔 아이템과 합계를 확인해 보세요.</p><div class="checkout-lines">${lines}<p><span>배송비</span><span>${sums.shipping ? money(sums.shipping) : '무료'}</span></p><p class="checkout-total"><span>총 합계</span><span>${money(sums.total)}</span></p></div><p><strong>디자인 시연 화면입니다.</strong><br>주문이 접수되거나 결제가 진행되지 않습니다. 장바구니는 그대로 유지됩니다.</p>`, '미리보기 닫기');
  }

  document.addEventListener('click', event => {
    const button = event.target.closest('[data-action]');
    if (!button) return;
    const { action, id, size, filter } = button.dataset;
    switch (action) {
      case 'shop': shop(filter, true); break;
      case 'filter': shop(filter, false); break;
      case 'product': showProduct(id); break;
      case 'toggle-wish': toggleWish(id); break;
      case 'size': setSize(size); break;
      case 'size-guide': sizeGuide(); break;
      case 'detail-minus': changeDetailQuantity(-1); break;
      case 'detail-plus': changeDetailQuantity(1); break;
      case 'add-to-cart': addToCart(); break;
      case 'cart': case 'wishlist': case 'search': case 'menu': showDrawer(action); break;
      case 'cart-minus': changeCart(id, size, -1, action); break;
      case 'cart-plus': changeCart(id, size, 1, action); break;
      case 'remove-cart': state.cart = state.cart.filter(item => !(item.id === id && item.size === size)); saveStorage(); updateCounts(); renderCart(); toast('장바구니에서 삭제했습니다.'); break;
      case 'checkout': checkout(); break;
      case 'info': showInfo(button.dataset.info); break;
      case 'close': closeDialog(sideDialog); break;
      case 'close-product': closeDialog(productDialog); break;
      case 'close-info': closeDialog(infoDialog); break;
      case 'top': window.scrollTo({ top: 0, behavior: 'smooth' }); break;
      case 'jump': closeAll(); document.getElementById(button.dataset.target)?.scrollIntoView({ behavior: 'smooth' }); break;
      default: break;
    }
  });
  window.addEventListener('storage', event => {
    if (event.key !== storageKey && event.key !== null) return;
    readStorage(); updateCounts();
    if (sideDialog.open && state.drawer === 'cart') renderCart();
    if (sideDialog.open && state.drawer === 'wishlist') renderWishlist();
  });
  readStorage();
  renderProducts();
})();
