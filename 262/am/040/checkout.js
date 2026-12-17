(() => {
  'use strict';
  const dialog=document.getElementById('checkout-dialog');
  const content=document.getElementById('checkout-content');
  const products=window.PERFUMES||[];
  const byId=id=>products.find(p=>p.id===id);
  const $=selector=>content.querySelector(selector);
  const money=value=>new Intl.NumberFormat('ko-KR').format(value)+'원';
  const escape=value=>String(value).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  let selection=[];
  let trigger=null;

  // Illustrative prices and no merchant gateway: never send or persist PII.
  // A production payment integration needs server-verified prices and orders,
  // plus a provider-hosted payment UI. Never collect card credentials here.
  function openCheckout(items){
    const unique=new Map();
    for(const item of Array.isArray(items)?items:[]){
      if(!item||!byId(item.id))continue;
      const qty=Number(item.qty);
      if(!Number.isInteger(qty)||qty<1)continue;
      unique.set(item.id,Math.min(99,(unique.get(item.id)||0)+qty));
    }
    selection=[...unique].map(([id,qty])=>({id,qty}));
    if(!selection.length)return;
    trigger=document.activeElement;
    content.innerHTML=`
      <div class="checkout-header"><div><p class="eyebrow">SILLAGE · 주문 / 결제</p><h2 id="checkout-title">Checkout<span>.</span></h2></div><p class="checkout-heading-note">당신의 향을 만나는 마지막 단계</p><button type="button" class="dialog-close" data-checkout-close aria-label="주문·결제 창 닫기">×</button></div>
      <div class="checkout-availability" role="note"><strong>결제 서비스 준비 중</strong> · 주문 화면을 미리 살펴보실 수 있습니다. 실제 결제·주문 접수는 진행되지 않습니다.</div>
      <form id="checkout-form" autocomplete="on">
        <div class="checkout-layout">
          <div class="checkout-fields">
            <fieldset><legend>배송 정보 <span>SHIPPING DETAILS</span></legend>
              <div class="checkout-field-row">
                <div class="checkout-field"><label for="checkout-name">받는 분 <span>필수</span></label><input id="checkout-name" name="recipient" autocomplete="shipping name" type="text" placeholder="이름" required maxlength="50"></div>
                <div class="checkout-field"><label for="checkout-phone">연락처 <span>필수</span></label><input id="checkout-phone" name="phone" autocomplete="shipping tel" inputmode="tel" type="tel" placeholder="010-1234-5678" required maxlength="16"></div>
              </div>
              <div class="checkout-field"><label for="checkout-email">이메일 <span>필수</span></label><input id="checkout-email" name="email" autocomplete="email" type="email" placeholder="example@email.com" required maxlength="100"><p class="field-helper">결제 서비스 연결 후 주문 안내를 받을 이메일입니다.</p></div>
              <div class="checkout-field checkout-field-postcode"><label for="checkout-postcode">우편번호 <span>필수</span></label><input id="checkout-postcode" name="postcode" autocomplete="shipping postal-code" type="text" inputmode="numeric" pattern="[0-9]{5}" placeholder="우편번호 5자리" title="숫자 5자리의 우편번호를 입력해 주세요." required maxlength="5"></div>
              <div class="checkout-field"><label for="checkout-address">주소 <span>필수</span></label><input id="checkout-address" name="address" autocomplete="shipping address-line1" type="text" placeholder="도로명 또는 지번 주소" required minlength="5" maxlength="160"></div>
              <div class="checkout-field"><label for="checkout-address-detail">상세 주소 <span>선택</span></label><input id="checkout-address-detail" name="addressDetail" autocomplete="shipping address-line2" type="text" placeholder="동·호수 등 상세 주소" maxlength="120"></div>
              <div class="checkout-field"><label for="checkout-delivery-note">배송 요청사항 <span>선택</span></label><select id="checkout-delivery-note" name="deliveryNote"><option value="">배송 요청사항을 선택해 주세요.</option><option value="door">문 앞에 놓아주세요.</option><option value="security">경비실에 맡겨주세요.</option><option value="locker">무인 택배함에 넣어주세요.</option><option value="call">배송 전에 연락해 주세요.</option><option value="custom">직접 입력</option></select></div>
              <div class="checkout-field" id="checkout-custom-note-wrap" hidden><label for="checkout-custom-note">배송 요청사항 직접 입력</label><textarea id="checkout-custom-note" name="customNote" maxlength="200" placeholder="배송 시 참고할 내용을 적어 주세요."></textarea></div>
            </fieldset>
            <fieldset><legend>결제 수단 <span>PAYMENT METHOD</span></legend><div class="payment-methods">
              <label class="payment-option"><input type="radio" name="paymentMethod" value="card" checked><span>신용·체크카드</span></label>
              <label class="payment-option"><input type="radio" name="paymentMethod" value="kakaopay"><span>카카오페이</span></label>
              <label class="payment-option"><input type="radio" name="paymentMethod" value="naverpay"><span>네이버페이</span></label>
              <label class="payment-option"><input type="radio" name="paymentMethod" value="transfer"><span>계좌이체</span></label>
            </div><p class="payment-explanation" id="payment-explanation">카드 결제 선택 화면입니다. 결제 서비스 연결 후 카드사의 안전한 결제창으로 이동합니다.</p></fieldset>
            <label class="checkout-consent"><input id="checkout-consent" type="checkbox" required><span>선택한 상품, 수량과 예시 금액을 확인했습니다. <span aria-hidden="true">(필수)</span></span></label>
            <p class="checkout-privacy"><strong>현재 입력 정보는 전송·저장되지 않습니다.</strong> 주문 창을 닫으면 입력 내용이 지워집니다. 카드번호나 비밀번호는 입력받지 않습니다.</p>
          </div>
          <aside class="checkout-summary" aria-label="주문 요약"><h3>Your selection.</h3><p class="summary-subtitle" id="checkout-item-count"></p><div class="checkout-items" id="checkout-items"></div><div class="checkout-totals"><div class="summary-row"><span>상품 금액</span><span id="checkout-subtotal"></span></div><div class="summary-row"><span>배송비</span><span>판매 설정 후 안내</span></div><div class="summary-row summary-total"><span>예시 상품 합계</span><strong id="checkout-total"></strong></div><p class="checkout-total-note">배송비 미포함 · 표시된 가격은 디자인 확인용 예시입니다.</p></div><button class="solid-button checkout-submit" type="submit" id="checkout-submit">결제하기</button><p class="checkout-submit-note">결제 서비스 연결 전에는 금액이 청구되지 않습니다.</p><button type="button" class="checkout-back" data-checkout-close>계속 쇼핑하기</button><div class="checkout-payment-status" id="checkout-payment-status" tabindex="-1" role="alert" hidden></div></aside>
        </div>
      </form>`;
    renderSummary();
    if(!dialog.open)dialog.showModal();
    dialog.scrollTop=0;
    document.body.classList.add('modal-open');
    const form=$('#checkout-form');
    const phone=$('#checkout-phone');
    phone.addEventListener('input',()=>phone.setCustomValidity(''));
    phone.addEventListener('blur',validatePhone);
    form.addEventListener('submit',event=>{
      event.preventDefault();
      validatePhone();
      $('#checkout-name').setCustomValidity($('#checkout-name').value.trim()?'':'받는 분의 이름을 입력해 주세요.');
      $('#checkout-address').setCustomValidity($('#checkout-address').value.trim().length>=5?'':'배송받을 주소를 5자 이상 입력해 주세요.');
      if(!form.reportValidity())return;
      showPaymentUnavailable();
    });
    form.addEventListener('input',event=>{
      const target=event.target;
      if(target.id==='checkout-name'||target.id==='checkout-address')target.setCustomValidity('');
    });
  }
  function validatePhone(){
    const field=$('#checkout-phone');
    const digits=field.value.replace(/[\s-]/g,'');
    field.setCustomValidity(/^0\d{8,10}$/.test(digits)?'':'연락 가능한 전화번호를 입력해 주세요. 예: 010-1234-5678');
  }
  function renderSummary(){
    const total=selection.reduce((sum,item)=>sum+byId(item.id).price*item.qty,0);
    const count=selection.reduce((sum,item)=>sum+item.qty,0);
    $('#checkout-item-count').textContent=`${selection.length}종 · 총 ${count}개`;
    $('#checkout-items').innerHTML=selection.map(item=>{const p=byId(item.id);return `<article class="checkout-item"><img src="${escape(p.image)}" alt="${escape(p.name)}"><div><p class="product-brand">${escape(p.brand)}</p><h4>${escape(p.name)}</h4><p class="checkout-item-spec">${escape(p.type)} · ${escape(p.size)}</p><div class="checkout-item-bottom"><div class="qty-control" aria-label="${escape(p.name)} 주문 수량"><button type="button" data-checkout-qty="${p.id}" data-step="-1" aria-label="${escape(p.name)} 주문 수량 줄이기" ${item.qty===1?'disabled':''}>−</button><span>${item.qty}</span><button type="button" data-checkout-qty="${p.id}" data-step="1" aria-label="${escape(p.name)} 주문 수량 늘리기" ${item.qty===99?'disabled':''}>+</button></div><span class="checkout-item-price">${money(p.price*item.qty)}</span></div></div></article>`;}).join('');
    $('#checkout-subtotal').textContent=money(total);
    $('#checkout-total').textContent=money(total);
    $('#checkout-submit').textContent=money(total)+' 결제하기';
  }
  function showPaymentUnavailable(){
    const status=$('#checkout-payment-status');
    const brands=new Map();
    selection.forEach(({id})=>{const p=byId(id);if(!brands.has(p.brand))brands.set(p.brand,{brandKo:p.brandKo,source:p.source});});
    status.innerHTML=`<h4>아직 결제하실 수 없습니다.</h4><p>현재 결제 서비스를 준비하고 있습니다. 입력하신 배송 정보는 전송되지 않았고, 결제되거나 주문이 접수되지 않았습니다.</p><p>실제 상품 구매는 브랜드 공식몰에서 확인하실 수 있습니다.</p>${[...brands.values()].map(p=>`<a href="${escape(p.source)}" target="_blank" rel="noopener noreferrer">${escape(p.brandKo)} 공식 상품 보기</a>`).join('')}`;
    status.hidden=false;status.focus();status.scrollIntoView({behavior:'smooth',block:'nearest'});
  }
  content.addEventListener('click',event=>{
    const button=event.target.closest('button');if(!button)return;
    if(button.hasAttribute('data-checkout-close')){dialog.close();return;}
    if(button.dataset.checkoutQty){
      const item=selection.find(p=>p.id===button.dataset.checkoutQty);if(!item)return;
      item.qty=Math.max(1,Math.min(99,item.qty+Number(button.dataset.step)));
      $('#checkout-payment-status').hidden=true;renderSummary();
      const replacement=$(`[data-checkout-qty="${item.id}"][data-step="${button.dataset.step}"]`);
      if(replacement&&!replacement.disabled)replacement.focus();else $(`[data-checkout-qty="${item.id}"][data-step="${-Number(button.dataset.step)}"]`)?.focus();
    }
  });
  content.addEventListener('change',event=>{
    if(event.target.id==='checkout-delivery-note'){const custom=event.target.value==='custom';$('#checkout-custom-note-wrap').hidden=!custom;if(custom)$('#checkout-custom-note').focus();}
    if(event.target.name==='paymentMethod'){
      const messages={card:'카드 결제 선택 화면입니다. 결제 서비스 연결 후 카드사의 안전한 결제창으로 이동합니다.',kakaopay:'카카오페이 선택 화면입니다. 현재 간편결제는 준비 중입니다.',naverpay:'네이버페이 선택 화면입니다. 현재 간편결제는 준비 중입니다.',transfer:'계좌이체 선택 화면입니다. 현재 계좌이체 서비스는 준비 중입니다.'};
      $('#payment-explanation').textContent=messages[event.target.value];
    }
  });
  dialog.addEventListener('close',()=>{content.replaceChildren();selection=[];if(!document.querySelector('dialog[open]'))document.body.classList.remove('modal-open');if(trigger?.isConnected)trigger.focus({preventScroll:true});});
  window.addEventListener('sillage:checkout',event=>openCheckout(event.detail?.items));
})();
