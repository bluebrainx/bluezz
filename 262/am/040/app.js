(() => {
  'use strict';
  const products = window.PERFUMES || [];
  const $ = (s, root=document) => root.querySelector(s);
  const $$ = (s, root=document) => [...root.querySelectorAll(s)];
  const byId = id => products.find(p => p.id === id);
  const money = value => new Intl.NumberFormat('ko-KR').format(value) + '원';
  const heart = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 4.7a5.5 5.5 0 0 0-7.8 0L12 5.8l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.5a5.5 5.5 0 0 0 0-7.8Z"/></svg>';
  const plus = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';
  const safe = value => String(value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const read = (key,fallback) => {try {return JSON.parse(localStorage.getItem(key)) || fallback;} catch {return fallback;}};
  const storedCart = read('sillage-cart-v1',{});
  const storedWishes = read('sillage-wishes-v1',[]);
  const state = {brand:'all',family:'all',price:'all',sort:'curated',query:'',limit:12,wishesOnly:false,cart:{},wishes:[]};
  if (storedCart && typeof storedCart === 'object' && !Array.isArray(storedCart)) for(const [id,qty] of Object.entries(storedCart)) if(byId(id) && Number.isInteger(qty) && qty>0) state.cart[id]=Math.min(99,qty);
  if(Array.isArray(storedWishes)) state.wishes=[...new Set(storedWishes.filter(id=>byId(id)))];
  let toastTimer;
  let layoutFrame;
  function layoutGrid(){
    cancelAnimationFrame(layoutFrame);
    layoutFrame=requestAnimationFrame(()=>{const grid=$('#product-grid');const gap=parseFloat(getComputedStyle(grid).columnGap)||26;$$('.product-card').forEach(card=>{card.style.gridRowEnd='span '+Math.ceil(card.getBoundingClientRect().height+gap);});});
  }
  window.addEventListener('resize',layoutGrid);
  document.fonts.ready.then(layoutGrid);
  const save = () => {try{localStorage.setItem('sillage-cart-v1',JSON.stringify(state.cart));localStorage.setItem('sillage-wishes-v1',JSON.stringify(state.wishes));}catch{}};
  const notify = message => {const el=$('#toast');el.textContent=message;el.classList.add('visible');clearTimeout(toastTimer);toastTimer=setTimeout(()=>el.classList.remove('visible'),2500);};
  const normalize = text => text.toLocaleLowerCase().replace(/\s+/g,'');
  function visibleProducts(){
    let result=products.filter(p => (state.brand==='all'||p.brand===state.brand)&&(state.family==='all'||p.family===state.family)&&(!state.wishesOnly||state.wishes.includes(p.id))&&(!state.query||normalize([p.name,p.brand,p.brandKo,p.description,...p.notes].join(' ')).includes(normalize(state.query))));
    if(state.price==='under200')result=result.filter(p=>p.price<200000);
    if(state.price==='200to300')result=result.filter(p=>p.price>=200000&&p.price<300000);
    if(state.price==='over300')result=result.filter(p=>p.price>=300000);
    if(state.sort==='price-asc')result.sort((a,b)=>a.price-b.price);
    if(state.sort==='price-desc')result.sort((a,b)=>b.price-a.price);
    if(state.sort==='name')result.sort((a,b)=>a.name.localeCompare(b.name,'ko'));
    return result;
  }
  function updateCounts(){
    const count=Object.values(state.cart).reduce((a,b)=>a+b,0);
    $('#cart-count').textContent=`(${count})`;
    $('#cart-toggle').setAttribute('aria-label',`장바구니 열기, 상품 ${count}개`);
    $('#wish-count').textContent=state.wishes.length;
    $('#wish-count').hidden=!state.wishes.length;
    $('#wishlist-toggle').setAttribute('aria-label',`찜한 향수 보기, ${state.wishes.length}개`);
  }
  function render(keepLimit=false){
    if(!keepLimit)state.limit=12;
    const allItems=visibleProducts();
    const items=allItems.slice(0,state.limit);
    $('#product-grid').innerHTML=items.map((p,i)=>`<article class="product-card" data-product="${p.id}"><button class="product-favorite" data-wish="${p.id}" aria-label="${safe(p.name)} ${state.wishes.includes(p.id)?'찜 해제':'찜하기'}" aria-pressed="${state.wishes.includes(p.id)}">${heart}</button><button class="product-image-button" data-detail="${p.id}" aria-label="${safe(p.name)} 상세 보기"><span class="product-tag">${safe(p.tag||p.familyLabel)}</span><span class="product-image"><img src="${safe(p.image)}" alt="${safe(p.brandKo+' '+p.name+' 향수 보틀')}" ${i<3?'fetchpriority="high"':'loading="lazy"'} width="400" height="400"></span></button><div class="product-copy"><p class="product-brand">${safe(p.brand)}</p><h2><button class="product-name" data-detail="${p.id}">${safe(p.name)}</button></h2><p class="product-spec">${safe(p.type)} · ${safe(p.size)}</p><p class="product-price">${new Intl.NumberFormat('ko-KR').format(p.price)}<span>원</span></p></div><div class="product-action-row"><button class="product-add" data-add="${p.id}" aria-label="${safe(p.name)} 장바구니 담기"><span>ADD TO BAG · 담기</span><span class="add-icon">${plus}</span></button><button class="product-buy" data-buy="${p.id}" aria-label="${safe(p.name)} 구매하기">구매하기</button></div></article>`).join('');
    $('#result-count').textContent=`${allItems.length} fragrances · 예시 가격${state.wishesOnly?' · 찜한 향수':''}`;
    $('#catalog-pagination').hidden=items.length===0||items.length>=allItems.length;
    $('#shown-count').textContent=`전체 ${allItems.length}개 중 ${items.length}개 표시`;
    $('#load-more').textContent=`향수 ${Math.min(12,allItems.length-items.length)}개 더 보기`;
    $('#empty-state').hidden=items.length>0;
    $('#empty-title').textContent=state.wishesOnly&&!state.wishes.length?'마음에 남은 향을 모아보세요':'조건에 맞는 향수가 없어요';
    $('#empty-description').textContent=state.wishesOnly&&!state.wishes.length?'향수의 하트를 누르면 이곳에서 다시 만날 수 있어요.':'검색어나 필터를 바꿔 새로운 향을 발견해보세요.';
    $('#collection-title').innerHTML=state.wishesOnly?'Your scent list<span class="title-period">.</span>':'The perfume edit<span class="title-period">.</span>';
    $$('.brand-tabs button').forEach(b=>b.setAttribute('aria-pressed',b.dataset.brand===state.brand));
    $('#wishlist-toggle').setAttribute('aria-pressed',state.wishesOnly);
    updateCounts();
    layoutGrid();
  }
  function openDialog(id){const dialog=document.getElementById(id);if(!dialog.open)dialog.showModal();document.body.classList.add('modal-open');}
  function closeDialog(id){document.getElementById(id).close();if(!$$('dialog[open]').length)document.body.classList.remove('modal-open');}
  $$('dialog').forEach(dialog=>{
    dialog.addEventListener('close',()=>{if(!$$('dialog[open]').length)document.body.classList.remove('modal-open');});
    dialog.addEventListener('click',event=>{if(event.target!==dialog)return;const r=dialog.getBoundingClientRect();if(event.clientX<r.left||event.clientX>r.right||event.clientY<r.top||event.clientY>r.bottom)closeDialog(dialog.id);});
  });
  function toggleWish(id){
    const selected=state.wishes.includes(id);
    state.wishes=selected?state.wishes.filter(x=>x!==id):[...state.wishes,id];
    save();
    const focused=document.activeElement?.dataset.wish===id;
    if(state.wishesOnly)render();else updateCounts();
    $$(`[data-wish="${id}"]`).forEach(b=>{b.setAttribute('aria-pressed',!selected);b.setAttribute('aria-label',`${byId(id).name} ${selected?'찜하기':'찜 해제'}`);});
    if(focused&&state.wishesOnly&&!$('#product-dialog').open)($('#product-grid [data-wish]')||$('#empty-reset')).focus();
    if($('#product-dialog').open)$('#detail-status').textContent=selected?'위시리스트에서 삭제했어요.':'위시리스트에 담았어요.';
    notify(selected?'위시리스트에서 삭제했어요.':'위시리스트에 담았어요.');
  }
  function addToCart(id){
    const qty=state.cart[id]||0;
    if(qty>=99){notify('한 상품은 최대 99개까지 담을 수 있어요.');return;}
    state.cart[id]=qty+1;save();updateCounts();notify('장바구니에 향수를 담았어요.');
    if($('#product-dialog').open)$('#detail-status').textContent='장바구니에 담았어요. 총 '+state.cart[id]+'개를 선택하셨습니다.';
    if($('#cart-dialog').open)renderCart();
  }
  function showDetail(id){const p=byId(id);if(!p)return;
    $('#product-detail').innerHTML=`<div class="detail-layout"><div class="detail-image"><img src="${safe(p.image)}" alt="${safe(p.name)} 향수 보틀"></div><div class="detail-copy"><p class="product-brand">${safe(p.brand)}</p><h2 id="detail-name">${safe(p.name)}</h2><p class="product-spec">${safe(p.type)} · ${safe(p.size)}</p><p class="detail-description">${safe(p.description)}</p><div class="scent-notes" aria-label="향의 주요 노트">${p.notes.map(n=>`<span>${safe(n)}</span>`).join('')}</div><p class="product-price">${money(p.price)}</p><div class="detail-actions"><button class="solid-button detail-buy" data-buy="${p.id}">구매하기</button><button class="outline-button detail-add" data-add="${p.id}">장바구니 담기</button><button class="outline-button product-favorite-inline" data-wish="${p.id}" aria-label="${safe(p.name)} ${state.wishes.includes(p.id)?'찜 해제':'찜하기'}" aria-pressed="${state.wishes.includes(p.id)}">${heart}</button></div><p class="detail-status" id="detail-status" role="status" aria-live="polite"></p><p class="detail-price-note">디자인 확인용 예시 가격 · 실제 판매가와 다를 수 있습니다.</p><a class="official-link" href="${safe(p.source)}" target="_blank" rel="noopener noreferrer">브랜드 공식 상품 정보</a></div></div>`;
    openDialog('product-dialog');
  }
  function startCheckout(items){
    ['product-dialog','cart-dialog'].forEach(id=>{if(document.getElementById(id).open)closeDialog(id);});
    window.dispatchEvent(new CustomEvent('sillage:checkout',{detail:{items}}));
  }
  const cartEntries=()=>Object.entries(state.cart).map(([id,qty])=>({product:byId(id),qty})).filter(x=>x.product);
  function renderCart(){const entries=cartEntries();
    if(!entries.length){$('#cart-body').innerHTML='<div class="cart-empty"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7h14l1 14H4L5 7Z"/><path d="M8 8V6a4 4 0 0 1 8 0v2"/></svg><h3>당신의 향을 기다리고 있어요.</h3><p>컬렉션에서 마음에 드는 향수를 담아보세요.</p><button class="solid-button" data-close="cart-dialog">컬렉션 둘러보기</button></div>';return;}
    const total=entries.reduce((sum,{product:p,qty})=>sum+p.price*qty,0);
    $('#cart-body').innerHTML=`<div class="cart-items">${entries.map(({product:p,qty})=>`<article class="cart-item"><img src="${safe(p.image)}" alt="${safe(p.name)}"><div><p class="cart-item-brand">${safe(p.brand)}</p><h3>${safe(p.name)}</h3><small>${safe(p.size)} · ${safe(p.type)}</small><p class="cart-item-price">${money(p.price*qty)}</p><div class="qty-control" aria-label="${safe(p.name)} 수량"><button data-qty="${p.id}" data-delta="-1" aria-label="${safe(p.name)} 수량 줄이기" ${qty===1?'disabled':''}>−</button><span>${qty}</span><button data-qty="${p.id}" data-delta="1" aria-label="${safe(p.name)} 수량 늘리기" ${qty===99?'disabled':''}>+</button></div></div><button class="cart-remove" data-remove="${p.id}" aria-label="${safe(p.name)} 삭제">삭제</button></article>`).join('')}</div><div class="cart-summary"><div class="summary-row"><span>상품 수량</span><span>${entries.reduce((a,x)=>a+x.qty,0)}개</span></div><div class="summary-row"><span>배송비</span><span>판매 설정 후 안내</span></div><div class="summary-row summary-total"><span>상품 금액 합계</span><span>${money(total)}</span></div><button class="solid-button" id="cart-checkout">구매하기</button><p>디자인 데모의 예시 금액입니다.<br>실제 결제 및 주문 접수는 이루어지지 않습니다.</p></div>`;
  }
  function resetFilters(){state.brand='all';state.family='all';state.price='all';state.sort='curated';state.query='';state.wishesOnly=false;$('#search-input').value='';$('#family-select').value='all';$('#price-select').value='all';$('#sort-select').value='curated';render();}
  function setSearch(open){$('#search-panel').hidden=!open;$('#search-toggle').setAttribute('aria-expanded',open);if(open)$('#search-input').focus();else{state.query='';$('#search-input').value='';render();$('#search-toggle').focus();}}
  document.addEventListener('click',event=>{
    const b=event.target.closest('button,a');if(!b)return;
    if(b.dataset.close){closeDialog(b.dataset.close);return;}
    if(b.dataset.wish){toggleWish(b.dataset.wish);return;}
    if(b.dataset.add){addToCart(b.dataset.add);return;}
    if(b.dataset.buy){startCheckout([{id:b.dataset.buy,qty:1}]);return;}
    if(b.dataset.detail){showDetail(b.dataset.detail);return;}
    if(b.dataset.brand){state.brand=b.dataset.brand;render();return;}
    if(b.dataset.jumpBrand){resetFilters();state.brand=b.dataset.jumpBrand;render();$('#collection').scrollIntoView({behavior:'smooth'});return;}
    if(b.hasAttribute('data-reset')){resetFilters();return;}
    if(b.dataset.qty){const id=b.dataset.qty;state.cart[id]=Math.max(1,Math.min(99,state.cart[id]+Number(b.dataset.delta)));save();updateCounts();renderCart();const replacement=$(`[data-qty="${id}"][data-delta="${b.dataset.delta}"]`);if(replacement&&!replacement.disabled)replacement.focus();else $(`[data-qty="${id}"][data-delta="${-Number(b.dataset.delta)}"]`)?.focus();return;}
    if(b.dataset.remove){delete state.cart[b.dataset.remove];save();updateCounts();renderCart();($('#cart-body [data-remove]')||$('#cart-body [data-close]'))?.focus();notify('장바구니에서 삭제했어요.');return;}
    if(b.id==='cart-checkout'){startCheckout(cartEntries().map(({product,qty})=>({id:product.id,qty})));}

  });
  $('#load-more').addEventListener('click',()=>{const firstNew=state.limit;state.limit+=12;render(true);$$('.product-image-button')[firstNew]?.focus({preventScroll:true});});
  $('#search-toggle').addEventListener('click',()=>setSearch($('#search-panel').hidden));
  $('#search-close').addEventListener('click',()=>setSearch(false));
  $('#search-input').addEventListener('input',e=>{state.query=e.target.value.trim();render();});
  $('#wishlist-toggle').addEventListener('click',()=>{state.wishesOnly=!state.wishesOnly;state.brand='all';state.family='all';state.price='all';state.query='';$('#search-input').value='';$('#family-select').value='all';$('#price-select').value='all';render();$('#collection').scrollIntoView({behavior:'smooth'});});
  $('#filter-toggle').addEventListener('click',()=>{const panel=$('#filter-panel');panel.hidden=!panel.hidden;$('#filter-toggle').setAttribute('aria-expanded',!panel.hidden);});
  $('#family-select').addEventListener('change',e=>{state.family=e.target.value;render();});
  $('#price-select').addEventListener('change',e=>{state.price=e.target.value;render();});
  $('#sort-select').addEventListener('change',e=>{state.sort=e.target.value;render();});
  $('#reset-filters').addEventListener('click',resetFilters);
  $('#empty-reset').addEventListener('click',resetFilters);
  $('#cart-toggle').addEventListener('click',()=>{renderCart();openDialog('cart-dialog');});
  $('#demo-info').addEventListener('click',()=>{$('#info-content').innerHTML='<p class="eyebrow">INFORMATION</p><h2 id="info-title">About this store.</h2><h3>실라주 향수 편집숍 데모</h3><p>이 사이트는 다양한 브랜드의 향수를 탐색하는 홈페이지 디자인입니다. 상품명과 이미지는 각 브랜드 제품을 소개하기 위해 사용했으며, 각 브랜드의 공식 판매 사이트를 의미하지 않습니다.</p><p>가격은 예시이며 재고·배송·결제 서비스는 아직 연결되지 않았습니다. 찜과 장바구니는 현재 브라우저에 저장됩니다.</p><button class="solid-button" data-close="info-dialog">확인</button>';openDialog('info-dialog');});
  render();
})();
