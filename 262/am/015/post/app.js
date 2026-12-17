(() => {
  'use strict';

  const menu = [
    { id: 'burrata', name: '부라타 바질 피자', en: 'BURRATA & BASIL', price: 27900, category: 'pizza', isNew: true, photo: 'burrata.jpg', description: '부드러운 부라타 치즈에 싱그러운 루콜라와 방울토마토. 한 입 가득 담은 산뜻한 풍미.', short: '부라타 치즈 · 루콜라 · 바질 · 방울토마토', allergens: '밀, 우유', label: 'SEASONAL SPECIAL' },
    { id: 'spicy', name: '핫 허니 페퍼로니', en: 'HOT HONEY PEPPERONI', price: 24900, category: 'pizza', isNew: true, photo: 'spicy-pepperoni.jpg', description: '짭조름한 페퍼로니와 매콤한 할라페뇨, 달콤한 허니 소스가 만난 기분 좋은 한 판.', short: '페퍼로니 · 할라페뇨 · 허니 소스', allergens: '밀, 우유, 돼지고기', label: 'SWEET & SPICY' },
    { id: 'margherita', name: '마르게리타', en: 'MARGHERITA', price: 18900, category: 'pizza', photo: 'classic-margherita.jpg', description: '토마토, 모차렐라, 바질. 가장 단순한 조합으로 완성한 피노의 클래식.', short: '토마토 소스 · 모차렐라 · 프레시 바질', allergens: '밀, 우유', badge: 'BEST' },
    { id: 'meat', name: '미트 러버', en: 'MEAT LOVER', price: 21900, category: 'pizza', photo: 'pepperoni.jpg', description: '페퍼로니와 소시지, 햄을 아낌없이. 고소하고 든든한 한 판이 생각날 때.', short: '페퍼로니 · 소시지 · 햄 · 양파', allergens: '밀, 우유, 돼지고기, 대두', badge: 'BEST' },
    { id: 'mushroom', name: '트러플 머쉬룸', en: 'TRUFFLE MUSHROOM', price: 23900, category: 'pizza', photo: 'mushroom.jpg', description: '향긋한 버섯과 부드러운 크림, 트러플 향이 은은하게 어우러지는 피자.', short: '버섯 · 크림 소스 · 트러플 오일', allergens: '밀, 우유', badge: 'SIGNATURE' },
    { id: 'prosciutto', name: '프로슈토 루콜라', en: 'PROSCIUTTO & ROCKET', price: 25900, category: 'pizza', photo: 'prosciutto.jpg', description: '담백한 도우 위에 프로슈토와 루콜라를 올려 산뜻하게 즐기는 이탈리안 피자.', short: '프로슈토 · 루콜라 · 치즈', allergens: '밀, 우유, 돼지고기', badge: '' },
    { id: 'pasta', name: '토마토 바질 오일 파스타', en: 'TOMATO BASIL PASTA', price: 16900, category: 'pasta', photo: 'pasta.jpg', description: '방울토마토의 산뜻함과 바질 향을 올리브 오일로 가볍게 담아낸 파스타.', short: '방울토마토 · 바질 · 올리브 오일', allergens: '밀, 달걀', badge: '' },
    { id: 'salad', name: '프레시 가든 샐러드', en: 'FRESH GARDEN SALAD', price: 9900, category: 'side', photo: 'salad.jpg', description: '신선한 채소와 가벼운 드레싱. 따뜻한 피자 옆에 곁들이기 좋은 싱그러운 한 접시.', short: '믹스 채소 · 토마토 · 하우스 드레싱', allergens: '드레싱 재료는 실제 운영 시 확인이 필요합니다.', badge: '' }
  ];
  const byId = new Map(menu.map(item => [item.id, item]));
  const CART_KEY = 'pino-pizza-cart-v1';
  const MAX_QTY = 20;
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  const money = value => `${Number(value).toLocaleString('ko-KR')}원`;
  const esc = value => String(value).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icon = name => `<svg aria-hidden="true" class="icon"><use href="#icon-${name}"></use></svg>`;
  const clampQty = value => Math.min(MAX_QTY, Math.max(1, Math.floor(Number(value) || 1)));
  function cleanItems(input) {
    if (!Array.isArray(input)) return [];
    const result = new Map();
    input.slice(0, 50).forEach(item => {
      if (!item || !byId.has(item.id)) return;
      const product = byId.get(item.id);
      const size = product.category === 'pizza' && item.size === 'large' ? 'large' : 'regular';
      const key = `${item.id}:${size}`;
      const qty = clampQty(item.qty);
      result.set(key, { id: item.id, size, qty: Math.min(MAX_QTY, qty + (result.get(key)?.qty || 0)) });
    });
    return [...result.values()];
  }
  function computeTotals(input, fulfillment = 'delivery') {
    const items = cleanItems(input);
    const subtotal = items.reduce((sum, item) => sum + (byId.get(item.id).price + (item.size === 'large' ? 4000 : 0)) * item.qty, 0);
    const count = items.reduce((sum, item) => sum + item.qty, 0);
    const fee = fulfillment === 'delivery' && subtotal > 0 && subtotal < 35000 ? 3000 : 0;
    return { subtotal, fee, total: subtotal + fee, count, canCheckout: count > 0 && (fulfillment === 'pickup' || subtotal >= 15000), freeDeliveryRemaining: Math.max(0, 35000 - subtotal) };
  }
  let cart = [];
  let mode = 'delivery';
  try {
    const saved = JSON.parse(localStorage.getItem(CART_KEY) || 'null');
    if (saved && typeof saved === 'object') {
      cart = cleanItems(saved.items);
      mode = saved.mode === 'pickup' ? 'pickup' : 'delivery';
    }
  } catch { /* The cart remains usable when storage is unavailable. */ }
  let filter = 'all';
  let productId = null;
  let productSize = 'regular';
  let productQty = 1;
  let cartStep = 'cart';
  let customer = null;
  let toastTimer;

  function persistCart() {
    try { localStorage.setItem(CART_KEY, JSON.stringify({ items: cart, mode })); } catch { /* Session-only fallback. */ }
    updateCounts();
  }
  function notify(message) {
    const toast = $('#toast');
    if (!toast) return;
    clearTimeout(toastTimer);
    toast.textContent = message;
    toast.classList.add('visible');
    toastTimer = setTimeout(() => toast.classList.remove('visible'), 2800);
  }
  function updateCounts() {
    const totals = computeTotals(cart, mode);
    $$('[data-cart-count]').forEach(el => { el.textContent = String(totals.count); });
    const mobileTotal = $('#mobile-cart-total');
    if (mobileTotal) mobileTotal.textContent = totals.count ? money(totals.total) : '메뉴 담기';
    $$('[data-open-cart]').forEach(button => button.setAttribute('aria-label', `장바구니 열기, 메뉴 ${totals.count}개`));
    $$('[data-order-mode]').forEach(button => {
      const selected = button.dataset.orderMode === mode;
      button.classList.toggle('active', selected);
      button.classList.toggle('selected', selected);
      button.setAttribute('aria-pressed', String(selected));
    });
    const deliveryCta = $('#delivery-cta');
    if (deliveryCta) deliveryCta.textContent = mode === 'delivery' ? '배달 메뉴 고르기' : '포장 메뉴 고르기';
  }
  function renderMenu() {
    const list = menu.filter(item => !item.isNew && (filter === 'all' || item.category === filter));
    const grid = $('#menu-grid');
    if (grid) grid.innerHTML = list.map(item => `
      <article class="menu-card">
        <button class="menu-image" data-detail="${item.id}" aria-label="${item.name} 상세 보기"><img src="assets/${item.photo}" alt="${item.name}" loading="lazy" width="600" height="450">${item.badge ? `<span class="menu-badge">${item.badge}</span>` : ''}</button>
        <div class="menu-info"><p class="menu-meta">${item.en}</p><h3><button data-detail="${item.id}">${item.name}</button></h3><p class="menu-description">${item.short}</p><div class="menu-bottom"><span class="price">${money(item.price)}</span><button class="add-btn" data-detail="${item.id}" aria-label="${item.name} 옵션 선택 후 담기">${icon('plus')}</button></div></div>
      </article>`).join('');
    const status = $('#menu-status');
    if (status) status.textContent = `${list.length}개의 메뉴`;
    $$('[data-filter]').forEach(button => {
      const selected = button.dataset.filter === filter;
      button.classList.toggle('active', selected);
      button.setAttribute('aria-pressed', String(selected));
    });
  }
  function renderNewMenu() {
    const grid = $('#new-menu-grid');
    if (!grid) return;
    grid.innerHTML = menu.filter(item => item.isNew).map(item => `
      <article class="feature-card feature-${item.id}">
        <button class="feature-visual" data-detail="${item.id}" aria-label="${item.name} 상세 보기"><img src="assets/${item.photo}" alt="${item.name}" loading="lazy" width="800" height="650"><span class="new-stamp">NEW<br><span>ON THE TABLE</span></span></button>
        <div class="feature-content"><p class="eyebrow">${item.label}</p><h3>${item.name}</h3><p class="feature-description">${item.description}</p><div class="feature-bottom"><span class="price">${money(item.price)}</span><button class="button button-green" data-detail="${item.id}">신메뉴 담기 ${icon('plus')}</button></div></div>
      </article>`).join('');
  }
  function closeMobileMenu() {
    const toggle = $('#mobile-toggle');
    const navigation = $('#mobile-menu');
    if (toggle) toggle.setAttribute('aria-expanded', 'false');
    if (navigation) { navigation.hidden = true; navigation.classList.remove('is-open'); }
  }
  function openDialog(id) {
    closeMobileMenu();
    const dialog = document.getElementById(id);
    if (dialog && !dialog.open) {
      dialog.showModal();
      document.body.classList.add('dialog-open');
    }
  }
  function renderProduct() {
    const item = byId.get(productId);
    const target = $('#product-content');
    if (!item || !target) return;
    target.innerHTML = `<img class="product-photo" src="assets/${item.photo}" alt="${item.name}"><div class="product-details"><p class="eyebrow">${item.en}</p><h2 id="product-title">${item.name}</h2><p class="product-description">${item.description}</p><p class="allergen-note">알레르기 안내 · ${item.allergens}<br><span>예시 메뉴로, 실제 판매 시 원재료 확인이 필요합니다.</span></p>${item.category === 'pizza' ? `<fieldset class="size-options"><legend>사이즈 선택</legend><label class="size-option"><input type="radio" name="size" value="regular" checked><span>레귤러 <small>25cm</small></span><strong>${money(item.price)}</strong></label><label class="size-option"><input type="radio" name="size" value="large"><span>라지 <small>30cm</small></span><strong>${money(item.price + 4000)}</strong></label></fieldset>` : '<p class="portion-note">1인분 기준 메뉴입니다.</p>'}<div class="product-quantity-row"><span>수량</span><div class="quantity-control"><button type="button" data-product-qty="-1" aria-label="수량 줄이기">${icon('minus')}</button><output id="product-qty" aria-live="polite">1</output><button type="button" data-product-qty="1" aria-label="수량 늘리기">${icon('plus')}</button></div></div><button id="product-add" class="button button-green button-full">${money(item.price)} · 장바구니 담기</button></div>`;
    updateProductControls();
  }
  function updateProductControls() {
    const item = byId.get(productId);
    if (!item) return;
    const quantity = $('#product-qty');
    if (quantity) quantity.textContent = String(productQty);
    const add = $('#product-add');
    if (add) add.textContent = `${money((item.price + (productSize === 'large' ? 4000 : 0)) * productQty)} · 장바구니 담기`;
    $$('[data-product-qty]').forEach(button => { button.disabled = Number(button.dataset.productQty) < 0 ? productQty <= 1 : productQty >= MAX_QTY; });
  }
  function showProduct(id) {
    if (!byId.has(id)) return;
    productId = id; productQty = 1; productSize = 'regular';
    renderProduct(); openDialog('product-dialog');
  }
  function addProduct() {
    const item = byId.get(productId);
    if (!item) return;
    const existing = cart.find(line => line.id === productId && line.size === productSize);
    if (existing) {
      if (existing.qty + productQty > MAX_QTY) {
        notify('같은 메뉴는 옵션별 최대 20개까지 담을 수 있어요.');
        return;
      }
      existing.qty += productQty;
    } else cart.push({ id: productId, size: productSize, qty: productQty });
    persistCart();
    $('#product-dialog')?.close();
    notify(`${item.name} ${productQty}개를 담았어요.`);
  }
  const modeControls = () => `<div class="fulfillment-options" aria-label="수령 방법"><button type="button" data-mode="delivery" class="${mode === 'delivery' ? 'active' : ''}" aria-pressed="${mode === 'delivery'}">배달로 받을게요</button><button type="button" data-mode="pickup" class="${mode === 'pickup' ? 'active' : ''}" aria-pressed="${mode === 'pickup'}">직접 포장할게요</button></div>`;
  function totalsMarkup(totals) {
    return `<div class="order-totals"><div><span>메뉴 금액</span><strong id="subtotal">${money(totals.subtotal)}</strong></div><div><span>${mode === 'pickup' ? '포장 비용' : '배달비'}</span><strong>${totals.fee === 0 ? '무료' : money(totals.fee)}</strong></div><div class="total-row"><span>총 주문 금액</span><strong>${money(totals.total)}</strong></div></div>`;
  }
  function setCartTitle(title) { const el = $('#cart-title'); if (el) el.textContent = title; }
  function renderCart() {
    const target = $('#cart-content');
    if (!target) return;
    cartStep = 'cart';
    setCartTitle('오늘의 장바구니');
    const totals = computeTotals(cart, mode);
    if (!cart.length) {
      target.innerHTML = `${modeControls()}<div class="empty-cart">${icon('bag')}<h3>맛있는 한 판을 담아볼까요?</h3><p>좋아하는 메뉴를 고르면<br>이곳에 차곡차곡 담아드릴게요.</p><button class="button button-green" data-browse-menu>메뉴 둘러보기</button></div>`;
      return;
    }
    target.innerHTML = `${modeControls()}${mode === 'delivery' ? `<div class="delivery-progress"><p>${totals.freeDeliveryRemaining ? `<strong>${money(totals.freeDeliveryRemaining)}</strong> 더 담으면 배달비가 무료예요.` : '배달비 무료 혜택이 적용되었어요.'}</p><div class="progress-track"><span style="width:${Math.min(100, totals.subtotal / 35000 * 100)}%"></span></div></div>` : '<p class="pickup-note">포장은 최소 주문 금액 없이 즐기실 수 있어요.</p>'}<div class="cart-items">${cart.map((line, index) => { const item = byId.get(line.id); const unit = item.price + (line.size === 'large' ? 4000 : 0); return `<article class="cart-item"><img src="assets/${item.photo}" alt="${item.name}"><div class="cart-item-info"><h3>${item.name}</h3><p>${item.category === 'pizza' ? (line.size === 'large' ? '라지 · 30cm' : '레귤러 · 25cm') : '1인분'}</p><div class="cart-item-bottom"><div class="quantity-control"><button type="button" data-cart-qty="${index}" data-delta="-1" aria-label="${item.name} 수량 줄이기"${line.qty <= 1 ? ' disabled' : ''}>${icon('minus')}</button><span>${line.qty}</span><button type="button" data-cart-qty="${index}" data-delta="1" aria-label="${item.name} 수량 늘리기"${line.qty >= MAX_QTY ? ' disabled' : ''}>${icon('plus')}</button></div><strong>${money(unit * line.qty)}</strong></div></div><button type="button" class="cart-remove" data-remove="${index}" aria-label="${item.name} 삭제">${icon('close')}</button></article>`; }).join('')}</div>${totalsMarkup(totals)}${!totals.canCheckout ? '<p class="minimum-note">배달 주문은 메뉴 금액 15,000원부터 가능해요.</p>' : ''}<p class="demo-note">주문 체험 화면입니다. 실제 주문이나 결제는 진행되지 않습니다.</p><button id="checkout-start" class="button button-green button-full"${!totals.canCheckout ? ' disabled' : ''}>${money(totals.total)} · 주문 정보 입력</button><button class="text-button continue-shopping" data-browse-menu>메뉴 더 담기</button>`;
  }
  function openCart() { customer = null; renderCart(); openDialog('cart-dialog'); }
  function setMode(value) {
    mode = value === 'pickup' ? 'pickup' : 'delivery';
    customer = null;
    persistCart();
    if ($('#cart-dialog')?.open) renderCart();
  }
  function renderCheckout() {
    const totals = computeTotals(cart, mode);
    if (!totals.canCheckout) { renderCart(); return; }
    cartStep = 'checkout';
    setCartTitle(mode === 'delivery' ? '배달 정보 입력' : '포장 정보 입력');
    $('#cart-content').innerHTML = `<button class="text-button back-to-cart" data-back-cart>장바구니로 돌아가기</button><p class="checkout-intro">${mode === 'delivery' ? '따뜻한 한 끼를 받을 정보를 입력해 주세요.' : '픽업하실 분의 정보를 입력해 주세요.'}</p><p class="demo-note">주문 체험 화면입니다. 실제 주문이나 결제는 진행되지 않습니다. 테스트용 정보를 입력해 주세요.</p><form id="checkout-form"><label class="form-field">주문자 이름<input name="customerName" autocomplete="off" required maxlength="40" placeholder="홍길동" value="${esc(customer?.name || '')}"></label><label class="form-field">연락처<input name="phone" type="tel" inputmode="tel" autocomplete="off" required maxlength="16" pattern="0[0-9\\- ]{8,14}" title="010-1234-5678 형식으로 입력해 주세요." placeholder="010-1234-5678" value="${esc(customer?.phone || '')}"></label>${mode === 'delivery' ? `<label class="form-field">배달 주소<textarea name="address" required minlength="5" maxlength="200" autocomplete="off" rows="2" placeholder="도로명 주소와 상세 주소를 입력해 주세요.">${esc(customer?.address || '')}</textarea></label>` : '<div class="pickup-info"><strong>포장 수령 안내</strong><p>실제 매장 정보가 연결되면 수령 위치와 준비 시간을 안내해 드려요.</p></div>'}<label class="form-field">요청사항 <span class="optional">선택</span><textarea name="request" maxlength="200" rows="2" placeholder="예: 일회용 식기는 필요 없어요.">${esc(customer?.request || '')}</textarea></label>${totalsMarkup(totals)}<p class="checkout-privacy">입력한 정보는 저장하거나 전송하지 않습니다.</p><button type="submit" class="button button-green button-full">주문 내용 확인하기</button></form>`;
    $('#checkout-form input')?.focus();
  }
  function renderReview() {
    if (!customer || !cart.length) return;
    cartStep = 'review';
    const totals = computeTotals(cart, mode);
    setCartTitle('주문 내용을 확인해 주세요');
    $('#cart-content').innerHTML = `<div class="review-heading">${icon('check')}<h3>맛있는 한 끼, 준비되셨나요?</h3><p>선택하신 메뉴와 정보를 확인해 주세요.</p></div><div class="review-items">${cart.map(line => { const item = byId.get(line.id); return `<div><span>${item.name}${item.category === 'pizza' ? ` · ${line.size === 'large' ? 'L' : 'R'}` : ''} × ${line.qty}</span><strong>${money((item.price + (line.size === 'large' ? 4000 : 0)) * line.qty)}</strong></div>`; }).join('')}</div><dl class="review-details"><div><dt>수령 방법</dt><dd>${mode === 'delivery' ? '배달' : '포장'}</dd></div><div><dt>주문자</dt><dd>${esc(customer.name)}</dd></div><div><dt>연락처</dt><dd>${esc(customer.phone)}</dd></div>${mode === 'delivery' ? `<div><dt>배달 주소</dt><dd>${esc(customer.address)}</dd></div>` : ''}${customer.request ? `<div><dt>요청사항</dt><dd>${esc(customer.request)}</dd></div>` : ''}</dl>${totalsMarkup(totals)}<p class="demo-note">체험용 주문 요약입니다. 매장에 주문이 접수되거나 결제되지 않습니다.</p><button id="demo-finish" class="button button-green button-full">체험 마치기</button><button class="text-button continue-shopping" data-edit-checkout>입력 정보 수정</button>`;
    $('#demo-finish')?.focus();
  }
  function goToMenu() {
    $$('dialog[open]').forEach(dialog => dialog.close());
    closeMobileMenu();
    $('#menu')?.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  }
  document.addEventListener('click', event => {
    const button = event.target.closest('button, a');
    if (!button) return;
    if (button.hasAttribute('data-detail')) { showProduct(button.dataset.detail); return; }
    if (button.hasAttribute('data-filter')) { filter = button.dataset.filter; renderMenu(); return; }
    if (button.hasAttribute('data-open-cart')) { event.preventDefault(); openCart(); return; }
    if (button.hasAttribute('data-close')) { document.getElementById(button.dataset.close)?.close(); return; }
    if (button.hasAttribute('data-order-mode')) { setMode(button.dataset.orderMode); return; }
    if (button.hasAttribute('data-mode')) { setMode(button.dataset.mode); return; }
    if (button.hasAttribute('data-start-order')) { event.preventDefault(); cart.length ? openCart() : goToMenu(); return; }
    if (button.hasAttribute('data-browse-menu')) { goToMenu(); return; }
    if (button.hasAttribute('data-product-qty')) { productQty = clampQty(productQty + Number(button.dataset.productQty)); updateProductControls(); return; }
    if (button.id === 'product-add') { addProduct(); return; }
    if (button.hasAttribute('data-cart-qty')) {
      const index = Number(button.dataset.cartQty); const item = cart[index];
      if (!item) return;
      item.qty = clampQty(item.qty + Number(button.dataset.delta)); persistCart(); renderCart();
      const replacement = $(`[data-cart-qty="${index}"][data-delta="${button.dataset.delta}"]`);
      if (replacement && !replacement.disabled) replacement.focus();
      return;
    }
    if (button.hasAttribute('data-remove')) { const index = Number(button.dataset.remove); const name = byId.get(cart[index]?.id)?.name; if (name) { cart.splice(index, 1); persistCart(); renderCart(); notify(`${name}를 장바구니에서 삭제했어요.`); } return; }
    if (button.id === 'checkout-start' || button.hasAttribute('data-edit-checkout')) { renderCheckout(); return; }
    if (button.hasAttribute('data-back-cart')) { renderCart(); return; }
    if (button.id === 'demo-finish') { cart = []; customer = null; persistCart(); $('#cart-dialog')?.close(); notify('주문 체험을 마쳤어요. 실제 주문은 접수되지 않았습니다.'); return; }
    if (button.id === 'mobile-toggle') {
      const expanded = button.getAttribute('aria-expanded') !== 'true';
      button.setAttribute('aria-expanded', String(expanded));
      const navigation = $('#mobile-menu');
      if (navigation) { navigation.hidden = !expanded; navigation.classList.toggle('is-open', expanded); }
      return;
    }
    if (button.closest('#mobile-menu')) closeMobileMenu();
  });
  document.addEventListener('change', event => {
    if (event.target.matches('#product-content input[name="size"]')) { productSize = event.target.value === 'large' ? 'large' : 'regular'; updateProductControls(); }
  });
  document.addEventListener('submit', event => {
    if (event.target.id !== 'checkout-form') return;
    event.preventDefault();
    const form = event.target;
    const nameInput = form.elements.customerName;
    const phoneInput = form.elements.phone;
    const addressInput = form.elements.address;
    nameInput.setCustomValidity(nameInput.value.trim() ? '' : '주문자 이름을 입력해 주세요.');
    const digits = phoneInput.value.replace(/[^0-9]/g, '');
    phoneInput.setCustomValidity(/^0\d{8,10}$/.test(digits) ? '' : '올바른 연락처를 입력해 주세요.');
    if (addressInput) addressInput.setCustomValidity(addressInput.value.trim().length >= 5 ? '' : '상세 주소를 포함하여 입력해 주세요.');
    if (!form.reportValidity()) return;
    customer = { name: nameInput.value.trim(), phone: phoneInput.value.trim(), address: addressInput?.value.trim() || '', request: form.elements.request.value.trim() };
    renderReview();
  });
  document.addEventListener('input', event => { if (event.target.closest('#checkout-form') && typeof event.target.setCustomValidity === 'function') event.target.setCustomValidity(''); });
  document.addEventListener('keydown', event => { if (event.key === 'Escape') closeMobileMenu(); });
  $$('dialog').forEach(dialog => {
    dialog.addEventListener('close', () => {
      if (dialog.id === 'cart-dialog') { customer = null; cartStep = 'cart'; renderCart(); }
      if (!$('dialog[open]')) document.body.classList.remove('dialog-open');
    });
    dialog.addEventListener('click', event => {
      if (event.target !== dialog) return;
      const rect = dialog.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
    });
  });
  window.addEventListener('storage', event => {
    if (event.key !== CART_KEY) return;
    try {
      const saved = JSON.parse(event.newValue || 'null');
      cart = cleanItems(saved?.items);
      mode = saved?.mode === 'pickup' ? 'pickup' : 'delivery';
      updateCounts();
      if ($('#cart-dialog')?.open) { customer = null; renderCart(); }
    } catch { /* Ignore malformed external storage. */ }
  });
  window.PinoOrder = Object.freeze({ computeTotals, menu: Object.freeze(menu.map(item => Object.freeze({ ...item }))) });
  renderNewMenu(); renderMenu(); updateCounts();
})();
