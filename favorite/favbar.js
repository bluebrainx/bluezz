/*!
 * 즐겨찾기 바 (KFav Bar) v2
 * 페이지의 </body> 바로 앞에 한 줄:
 *   <script src="/favorite/favbar.js" defer></script>
 * Shadow DOM 안에 그려지므로 사이트 CSS와 서로 영향을 주지 않습니다.
 */
(function () {
  'use strict';
  if (window.__kfavLoaded) return;
  window.__kfavLoaded = true;

  var me = document.currentScript;
  var BASE = me && me.src ? me.src.replace(/\/favbar\.js(\?.*)?$/, '') : '/favorite';
  var VIEW = (me && me.getAttribute('data-view')) || '';
  var FOLDER_PATH = 'M1.75 3.5c0-.7.56-1.25 1.25-1.25h3.2c.33 0 .65.13.88.37l1.17 1.13h4.75c.69 0 1.25.56 1.25 1.25v7c0 .69-.56 1.25-1.25 1.25H3c-.69 0-1.25-.56-1.25-1.25z';

  function isHttp(u) { return /^https?:\/\//i.test(u || ''); }
  function hostOf(u) { try { return new URL(u).hostname.replace(/^www\./, ''); } catch (e) { return ''; } }
  function hue(s) { var h = 0; for (var i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) % 360; return h; }
  function el(tag, cls) { var e = document.createElement(tag); if (cls) e.className = cls; return e; }

  /* ---------- 스타일 ---------- */
  function buildCss(st) {
    var s = Math.max(16, Math.min(32, parseInt(st.icon_size, 10) || 16));
    var h = s + 12;                                   // 항목 높이 (16px 아이콘 → 28px, 크롬과 같음)
    var fs = s <= 16 ? 12 : s <= 20 ? 13 : 14;
    var align = { left: 'flex-start', center: 'center', right: 'flex-end' }[st.align] || 'flex-start';
    var light = '--bg:#f8f9fa;--fg:#1f1f1f;--line:#e3e3e3;--hover:rgba(31,31,31,.08);--open:rgba(31,31,31,.12);' +
                '--menu:#ffffff;--folder:#5f6368;--ring:#1a73e8;--pv:#e8710a;';
    var dark  = '--bg:#202124;--fg:#e3e3e3;--line:#3c4043;--hover:rgba(255,255,255,.09);--open:rgba(255,255,255,.14);' +
                '--menu:#2d2e31;--folder:#bdc1c6;--ring:#8ab4f8;--pv:#fcad70;';
    var vars = st.theme === 'dark' ? dark : light;
    var css =
      ':host{all:initial;display:block}' +
      '.bar,.menu{' + vars + 'font:' + fs + 'px/1.2 system-ui,-apple-system,"Apple SD Gothic Neo","Malgun Gothic",sans-serif;' +
        'color:var(--fg);box-sizing:border-box}' +
      '.bar{display:flex;flex-wrap:wrap;align-items:center;justify-content:' + align + ';gap:2px;margin:0;' +
        'padding:3px 8px;background:var(--bg);border-bottom:1px solid var(--line)}' +
      '.it{all:unset;box-sizing:border-box;display:inline-flex;align-items:center;gap:6px;height:' + h + 'px;' +
        'max-width:180px;padding:0 8px;border-radius:8px;color:var(--fg);cursor:pointer;white-space:nowrap}' +
      '.it:hover{background:var(--hover)}' +
      '.it.open{background:var(--open)}' +
      '.it:focus-visible,.mi:focus-visible{outline:2px solid var(--ring);outline-offset:-2px}' +
      '.it.io{padding:0 6px}' +
      '.ic{position:relative;flex:none;display:block;width:' + s + 'px;height:' + s + 'px}' +
      '.ic img,.ic svg,.ph{display:block;width:100%;height:100%;object-fit:contain}' +
      '.ic svg{fill:var(--folder)}' +
      '.ph{display:flex;align-items:center;justify-content:center;border-radius:' + Math.max(3, Math.round(s / 5)) + 'px;' +
        'color:#fff;font-weight:700;font-size:' + Math.round(s * 0.62) + 'px;line-height:1}' +
      '.pv .ic::after{content:"";position:absolute;right:-2px;bottom:-2px;width:6px;height:6px;border-radius:50%;' +
        'background:var(--pv);box-shadow:0 0 0 1.5px var(--bg)}' +
      '.t{overflow:hidden;text-overflow:ellipsis}' +
      '.menu{position:fixed;z-index:2147483001;min-width:200px;max-width:320px;overflow-y:auto;padding:4px 0;' +
        'background:var(--menu);border:1px solid var(--line);border-radius:8px;' +
        'box-shadow:0 4px 16px rgba(0,0,0,.18)}' +
      '.mi{all:unset;box-sizing:border-box;display:flex;align-items:center;gap:10px;height:' + (h + 2) + 'px;' +
        'padding:0 14px;color:var(--fg);cursor:pointer;white-space:nowrap;width:100%}' +
      '.mi:hover,.mi:focus{background:var(--hover)}' +
      '.mi .t{flex:1}' +
      '.menu .pv .ic::after{box-shadow:0 0 0 1.5px var(--menu)}';
    if (!st.theme || st.theme === 'auto') {
      css += '@media (prefers-color-scheme:dark){.bar,.menu{' + dark + '}}';
    }
    if (st.compact_mobile) css += '@media (max-width:600px){.bar .t{display:none}.it{padding:0 6px}}';
    return css;
  }

  /* ---------- 아이콘 ---------- */
  function placeholder(label) {
    var p = el('span', 'ph');
    p.textContent = (label || '?').trim().charAt(0).toUpperCase() || '?';
    p.style.background = 'hsl(' + hue(label || '?') + ',50%,46%)';
    return p;
  }
  function iconBox(node, label) {
    var box = el('span', 'ic');
    if (node.icon) {
      var img = el('img');
      img.src = BASE + '/icons/' + encodeURIComponent(node.icon);
      img.alt = '';
      img.onerror = function () {
        img.replaceWith(node.type === 'folder' ? folderSvg() : placeholder(label));
      };
      box.appendChild(img);
    } else {
      box.appendChild(node.type === 'folder' ? folderSvg() : placeholder(label));
    }
    return box;
  }
  function folderSvg() {
    var ns = 'http://www.w3.org/2000/svg';
    var svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 16 16');
    svg.setAttribute('aria-hidden', 'true');
    var p = document.createElementNS(ns, 'path');
    p.setAttribute('d', FOLDER_PATH);
    svg.appendChild(p);
    return svg;
  }

  /* ---------- 그리기 ---------- */
  function mount(data) {
    if (!data || !data.items || !data.items.length) return;
    var st = data.settings || {};
    var host = document.getElementById('kfav-bar');
    if (!host) {
      host = el('div');
      host.id = 'kfav-bar';
      document.body.insertBefore(host, document.body.firstChild);
    }
    if (host.shadowRoot) return;

    if (st.sticky) {
      host.style.position = 'sticky';
      host.style.zIndex = '2147483000';
      var setTop = function () {
        var ab = document.getElementById('wpadminbar');   // 워드프레스 로그인 시 상단 관리 바
        var off = ab && getComputedStyle(ab).position === 'fixed' ? ab.offsetHeight : 0;
        host.style.top = off + 'px';
      };
      setTop();
      window.addEventListener('resize', setTop);
    }

    var root = host.attachShadow({ mode: 'open' });
    var style = el('style');
    style.textContent = buildCss(st);
    root.appendChild(style);

    var bar = el('nav', 'bar');
    bar.setAttribute('aria-label', '즐겨찾기');
    var showTitles = st.show_titles !== false;

    data.items.forEach(function (node) {
      if (node.type === 'folder') {
        if (!node.children || !node.children.length) return;
        var title = (node.title || '').trim() || '폴더';
        var b = el('button', 'it' + (node.private ? ' pv' : ''));
        b.type = 'button';
        b.title = title;
        b.setAttribute('aria-haspopup', 'menu');
        b.setAttribute('aria-expanded', 'false');
        b.appendChild(iconBox(node, title));
        if (showTitles && !node.icon_only) {
          var t = el('span', 't'); t.textContent = title; b.appendChild(t);
        } else {
          b.classList.add('io'); b.setAttribute('aria-label', title);
        }
        b.addEventListener('click', function (e) {
          if (openBtn === b) closeMenu();
          else openMenu(b, node, e.detail === 0);
        });
        b.addEventListener('mouseenter', function () {     // 메뉴가 열린 상태에서 다른 폴더로 옮기면 바로 전환
          if (openBtn && openBtn !== b) openMenu(b, node, false);
        });
        bar.appendChild(b);
      } else {
        var a = linkEl(node, 'it', showTitles && !node.icon_only);
        if (a) bar.appendChild(a);
      }
    });

    if (!bar.children.length) return;
    root.appendChild(bar);

    /* ---------- 폴더 메뉴 ---------- */
    var menu = null, openBtn = null;

    function openMenu(btn, node, byKeyboard) {
      closeMenu();
      menu = el('div', 'menu');
      menu.setAttribute('role', 'menu');
      node.children.forEach(function (c) {
        var a = linkEl(c, 'mi', true);
        if (a) { a.setAttribute('role', 'menuitem'); menu.appendChild(a); }
      });
      root.appendChild(menu);
      var r = btn.getBoundingClientRect();
      var top = r.bottom + 2;
      menu.style.top = top + 'px';
      menu.style.maxHeight = Math.max(120, window.innerHeight - top - 8) + 'px';
      var w = menu.offsetWidth;
      var left = Math.min(r.left, window.innerWidth - w - 8);
      menu.style.left = Math.max(8, left) + 'px';
      openBtn = btn;
      btn.classList.add('open');
      btn.setAttribute('aria-expanded', 'true');
      if (byKeyboard && menu.firstChild) menu.firstChild.focus();
    }

    function closeMenu(returnFocus) {
      if (menu) { menu.remove(); menu = null; }
      if (openBtn) {
        openBtn.classList.remove('open');
        openBtn.setAttribute('aria-expanded', 'false');
        if (returnFocus) openBtn.focus();
        openBtn = null;
      }
    }

    document.addEventListener('pointerdown', function (e) {
      if (!menu) return;
      var path = e.composedPath ? e.composedPath() : [];
      if (path.indexOf(menu) < 0 && path.indexOf(openBtn) < 0) closeMenu();
    });
    document.addEventListener('keydown', function (e) {
      if (!menu) return;
      if (e.key === 'Escape') { closeMenu(true); return; }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        var items = [].slice.call(menu.children);
        var i = items.indexOf(root.activeElement);
        var n = e.key === 'ArrowDown' ? (i + 1) % items.length : (i <= 0 ? items.length - 1 : i - 1);
        items[n].focus();
      }
    });
    window.addEventListener('resize', function () { closeMenu(); });
    window.addEventListener('scroll', function (e) {
      if (!menu) return;
      var path = e.composedPath ? e.composedPath() : [];
      if (path.indexOf(menu) < 0) closeMenu();
    }, true);
    root.addEventListener('click', function (e) {
      if (menu && e.target.closest && e.target.closest('.mi')) setTimeout(closeMenu, 0);
    });
  }

  function linkEl(node, cls, withTitle) {
    if (!isHttp(node.url)) return null;
    var title = (node.title || '').trim();
    var label = title || hostOf(node.url);
    var a = el('a', cls + (node.private ? ' pv' : ''));
    a.href = node.url;
    a.target = '_blank';
    a.rel = 'noopener noreferrer';
    a.title = label;
    a.appendChild(iconBox(node, label));
    var showText = withTitle && (title || cls === 'mi');
    if (showText) {
      var t = el('span', 't');
      t.textContent = cls === 'mi' ? label : title;
      a.appendChild(t);
    } else {
      a.classList.add('io');
      a.setAttribute('aria-label', label);
    }
    return a;
  }

  function start() {
    var url = BASE + '/api.php' + (VIEW === 'public' ? '?view=public' : '');
    fetch(url, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(mount)
      .catch(function () {});
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
