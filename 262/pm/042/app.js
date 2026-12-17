(function () {
  'use strict';

  function start() {
    const config = window.HJ_CONFIG || {};
    const artworks = Array.isArray(window.HJ_ARTWORKS) ? window.HJ_ARTWORKS : [];
    const artworkMap = new Map(artworks.map(function (art) { return [String(art.id), art]; }));
    const storageKey = 'hj-saved-v1';
    const $ = function (selector) { return document.querySelector(selector); };
    const $$ = function (selector) { return Array.from(document.querySelectorAll(selector)); };
    const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
    const gallery = $('#galleryGrid');
    const form = $('#consultForm');
    const artDialog = $('#artDialog');
    const contactDialog = $('#contactDialog');
    const fileInput = $('#referenceUpload');
    const selectedContainer = $('#selectedArtwork');
    const clearArtworkButton = $('#clearArtwork');
    const toastElement = $('#toast');
    const dialogReturnFocus = new WeakMap();
    const suppressDialogFocus = new WeakSet();
    let toastTimer;
    let toastHideTimer;
    let storageWarningShown = false;
    let fileSequence = 0;
    let revealObserver;

    const state = {
      filter: '전체',
      query: '',
      savedOnly: false,
      saved: new Set(),
      selectedId: null,
      files: []
    };

    try {
      const stored = JSON.parse(window.localStorage.getItem(storageKey) || '[]');
      if (Array.isArray(stored)) {
        state.saved = new Set(stored.map(String).filter(function (id) { return artworkMap.has(id); }));
      }
    } catch (_) {
      // Saving remains available in this tab when browser storage is unavailable.
    }

    function text(value) {
      return typeof value === 'string' ? value : value == null ? '' : String(value);
    }

    function create(tag, className, content) {
      const element = document.createElement(tag);
      if (className) element.className = className;
      if (content !== undefined) element.textContent = text(content);
      return element;
    }

    function safeWebUrl(value) {
      try {
        const url = new URL(text(value));
        return url.protocol === 'https:' && !url.username && !url.password ? url.href : '';
      } catch (_) {
        return '';
      }
    }

    function safeImageUrl(value) {
      if (!text(value).trim()) return '';
      try {
        const url = new URL(text(value), document.baseURI);
        const sameOrigin = url.origin === window.location.origin;
        return url.protocol === 'https:' || (sameOrigin && ['http:', 'file:'].includes(url.protocol)) ? url.href : '';
      } catch (_) {
        return '';
      }
    }

    function announce(message) {
      if (!toastElement) return;
      window.clearTimeout(toastTimer);
      window.clearTimeout(toastHideTimer);
      const activeDialog = $$('dialog[open]').pop();
      const toastParent = activeDialog || document.body;
      if (toastElement.parentElement !== toastParent) toastParent.appendChild(toastElement);
      toastElement.hidden = false;
      toastElement.setAttribute('role', 'status');
      toastElement.setAttribute('aria-live', 'polite');
      toastElement.textContent = message;
      toastElement.classList.add('is-visible');
      toastTimer = window.setTimeout(function () {
        toastElement.classList.remove('is-visible');
        toastHideTimer = window.setTimeout(function () { toastElement.hidden = true; }, 250);
      }, 4200);
    }

    function scrollTo(element) {
      if (element) element.scrollIntoView({ behavior: motionPreference.matches ? 'auto' : 'smooth', block: 'start' });
    }

    function storeSaved() {
      try {
        window.localStorage.setItem(storageKey, JSON.stringify(Array.from(state.saved)));
        return true;
      } catch (_) {
        if (!storageWarningShown) {
          storageWarningShown = true;
          announce('브라우저 저장이 제한되어, 선택한 이미지는 현재 탭에서만 보관됩니다.');
        }
        return false;
      }
    }

    function bookmarkIcon() {
      const ns = 'http://www.w3.org/2000/svg';
      const svg = document.createElementNS(ns, 'svg');
      svg.setAttribute('viewBox', '0 0 24 24');
      svg.setAttribute('width', '20');
      svg.setAttribute('height', '20');
      svg.setAttribute('fill', 'none');
      svg.setAttribute('stroke', 'currentColor');
      svg.setAttribute('stroke-width', '1.6');
      svg.setAttribute('aria-hidden', 'true');
      const path = document.createElementNS(ns, 'path');
      path.setAttribute('d', 'M20.5 4.9a5.4 5.4 0 0 0-7.6 0L12 6l-1-1.1a5.4 5.4 0 0 0-7.6 7.6L12 21l8.5-8.5a5.4 5.4 0 0 0 0-7.6Z');
      path.setAttribute('stroke-linejoin', 'round');
      svg.appendChild(path);
      return svg;
    }

    function makeSaveButton(art, detail) {
      const button = create('button', detail ? 'button button-secondary detail-save' : 'save-button');
      button.type = 'button';
      button.dataset.save = String(art.id);
      button.appendChild(bookmarkIcon());
      if (detail) button.appendChild(create('span', 'save-button-text'));
      updateSaveButton(button);
      return button;
    }

    function updateSaveButton(button) {
      const id = button.dataset.save;
      const art = artworkMap.get(id);
      const saved = state.saved.has(id);
      button.classList.toggle('is-saved', saved);
      button.setAttribute('aria-pressed', String(saved));
      button.setAttribute('aria-label', text(art && art.title) + (saved ? ' 저장 해제' : ' 저장하기'));
      button.title = saved ? '저장 해제' : '저장하기';
      const label = button.querySelector('.save-button-text');
      if (label) label.textContent = saved ? '저장됨' : '이미지 저장';
      const svg = button.querySelector('svg');
      if (svg) svg.setAttribute('fill', saved ? 'currentColor' : 'none');
    }

    function makeArtworkImage(art, className) {
      const image = create('img', className);
      const imageUrl = safeImageUrl(art.image);
      image.alt = text(art.title) + ' — ' + text(art.style) + ' 스타일 참고 이미지';
      image.decoding = 'async';
      image.loading = 'lazy';
      if (imageUrl) image.src = imageUrl;
      image.addEventListener('error', function () {
        image.hidden = true;
        const parent = image.parentElement;
        if (parent && !parent.querySelector('.image-unavailable')) {
          parent.appendChild(create('span', 'image-unavailable', '이미지를 불러올 수 없습니다.'));
        }
      }, { once: true });
      return image;
    }

    function makeCard(art) {
      const card = create('article', 'art-card');
      card.dataset.artworkId = String(art.id);
      const visual = create('div', 'art-card-visual');
      const open = create('button', 'art-image-button');
      open.type = 'button';
      open.dataset.open = String(art.id);
      open.setAttribute('aria-label', text(art.title) + ' 자세히 보기');
      open.appendChild(makeArtworkImage(art));
      open.appendChild(create('span', 'art-card-hover', '자세히 보기 ↗'));
      visual.append(open, makeSaveButton(art, false));
      const info = create('div', 'art-card-info');
      info.append(
        create('p', 'art-card-label', art.style),
        create('h3', 'art-card-title', art.title),
        create('p', 'art-card-meta', art.motif)
      );
      card.append(visual, info);
      return card;
    }

    function updateControls() {
      $$('.filter-button[data-filter]').forEach(function (button) {
        const active = button.dataset.filter === state.filter;
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-pressed', String(active));
      });
      const savedToggle = $('#savedToggle');
      if (savedToggle) {
        savedToggle.classList.toggle('is-active', state.savedOnly);
        savedToggle.setAttribute('aria-pressed', String(state.savedOnly));
      }
      const count = $('#savedCount');
      if (count) count.textContent = String(state.saved.size);
      const clear = $('#clearSaved');
      if (clear) clear.disabled = state.saved.size === 0;
      $$('[data-save]').forEach(updateSaveButton);
    }

    function renderGallery() {
      if (!gallery) return;
      const query = state.query.trim().toLocaleLowerCase().replace(/한야/g, '한냐');
      const matches = artworks.filter(function (art) {
        const tags = Array.isArray(art.tags) ? art.tags : [];
        const categoryMatches = state.filter === '전체' || art.style === state.filter || tags.includes(state.filter);
        const savedMatches = !state.savedOnly || state.saved.has(String(art.id));
        const words = [art.title, art.motif, art.style].concat(tags).join(' ').toLocaleLowerCase().replace(/한야/g, '한냐');
        return categoryMatches && savedMatches && (!query || words.includes(query));
      });
      const fragment = document.createDocumentFragment();
      matches.forEach(function (art) { fragment.appendChild(makeCard(art)); });
      gallery.replaceChildren(fragment);
      const count = $('#galleryCount');
      if (count) count.textContent = String(matches.length);
      const empty = $('#emptyGallery');
      if (empty) {
        empty.hidden = matches.length > 0;
        const heading = empty.querySelector('h3');
        const description = empty.querySelector('p');
        const nothingSaved = state.savedOnly && state.saved.size === 0;
        if (heading) heading.textContent = nothingSaved ? '아직 모아 둔 이미지가 없어요.' : '조건에 맞는 이미지가 없어요.';
        if (description) description.textContent = nothingSaved ? '마음에 드는 이미지의 하트를 눌러 모아보세요.' : '검색어나 필터를 바꿔 다시 둘러보세요.';
      }
      updateControls();
    }

    function toggleSaved(id) {
      if (!artworkMap.has(id)) return;
      const saved = !state.saved.has(id);
      if (saved) state.saved.add(id);
      else state.saved.delete(id);
      const persisted = storeSaved();
      if (state.savedOnly) renderGallery();
      else updateControls();
      if (persisted || storageWarningShown) {
        if (persisted) announce(saved ? '마음에 드는 이미지에 저장했어요.' : '저장 목록에서 해제했어요.');
      }
    }

    function focusableElements(dialog) {
      return Array.from(dialog.querySelectorAll('button, [href], input, select, textarea, [tabindex]')).filter(function (element) {
        return !element.disabled && element.tabIndex >= 0 && !element.hidden && element.getClientRects().length > 0;
      });
    }

    function openDialog(dialog) {
      if (!dialog) return;
      if (dialog.open) return;
      dialogReturnFocus.set(dialog, document.activeElement);
      dialog.setAttribute('aria-modal', 'true');
      if (!dialog.hasAttribute('aria-labelledby') && !dialog.hasAttribute('aria-label')) {
        const heading = dialog.querySelector('h1, h2, h3');
        if (heading) {
          if (!heading.id) heading.id = (dialog.id || 'dialog') + 'Title';
          dialog.setAttribute('aria-labelledby', heading.id);
        }
      }
      if (typeof dialog.showModal === 'function') dialog.showModal();
      else {
        dialog.setAttribute('open', '');
        dialog.setAttribute('role', 'dialog');
      }
      document.documentElement.classList.add('dialog-open');
      window.requestAnimationFrame(function () {
        const first = dialog.querySelector('[autofocus]') || focusableElements(dialog)[0];
        if (first) first.focus({ preventScroll: true });
        else {
          dialog.tabIndex = -1;
          dialog.focus({ preventScroll: true });
        }
      });
    }

    function afterDialogClose(dialog) {
      if (toastElement && toastElement.parentElement === dialog) document.body.appendChild(toastElement);
      if (!$$('dialog[open]').length) document.documentElement.classList.remove('dialog-open');
      const restore = !suppressDialogFocus.has(dialog);
      suppressDialogFocus.delete(dialog);
      const previous = dialogReturnFocus.get(dialog);
      if (restore && previous && document.contains(previous)) previous.focus({ preventScroll: true });
    }

    function closeDialog(dialog, restoreFocus) {
      if (!dialog || !dialog.open) return;
      if (restoreFocus === false) suppressDialogFocus.add(dialog);
      if (typeof dialog.close === 'function') dialog.close();
      else {
        dialog.removeAttribute('open');
        afterDialogClose(dialog);
      }
    }

    $$('dialog').forEach(function (dialog) {
      dialog.addEventListener('close', function () { afterDialogClose(dialog); });
      dialog.addEventListener('click', function (event) {
        if (event.target !== dialog) return;
        const rect = dialog.getBoundingClientRect();
        if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) closeDialog(dialog);
      });
      dialog.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && typeof dialog.close !== 'function') {
          event.preventDefault();
          closeDialog(dialog);
        }
        if (event.key !== 'Tab') return;
        const focusable = focusableElements(dialog);
        if (!focusable.length) { event.preventDefault(); return; }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      });
    });

    function showArtwork(id) {
      const art = artworkMap.get(id);
      const content = $('#artDialogContent');
      if (!art || !content || !artDialog) return;
      const layout = create('div', 'detail-layout');
      const image = makeArtworkImage(art, 'detail-image');
      image.loading = 'eager';
      const body = create('div', 'detail-body');
      const heading = create('h2', 'detail-title', art.title);
      heading.id = 'artDialogTitle';
      artDialog.setAttribute('aria-labelledby', heading.id);
      body.append(
        create('p', 'eyebrow', 'STYLE REFERENCE'),
        heading,
        create('p', 'detail-meta', text(art.style) + ' · ' + text(art.motif)),
        create('p', 'detail-description', art.note),
        create('p', 'detail-disclaimer', '상담을 위한 스타일 참고 이미지이며, H&J의 작업 사진이 아닙니다.')
      );
      const sourceUrl = safeWebUrl(art.source);
      if (sourceUrl) {
        const source = create('a', 'detail-source', text(art.credit) || '이미지 원문 보기');
        source.href = sourceUrl;
        source.target = '_blank';
        source.rel = 'noopener noreferrer';
        source.setAttribute('aria-label', (text(art.credit) || '이미지 원문 보기') + ' (새 탭)');
        body.appendChild(source);
      }
      const actions = create('div', 'detail-actions');
      const select = create('button', 'button button-primary', '이 느낌으로 상담하기 ↗');
      select.type = 'button';
      select.dataset.select = id;
      actions.append(select, makeSaveButton(art, true));
      body.appendChild(actions);
      layout.append(image, body);
      content.replaceChildren(layout);
      openDialog(artDialog);
    }

    function radioValue(name) {
      if (!form) return '미선택';
      const input = form.querySelector('input[name="' + name + '"]:checked');
      return input ? text(input.value) : '미선택';
    }

    function makeSummary() {
      const art = state.selectedId ? artworkMap.get(state.selectedId) : null;
      const note = $('#customerNote');
      const lines = [
        'H&J 타투 상담 요청',
        '활동명: ' + (text(config.artist) || 'wabori_jxng'),
        '',
        '스타일: ' + radioValue('style'),
        '희망 부위: ' + radioValue('placement'),
        '희망 크기: ' + radioValue('size'),
        '희망 예산: ' + radioValue('budget'),
        '',
        '선택한 참고 이미지: ' + (art ? text(art.title) : '없음')
      ];
      if (art) {
        lines.push('참고 이미지 ID: ' + text(art.id));
        const source = safeWebUrl(art.source);
        if (source) lines.push('이미지 출처: ' + source);
        lines.push('※ 선택 이미지는 스타일 참고용입니다.');
      }
      lines.push('', '추가 메모:', note && note.value.trim() ? note.value.trim() : '없음', '', '첨부 예정 이미지:');
      if (state.files.length) {
        state.files.forEach(function (entry, index) {
          lines.push((index + 1) + '. ' + entry.file.name.replace(/[\r\n]/g, ' '));
        });
        lines.push('※ 이미지는 자동 전송되지 않습니다. 카카오톡에서 직접 첨부해 주세요.');
      } else lines.push('없음');
      return lines.join('\n');
    }

    function updateSummary() {
      const summary = $('#consultSummary');
      if (summary) summary.textContent = makeSummary();
    }

    function renderSelectedArtwork() {
      if (clearArtworkButton) clearArtworkButton.hidden = !state.selectedId;
      if (!selectedContainer) return;
      const art = state.selectedId ? artworkMap.get(state.selectedId) : null;
      selectedContainer.hidden = !art;
      selectedContainer.classList.toggle('has-selection', !!art);
      if (!art) {
        selectedContainer.replaceChildren(create('p', 'selected-artwork-empty', '참고 이미지에서 마음에 드는 스타일을 골라보세요.'));
        return;
      }
      const image = makeArtworkImage(art, 'selected-artwork-image');
      const content = create('div', 'selected-artwork-content');
      content.append(
        create('span', 'selected-artwork-label', '선택한 스타일 참고'),
        create('strong', 'selected-artwork-title', art.title),
        create('span', 'selected-artwork-style', art.style)
      );
      selectedContainer.replaceChildren(image, content);
    }

    function selectArtwork(id) {
      const art = artworkMap.get(id);
      if (!art) return;
      state.selectedId = id;
      if (form) {
        Array.from(form.querySelectorAll('input[name="style"]')).forEach(function (input) {
          input.checked = text(input.value).replace(/\s/g, '') === text(art.style).replace(/\s/g, '');
        });
      }
      renderSelectedArtwork();
      updateSummary();
      closeDialog(artDialog, false);
      scrollTo($('#consultation') || $('#consult') || form);
      if (selectedContainer) {
        selectedContainer.tabIndex = -1;
        window.requestAnimationFrame(function () { selectedContainer.focus({ preventScroll: true }); });
      }
      announce('선택한 참고 이미지를 상담 내용에 담았어요.');
    }

    function renderUploads() {
      const preview = $('#uploadPreview');
      if (!preview) return;
      const fragment = document.createDocumentFragment();
      state.files.forEach(function (entry) {
        const item = create('div', 'upload-item');
        const image = create('img', 'upload-thumb');
        image.src = entry.url;
        image.alt = entry.file.name;
        image.addEventListener('error', function () { image.hidden = true; }, { once: true });
        const meta = create('div', 'upload-meta');
        meta.append(
          create('span', 'upload-name', entry.file.name),
          create('span', 'upload-size', (entry.file.size / 1024 / 1024).toFixed(1) + ' MB')
        );
        const remove = create('button', 'upload-remove', '×');
        remove.type = 'button';
        remove.dataset.removeFile = entry.id;
        remove.setAttribute('aria-label', entry.file.name + ' 첨부 제거');
        item.append(image, meta, remove);
        fragment.appendChild(item);
      });
      preview.replaceChildren(fragment);
      preview.hidden = state.files.length === 0;
    }

    function addFiles(files) {
      const notices = new Set();
      Array.from(files).forEach(function (file) {
        if (!file.type.startsWith('image/')) {
          notices.add('이미지 파일만 추가할 수 있어요.');
          return;
        }
        if (file.size > 10 * 1024 * 1024) {
          notices.add('사진 한 장의 용량은 10 MB 이하로 선택해 주세요.');
          return;
        }
        if (state.files.some(function (entry) {
          return entry.file.name === file.name && entry.file.size === file.size && entry.file.lastModified === file.lastModified;
        })) return;
        if (state.files.length >= 3) {
          notices.add('참고 사진은 최대 3장까지 추가할 수 있어요.');
          return;
        }
        state.files.push({ id: String(++fileSequence), file: file, url: URL.createObjectURL(file) });
      });
      if (fileInput) fileInput.value = '';
      renderUploads();
      updateSummary();
      if (notices.size) announce(Array.from(notices).join(' '));
    }

    async function copySummary() {
      const summary = makeSummary();
      let copied = false;
      if (navigator.clipboard && window.isSecureContext) {
        try { await navigator.clipboard.writeText(summary); copied = true; } catch (_) { /* Try the selection fallback. */ }
      }
      if (!copied) {
        const previous = document.activeElement;
        const area = create('textarea');
        area.value = summary;
        area.readOnly = true;
        area.style.cssText = 'position:fixed;left:0;top:0;opacity:0;pointer-events:none;';
        const activeDialog = $$('dialog[open]').pop();
        (activeDialog || document.body).appendChild(area);
        area.focus();
        area.select();
        area.setSelectionRange(0, area.value.length);
        try { copied = document.execCommand('copy'); } catch (_) { copied = false; }
        area.remove();
        if (previous && document.contains(previous)) previous.focus({ preventScroll: true });
      }
      announce(copied ? '상담 내용을 복사했어요. 카카오톡에 붙여 넣어 주세요.' : '복사가 되지 않았어요. 텍스트 다운로드로 상담 내용을 저장해 주세요.');
      return copied;
    }

    function downloadSummary() {
      const url = URL.createObjectURL(new Blob(['\ufeff' + makeSummary()], { type: 'text/plain;charset=utf-8' }));
      const link = create('a');
      link.href = url;
      link.download = 'HJ_tattoo_consultation.txt';
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
      announce('상담 내용의 텍스트 다운로드를 시작했어요.');
    }

    function kakaoUrl() {
      const allowedHosts = new Set(['open.kakao.com', 'qr.kakao.com', 'pf.kakao.com', 'talk.kakao.com']);
      const candidates = [config.kakaoUrl, config.kakaoQrUrl];
      for (const candidate of candidates) {
        try {
          const url = new URL(text(candidate));
          if (url.protocol === 'https:' && allowedHosts.has(url.hostname) && !url.username && !url.password && (!url.port || url.port === '443')) return url.href;
        } catch (_) { /* Empty or unsupported URLs leave the preparation dialog available. */ }
      }
      return '';
    }

    function openKakao() {
      const url = kakaoUrl();
      if (url) window.open(url, '_blank', 'noopener,noreferrer');
      else if (contactDialog) openDialog(contactDialog);
      else announce('카카오톡 상담 연결을 준비 중입니다. 상담 내용을 먼저 복사해 둘 수 있어요.');
    }

    function setMobileMenu(open) {
      const toggle = $('#menuToggle');
      const nav = $('#mobileNav');
      if (!toggle || !nav) return;
      toggle.setAttribute('aria-expanded', String(open));
      toggle.setAttribute('aria-label', open ? '메뉴 닫기' : '메뉴 열기');
      toggle.classList.toggle('is-open', open);
      nav.hidden = !open;
      document.documentElement.classList.toggle('menu-open', open);
    }

    document.addEventListener('click', function (event) {
      const target = event.target instanceof Element ? event.target : event.target.parentElement;
      if (!target) return;
      const save = target.closest('[data-save]');
      if (save) { event.preventDefault(); toggleSaved(save.dataset.save); return; }
      const open = target.closest('[data-open]');
      if (open) { event.preventDefault(); showArtwork(open.dataset.open); return; }
      const select = target.closest('[data-select]');
      if (select) { event.preventDefault(); selectArtwork(select.dataset.select); return; }
      const close = target.closest('[data-close-dialog]');
      if (close) { event.preventDefault(); closeDialog(close.closest('dialog')); return; }
      const remove = target.closest('[data-remove-file]');
      if (remove) {
        event.preventDefault();
        const index = state.files.findIndex(function (entry) { return entry.id === remove.dataset.removeFile; });
        if (index !== -1) URL.revokeObjectURL(state.files.splice(index, 1)[0].url);
        renderUploads();
        updateSummary();
        if (fileInput) fileInput.focus({ preventScroll: true });
        announce('참고 사진을 첨부 목록에서 제거했어요.');
        return;
      }
      const browse = target.closest('[data-browse-style]');
      if (browse) {
        event.preventDefault();
        state.filter = browse.dataset.browseStyle;
        state.query = '';
        state.savedOnly = false;
        if ($('#searchInput')) $('#searchInput').value = '';
        renderGallery();
        scrollTo($('#collection') || gallery);
        setMobileMenu(false);
        return;
      }
      if (target.closest('[data-kakao]')) { event.preventDefault(); setMobileMenu(false); openKakao(); return; }
      if (target.closest('#mobileNav a')) setMobileMenu(false);
    });

    $$('.filter-button[data-filter]').forEach(function (button) {
      button.addEventListener('click', function () { state.filter = button.dataset.filter; renderGallery(); });
    });
    if ($('#searchInput')) $('#searchInput').addEventListener('input', function (event) { state.query = event.target.value; renderGallery(); });
    if ($('#savedToggle')) $('#savedToggle').addEventListener('click', function () { state.savedOnly = !state.savedOnly; renderGallery(); });
    if ($('#clearSaved')) $('#clearSaved').addEventListener('click', function () {
      state.saved.clear();
      const persisted = storeSaved();
      renderGallery();
      if (persisted) announce('저장한 참고 이미지 목록을 비웠어요.');
    });
    if (clearArtworkButton) clearArtworkButton.addEventListener('click', function () {
      state.selectedId = null;
      renderSelectedArtwork();
      updateSummary();
      announce('상담에서 참고 이미지 선택을 해제했어요.');
    });
    if (form) {
      form.addEventListener('input', updateSummary);
      form.addEventListener('change', updateSummary);
      form.addEventListener('submit', function (event) { event.preventDefault(); openKakao(); });
    }
    if (fileInput) fileInput.addEventListener('change', function () { addFiles(fileInput.files || []); });
    if ($('#copyConsult')) $('#copyConsult').addEventListener('click', function (event) { event.preventDefault(); copySummary(); });
    if ($('#contactCopy')) $('#contactCopy').addEventListener('click', function (event) { event.preventDefault(); copySummary(); });
    if ($('#downloadConsult')) $('#downloadConsult').addEventListener('click', function (event) { event.preventDefault(); downloadSummary(); });
    if ($('#menuToggle')) $('#menuToggle').addEventListener('click', function () {
      setMobileMenu($('#menuToggle').getAttribute('aria-expanded') !== 'true');
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && $('#menuToggle') && $('#menuToggle').getAttribute('aria-expanded') === 'true') {
        setMobileMenu(false);
        $('#menuToggle').focus();
      }
    });
    if ($('#backToTop')) $('#backToTop').addEventListener('click', function (event) {
      event.preventDefault();
      window.scrollTo({ top: 0, behavior: motionPreference.matches ? 'auto' : 'smooth' });
      const logo = $('header a[href="#top"]') || $('header a');
      if (logo) logo.focus({ preventScroll: true });
    });

    function setupReveals() {
      if (motionPreference.matches || !('IntersectionObserver' in window)) {
        $$('.reveal').forEach(function (element) { element.classList.add('is-visible'); });
        if (revealObserver) revealObserver.disconnect();
        return;
      }
      revealObserver = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) {
            entry.target.classList.add('is-visible');
            revealObserver.unobserve(entry.target);
          }
        });
      }, { threshold: 0.08, rootMargin: '0px 0px -12px 0px' });
      $$('.reveal').forEach(function (element) { revealObserver.observe(element); });
    }

    function setupActiveNavigation() {
      if (!('IntersectionObserver' in window)) return;
      const links = $$('nav a[href^="#"]').filter(function (link) { return link.hash.length > 1; });
      const sections = new Map();
      links.forEach(function (link) {
        let id;
        try { id = decodeURIComponent(link.hash.slice(1)); } catch (_) { return; }
        const section = document.getElementById(id);
        if (section) sections.set(id, section);
      });
      if (!sections.size) return;
      const observer = new IntersectionObserver(function (entries) {
        const active = entries.filter(function (entry) { return entry.isIntersecting; })
          .sort(function (a, b) { return b.intersectionRatio - a.intersectionRatio; })[0];
        if (!active) return;
        links.forEach(function (link) {
          const current = link.hash === '#' + active.target.id;
          link.classList.toggle('is-active', current);
          if (current) link.setAttribute('aria-current', 'location');
          else link.removeAttribute('aria-current');
        });
      }, { rootMargin: '-15% 0px -60% 0px', threshold: 0 });
      sections.forEach(function (section) { observer.observe(section); });
    }

    if (typeof motionPreference.addEventListener === 'function') motionPreference.addEventListener('change', setupReveals);
    window.addEventListener('beforeunload', function () {
      state.files.forEach(function (entry) { URL.revokeObjectURL(entry.url); });
    });
    document.documentElement.classList.add('js-ready');
    setMobileMenu(false);
    renderGallery();
    renderSelectedArtwork();
    renderUploads();
    updateSummary();
    setupReveals();
    setupActiveNavigation();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
}());
