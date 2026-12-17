(() => {
'use strict';
const { products, questions, recommend } = window.MoodeData;
const $ = selector => document.querySelector(selector);
const $$ = selector => [...document.querySelectorAll(selector)];
const byId = id => products.find(product => product.id === id);
const won = amount => `${amount.toLocaleString('ko-KR')}원`;
const heartIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.6 4.9c-2.2-2.1-5.7-1.4-8.6 1.7C9.1 3.5 5.6 2.8 3.4 4.9c-2.5 2.5-1.4 6 1.1 8.5L12 21l7.5-7.6c2.5-2.5 3.6-6 1.1-8.5Z"/></svg>';
const storage = {
  get(key, fallback) { try { return JSON.parse(localStorage.getItem(`moode-${key}`)) ?? fallback; } catch { return fallback; } },
  set(key, value) { try { localStorage.setItem(`moode-${key}`, JSON.stringify(value)); } catch { /* Session-only state remains usable. */ } },
};
const rawWishlist = storage.get('wishlist', []);
const wishlist = new Set(Array.isArray(rawWishlist) ? rawWishlist.filter(id => byId(id)) : []);
const rawCart = storage.get('cart', {});
const cart = Object.fromEntries(products.map(product => [product.id, rawCart?.[product.id]]).filter(([,quantity]) => typeof quantity === 'number' && Number.isInteger(quantity) && quantity > 0 && quantity <= 99));
let currentFilter = 'all';
let detailQuantity = 1;
let detailProduct = null;
let toastTimer;
const rawAnswers = storage.get('answers', {});
let answers = {};
for (const question of questions) {
  if (question.options.some(option => option.value === rawAnswers?.[question.id])) answers[question.id] = rawAnswers[question.id];
}
let quizStep = 0;
const completeAnswers = () => questions.every(question => question.options.some(option => option.value === answers[question.id]));

function showToast(message) {
  const toast = $('#toast');
  const parent = $('dialog[open]') || document.body;
  parent.append(toast);
  toast.textContent = message;
  toast.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.classList.remove('show'), 2600);
}

function openDialog(id) {
  const dialog = $(`#${id}`);
  $$('dialog[open]').forEach(open => { if (open !== dialog) open.close(); });
  if (!dialog.open) dialog.showModal();
  dialog.scrollTop = 0;
}

function updateCounts() {
  const total = Object.values(cart).reduce((sum, value) => sum + value, 0);
  $('#cart-count').textContent = total;
  $('#cart-open').setAttribute('aria-label', `장바구니 열기, ${total}개 상품`);
  $('#wishlist-count').textContent = wishlist.size;
  $('#wishlist-count').hidden = wishlist.size === 0;
  $('#wishlist-open').setAttribute('aria-label', `관심 향수 보기, ${wishlist.size}개`);
}

function renderProducts() {
  const visible = products.filter(product => currentFilter === 'all' || product.familyKey === currentFilter);
  $('#product-count').textContent = `${visible.length} ${visible.length === 1 ? 'scent' : 'scents'}`;
  $('#product-grid').innerHTML = visible.map(product => `<article class="product-card">
    <div class="product-image" style="background:${product.color}">
      <button class="product-picture" data-product="${product.id}" aria-label="${product.name} 상품 자세히 보기"><img src="${product.image}" alt="${product.name} 오 드 퍼퓸 50ml 제품 사진" width="1254" height="1254" loading="lazy"></button>
      <span class="product-tag">${product.id === 'peach' ? 'SIGNATURE' : product.id === 'linen' ? 'SOFT & CLEAN' : product.id === 'fig' ? 'GREEN MOMENT' : 'SOFT BLOOM'}</span>
      <button class="heart-button ${wishlist.has(product.id) ? 'saved' : ''}" data-wish="${product.id}" aria-label="${product.name} ${wishlist.has(product.id) ? '관심 향수에서 삭제' : '관심 향수에 저장'}" aria-pressed="${wishlist.has(product.id)}">${heartIcon}</button>
    </div>
    <div class="product-info"><span class="product-family">${product.family} · EAU DE PARFUM</span><h3><button class="product-name" data-product="${product.id}">${product.english}</button></h3><p class="product-korean">${product.name} 오 드 퍼퓸</p><p class="product-notes">${[product.notes.top[0], product.notes.heart[0], product.notes.base[0]].join(' · ')}</p><div class="product-bottom"><span class="product-price">${won(product.price)} <small>/ ${product.volume}</small></span><button class="quick-add" data-add="${product.id}" aria-label="${product.name} 장바구니에 담기">+</button></div></div>
  </article>`).join('');
}

function toggleWishlist(id) {
  if (!byId(id)) return;
  const saved = wishlist.has(id);
  if (saved) wishlist.delete(id); else wishlist.add(id);
  storage.set('wishlist', [...wishlist]);
  $$(`[data-wish="${id}"]`).forEach(button => {
    button.classList.toggle('saved', !saved);
    button.setAttribute('aria-pressed', String(!saved));
    button.setAttribute('aria-label', `${byId(id).name} ${!saved ? '관심 향수에서 삭제' : '관심 향수에 저장'}`);
  });
  updateCounts();
  if ($('#wishlist-dialog').open) { renderWishlist(); $('#wishlist-content button')?.focus({preventScroll:true}); }
  showToast(saved ? '관심 향수에서 삭제했어요.' : '마음에 드는 향을 저장했어요.');
}

function addToCart(id, quantity = 1) {
  if (!byId(id)) return;
  const previous = cart[id] || 0;
  if (previous >= 99) { showToast('같은 향수는 99개까지 담을 수 있어요.'); return; }
  cart[id] = Math.min(99, previous + quantity);
  storage.set('cart', cart);
  updateCounts();
  if ($('#cart-dialog').open) renderCart();
  showToast(`${byId(id).name} ${cart[id] - previous}개를 담았어요.`);
}

function compactProduct(product, removable = false) {
  return `<div class="compact-product"><button class="compact-product-image" data-product="${product.id}" aria-label="${product.name} 상세 보기"><img src="${product.image}" alt="${product.name}" width="1254" height="1254"></button><div class="compact-product-info"><button data-product="${product.id}">${product.name}</button><p>${product.family} · ${product.volume}</p><strong>${won(product.price)}</strong></div>${removable ? `<button class="remove-wish saved" data-wish="${product.id}" aria-label="${product.name} 관심 향수에서 삭제" aria-pressed="true">${heartIcon}</button>` : `<button class="quick-add" data-add="${product.id}" aria-label="${product.name} 장바구니에 담기">+</button>`}</div>`;
}

function renderWishlist() {
  const saved = products.filter(product => wishlist.has(product.id));
  $('#wishlist-content').innerHTML = saved.length ? saved.map(product => compactProduct(product, true)).join('') : '<div class="empty-state"><span aria-hidden="true">♡</span><h3>마음에 드는 향을 모아보세요.</h3><p>상품 사진의 하트를 누르면<br>이곳에서 다시 볼 수 있어요.</p><button class="button secondary" data-shop>컬렉션 둘러보기</button></div>';
}

function renderCart(focusId = null, action = null) {
  const items = products.filter(product => cart[product.id]);
  if (!items.length) {
    $('#cart-content').innerHTML = '<div class="empty-state"><span aria-hidden="true">♡</span><h3>아직 담긴 향이 없어요.</h3><p>오늘의 무드를 닮은 향을 찾아볼까요?</p><button class="button primary" data-quiz>나에게 맞는 향 찾기</button></div>';
    return;
  }
  const total = items.reduce((sum, product) => sum + product.price * cart[product.id], 0);
  $('#cart-content').innerHTML = `<div class="cart-items">${items.map(product => `<article class="cart-item"><img src="${product.image}" alt="${product.name}" width="1254" height="1254"><div class="cart-item-content"><h3>${product.name}</h3><p>오 드 퍼퓸 · ${product.volume}</p><div class="quantity-control"><button data-cart-quantity="${product.id}" data-delta="-1" aria-label="${product.name} 수량 줄이기" ${cart[product.id] <= 1 ? 'disabled' : ''}>−</button><span aria-label="수량 ${cart[product.id]}">${cart[product.id]}</span><button data-cart-quantity="${product.id}" data-delta="1" aria-label="${product.name} 수량 늘리기" ${cart[product.id] >= 99 ? 'disabled' : ''}>+</button></div><strong class="cart-item-total">${won(product.price * cart[product.id])}</strong></div><button class="cart-remove" data-cart-remove="${product.id}" aria-label="${product.name} 장바구니에서 삭제">×</button></article>`).join('')}</div><div class="cart-total" aria-live="polite"><span>상품 합계</span><strong>${won(total)}</strong></div><div class="cart-notice">가상 브랜드의 콘셉트 장바구니입니다.<br>상품을 자유롭게 담아볼 수 있으며, 실제 주문이나 결제는 진행되지 않아요.</div><button class="button primary cart-continue" data-shop>컬렉션 더 둘러보기</button><button class="cart-clear" id="cart-clear">장바구니 비우기</button>`;
  if (focusId && action) {
    const button = $(`[data-cart-quantity="${focusId}"][data-delta="${action}"]`);
    if (button && !button.disabled) button.focus({ preventScroll: true });
    else $(`[data-cart-quantity="${focusId}"]:not(:disabled)`)?.focus({ preventScroll: true });
  }
}

function renderSearch() {
  const query = $('#search-input').value.toLocaleLowerCase('ko-KR').trim();
  const visible = products.filter(product => {
    const haystack = [product.name, product.english, product.family, product.description, product.story, ...product.tags, ...Object.values(product.notes).flat()].join(' ').toLocaleLowerCase('ko-KR');
    return !query || query.split(/\s+/).every(term => haystack.includes(term));
  });
  $('#search-count').textContent = query ? `${visible.length}개의 향을 찾았어요.` : '무드에의 모든 향을 만나보세요.';
  $('#search-results').innerHTML = visible.length ? visible.map(product => compactProduct(product)).join('') : '<div class="empty-state"><span aria-hidden="true">◌</span><h3>아직 그 향은 없어요.</h3><p>복숭아, 비누, 무화과, 장미처럼<br>다른 향이나 제품 이름으로 찾아보세요.</p><button class="text-link" id="search-reset">전체 향 보기</button></div>';
}

function meter(label, value) {
  return `<div class="scent-meter"><span>${label}</span><div class="meter-dots" role="img" aria-label="${label} 5단계 중 ${value}">${Array.from({length:5}, (_,index) => `<i class="${index < value ? 'filled' : ''}"></i>`).join('')}</div></div>`;
}

function openProduct(id) {
  const product = byId(id);
  if (!product) return;
  detailProduct = product;
  detailQuantity = 1;
  $('#product-content').innerHTML = `<div class="product-detail"><div class="product-detail-visual"><img src="${product.image}" alt="${product.name} 50ml" width="1254" height="1254"></div><div class="product-detail-info"><p class="eyebrow">${product.english}</p><h2 id="product-title">${product.name}</h2><p class="detail-family">${product.family} · 오 드 퍼퓸 ${product.volume}</p><p class="detail-description">${product.description}</p><dl class="notes-pyramid">${[['top','Top'],['heart','Heart'],['base','Base']].map(([key,label]) => `<div class="note-row"><dt>${label}</dt><dd>${product.notes[key].join(' · ')}</dd></div>`).join('')}</dl>${meter('달콤함', product.sweetness)}${meter('향의 진하기', product.intensity)}<div class="detail-purchase-row"><span class="detail-price">${won(product.price)} <small>/ ${product.volume}</small></span><div class="quantity-control"><button id="detail-minus" aria-label="수량 줄이기" disabled>−</button><span id="detail-quantity" aria-live="polite">1</span><button id="detail-plus" aria-label="수량 늘리기">+</button></div></div><button class="button primary detail-add" id="detail-add">장바구니 담기 · ${won(product.price)}</button><p class="detail-story">${product.story}</p></div></div>`;
  openDialog('product-dialog');
}

function setDetailQuantity(delta) {
  if (!detailProduct) return;
  detailQuantity = Math.min(99, Math.max(1, detailQuantity + delta));
  $('#detail-quantity').textContent = detailQuantity;
  $('#detail-minus').disabled = detailQuantity === 1;
  $('#detail-plus').disabled = detailQuantity === 99;
  $('#detail-add').textContent = `장바구니 담기 · ${won(detailProduct.price * detailQuantity)}`;
}

function renderQuestion() {
  const question = questions[quizStep];
  const selected = answers[question.id];
  $('#quiz-content').innerHTML = `<div class="quiz-brand">moodé.</div><div class="quiz-meta"><span>FIND YOUR SCENT</span><span>${quizStep + 1} / ${questions.length}</span></div><div class="quiz-progress" role="progressbar" aria-label="질문 진행" aria-valuenow="${quizStep + 1}" aria-valuemin="1" aria-valuemax="${questions.length}">${questions.map((_,index) => `<span class="${index < quizStep ? 'complete' : index === quizStep ? 'current' : ''}"></span>`).join('')}</div><h2 id="quiz-title" tabindex="-1">${question.title}</h2><p class="quiz-subtitle" id="quiz-subtitle">${question.subtitle}</p><fieldset class="quiz-options" aria-labelledby="quiz-title" aria-describedby="quiz-subtitle"><legend class="sr-only">${question.title}</legend>${question.options.map(option => `<label class="quiz-option"><input type="radio" name="${question.id}" value="${option.value}" ${selected === option.value ? 'checked' : ''}><span class="option-symbol" aria-hidden="true">${option.symbol}</span><strong>${option.label}</strong><small>${option.description}</small></label>`).join('')}</fieldset><div class="quiz-actions"><button class="quiz-back" id="quiz-back" ${quizStep === 0 ? 'disabled' : ''}>이전 질문</button><button class="button primary" id="quiz-next" ${!selected ? 'disabled' : ''}>${quizStep === questions.length - 1 ? '나의 향 확인하기' : '다음 질문'}</button></div><p class="quiz-privacy">이름이나 연락처 없이, 취향만으로 찾아요.</p>`;
  $('#quiz-dialog').scrollTop = 0;
}

function renderResult() {
  if (!completeAnswers()) return;
  const ranked = recommend(answers);
  const {product, reasons} = ranked[0];
  storage.set('answers', answers);
  $('#quiz-content').innerHTML = `<div class="result-header"><p class="eyebrow">YOUR SCENT, YOUR MOOD</p><h2 id="quiz-title" tabindex="-1">당신을 닮은 향을 찾았어요.</h2><p>지금의 취향에 가장 잘 어울리는 무드</p></div><div class="result-main"><img class="result-image" src="${product.image}" alt="추천 향수 ${product.name}" width="1254" height="1254"><div><p class="result-english">${product.english}</p><h3>${product.name}</h3><p class="result-description">${product.description}</p><div class="result-tags">${product.tags.map(tag => `<span>#${tag.replaceAll(' ','')}</span>`).join('')}</div></div></div><div class="result-reasons"><h4>이 향을 추천하는 이유</h4><ul>${reasons.slice(0,3).map(reason => `<li>${reason}</li>`).join('')}</ul></div><div class="result-buttons"><button class="button primary" data-add="${product.id}">장바구니 담기 · ${won(product.price)}</button><button class="button secondary" data-product="${product.id}">향 자세히 보기</button></div><div class="result-more"><h4>함께 알아보면 좋은 향</h4><div class="result-alternatives">${ranked.slice(1,3).map(({product:other}) => `<button class="result-alt" data-product="${other.id}"><img src="${other.image}" alt="" width="1254" height="1254"><span><strong>${other.name}</strong><small>${other.family}</small></span></button>`).join('')}</div></div><button class="result-reset" id="quiz-reset">다른 무드로 다시 해보기</button><p class="result-method">선택한 향 계열·분위기·사용 상황·진하기를 반영한 취향 추천입니다.</p>`;
  $('#quiz-dialog').scrollTop = 0;
}

function startQuiz() {
  if (completeAnswers()) renderResult(); else { quizStep = 0; renderQuestion(); }
  openDialog('quiz-dialog');
}

function openArticle(key) {
  const sweet = key === 'sweet';
  const chosen = sweet ? ['peach','rose'] : ['linen','fig'];
  const title = sweet ? '당신의 달콤함은 어떤 모양인가요?' : '일상의 여백을 채워주는 향.';
  const lead = sweet ? '같은 부드러움도 서로 다른 장면이 돼요. 말랑한 오후와 분홍빛 저녁, 오늘의 나에게 더 가까운 향을 만나보세요.' : '어깨의 힘을 빼고 싶을 때, 깨끗한 코튼과 차분한 초록빛을 떠올려보세요. 편안함도 저마다의 취향이 있으니까요.';
  $('#article-content').innerHTML = `<p class="eyebrow dialog-eyebrow">A LITTLE SCENT NOTE</p><h2 id="article-title">${title}</h2><p class="article-lead">${lead}</p><div class="article-pair">${chosen.map(id => { const product = byId(id); return `<article><img src="${product.image}" alt="${product.name}" width="1254" height="1254"><h3>${product.name}</h3><p>${product.story}</p><button class="text-link" data-product="${id}">이 향 자세히 보기</button></article>`; }).join('')}</div>`;
  openDialog('article-dialog');
}

document.addEventListener('click', event => {
  const target = event.target.closest('button, a');
  if (!target) return;
  if (target.hasAttribute('data-close')) { target.closest('dialog').close(); return; }
  if (target.hasAttribute('data-quiz')) { startQuiz(); return; }
  if (target.dataset.product) { openProduct(target.dataset.product); return; }
  if (target.dataset.wish) { toggleWishlist(target.dataset.wish); return; }
  if (target.dataset.add) { addToCart(target.dataset.add); return; }
  if (target.dataset.filter) {
    currentFilter = target.dataset.filter;
    $$('.filter').forEach(button => { const selected = button === target; button.classList.toggle('active', selected); button.setAttribute('aria-pressed', String(selected)); });
    renderProducts(); return;
  }
  if (target.dataset.article) { openArticle(target.dataset.article); return; }
  if (target.hasAttribute('data-shop')) { $$('dialog[open]').forEach(dialog => dialog.close()); $('#collection').scrollIntoView({behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'}); return; }
  if (target.dataset.search) { $('#search-input').value = target.dataset.search; renderSearch(); $('#search-input').focus(); return; }
  if (target.dataset.cartQuantity) {
    const id = target.dataset.cartQuantity;
    const delta = Number(target.dataset.delta);
    if (!cart[id]) return;
    cart[id] = Math.min(99, Math.max(1, cart[id] + delta)); storage.set('cart', cart); updateCounts(); renderCart(id, target.dataset.delta); return;
  }
  if (target.dataset.cartRemove) { const id = target.dataset.cartRemove; delete cart[id]; storage.set('cart',cart); updateCounts(); renderCart(); $('#cart-content button')?.focus({preventScroll:true}); showToast('장바구니에서 삭제했어요.'); return; }
  switch (target.id) {
    case 'search-open': openDialog('search-dialog'); renderSearch(); $('#search-input').focus(); break;
    case 'search-reset': $('#search-input').value = ''; renderSearch(); $('#search-input').focus(); break;
    case 'wishlist-open': renderWishlist(); openDialog('wishlist-dialog'); break;
    case 'cart-open': renderCart(); openDialog('cart-dialog'); break;
    case 'cart-clear': Object.keys(cart).forEach(id => delete cart[id]); storage.set('cart',cart); updateCounts(); renderCart(); $('#cart-content button')?.focus({preventScroll:true}); showToast('장바구니를 비웠어요.'); break;
    case 'detail-minus': setDetailQuantity(-1); break;
    case 'detail-plus': setDetailQuantity(1); break;
    case 'detail-add': if (detailProduct) addToCart(detailProduct.id,detailQuantity); break;
    case 'quiz-back': if (quizStep > 0) { quizStep -= 1; renderQuestion(); $('#quiz-title').focus({preventScroll:true}); } break;
    case 'quiz-next':
      if (!answers[questions[quizStep].id]) return;
      if (quizStep === questions.length - 1) renderResult(); else { quizStep += 1; renderQuestion(); }
      $('#quiz-title').focus({preventScroll:true}); break;
    case 'quiz-reset': answers = {}; storage.set('answers', {}); quizStep = 0; renderQuestion(); $('#quiz-title').focus({preventScroll:true}); break;
  }
});

$('#search-input').addEventListener('input', renderSearch);
$('#quiz-dialog').addEventListener('change', event => {
  if (!event.target.matches('input[type="radio"]')) return;
  const question = questions[quizStep];
  if (question.options.some(option => option.value === event.target.value)) {
    answers[question.id] = event.target.value;
    $('#quiz-next').disabled = false;
  }
});
$$('dialog').forEach(dialog => {
  dialog.addEventListener('click', event => {
    if (event.target !== dialog) return;
    const bounds = dialog.getBoundingClientRect();
    if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
  });
  dialog.addEventListener('close', () => {
    const toast = $('#toast');
    if (toast && dialog.contains(toast)) { document.body.append(toast); toast.classList.remove('show'); }
  });
});

renderProducts();
updateCounts();

})();
