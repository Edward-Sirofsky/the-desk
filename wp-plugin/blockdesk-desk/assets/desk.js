/* The Desk: fit the room to the window (no scrolling), the back button, articles in the news screen, the plant monster, the entrance, desk toys, relative times,
   remembered settings and a quiet 60 s number refresh. The page works without this. */
(function () {
  var root = document.querySelector('.bdd');
  if (!root) return;
  var stage = root.querySelector('.bdd-stage');
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ---- the room fills the window and the page stays still (no scrolling) ---- */
  var html = document.documentElement;
  var head = root.querySelector('.bdd-head');
    function fit() {
    var w = html.clientWidth, h = window.innerHeight;
    var on = w >= 900 && w / h >= 1.15;
    root.classList.toggle('is-stage', on);
    html.classList.toggle('bdd-lock', on);
    if (!on) return;
    var bar = document.getElementById('wpadminbar');
    var top = bar && getComputedStyle(bar).position === 'fixed' ? bar.offsetHeight : 0;
    /* a site-wide bar fixed to the bottom of the window (the coin price ticker) keeps its place below the room */
    var bot = 0;
    document.querySelectorAll('.ccpw-footer-ticker-fixedbar').forEach(function (el) {
      var r = el.getBoundingClientRect();
      if (getComputedStyle(el).position === 'fixed' && r.height && r.height < 90 && r.bottom >= h - 2) bot = Math.max(bot, Math.ceil(r.height));
    });
    root.style.setProperty('--bot', bot + 'px');
    window.scrollTo(0, 0);
    /* everything above the room (site masthead, nav, the page title) is what the menu button reveals */
    var below = head ? head.getBoundingClientRect().bottom : 0;
    root.style.setProperty('--top', top + 'px');
    root.style.setProperty('--hh', Math.round(Math.min(Math.max(below - top, 120), h * 0.6)) + 'px');
    root.style.setProperty('--s', Math.min(w / 1600, (h - top - bot) / 860));
  }

  /* ---- back to the site: a short "screen off" exit, then the front page ---- */
  var back = root.querySelector('.bdd-backbtn');
  if (back) back.addEventListener('click', function (e) {
    if (reduce || !root.classList.contains('is-stage') || e.metaKey || e.ctrlKey || e.shiftKey || e.button) return;
    e.preventDefault();
    root.classList.add('is-leaving');
    setTimeout(function () { location.href = back.href; }, 520);
  });
  window.addEventListener('pageshow', function (e) { if (e.persisted) root.classList.remove('is-leaving'); });

  /* ---- articles open inside the news screen; "Full screen" goes to the real page ---- */
  var reader = root.querySelector('.bdd-reader');
  var wire = root.querySelector('.bdd-wire');
  var site = (function () { try { return new URL(root.getAttribute('data-endpoint')).origin; } catch (e) { return location.origin; } })();
  function clean(html) {
    var doc = new DOMParser().parseFromString('<div>' + html + '</div>', 'text/html');
    doc.querySelectorAll('script,style,iframe,object,embed,form,link,meta,noscript').forEach(function (n) { n.remove(); });
    doc.querySelectorAll('*').forEach(function (n) {
      [].slice.call(n.attributes).forEach(function (at) {
        var k = at.name.toLowerCase(), v = at.value.trim().toLowerCase();
        if (k.indexOf('on') === 0 || ((k === 'href' || k === 'src' || k === 'srcset') && v.indexOf('javascript:') === 0)) n.removeAttribute(at.name);
      });
      if (n.tagName === 'A') { n.setAttribute('target', '_top'); }
    });
    return doc.body.firstChild;
  }
  function text(html) { return new DOMParser().parseFromString(html, 'text/html').body.textContent || ''; }
  function closeReader() {
    if (!reader || reader.hidden) return;
    reader.classList.remove('is-open');
    setTimeout(function () { reader.hidden = true; }, reduce ? 0 : 560);
  }
  function openArticle(slug, href, title) {
    var body = reader.querySelector('.bdd-reader-body');
    var full = reader.querySelector('.bdd-reader-full');
    full.href = href;
    body.innerHTML = '';
    var h = document.createElement('h1'); h.textContent = title; body.appendChild(h);
    body.classList.add('is-loading');
    body.scrollTop = 0;
    reader.hidden = false;
    reader.offsetWidth;
    reader.classList.add('is-open');
    fetch(site + '/wp-json/wp/v2/posts?slug=' + encodeURIComponent(slug) + '&_fields=title,content,date,link', { credentials: 'omit' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (list) {
        var p = list && list[0];
        if (!p || !p.content) throw new Error('not found');
        body.classList.remove('is-loading');
        body.innerHTML = '';
        var h1 = document.createElement('h1'); h1.textContent = text(p.title.rendered); body.appendChild(h1);
        var meta = document.createElement('p'); meta.className = 'bdd-reader-meta';
        meta.textContent = new Date(p.date).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) + ' · BlockDesk News';
        body.appendChild(meta);
        var c = clean(p.content.rendered);
        while (c && c.firstChild) body.appendChild(c.firstChild);
        if (p.link) full.href = p.link;
        body.focus({ preventScroll: true });
      })
      .catch(function () { location.href = href; }); // can't load it here: open the real page instead
  }
  if (reader && wire) {
    // Our own article links anywhere on the desk (news screen, notepad, "Our story") open on the left screen.
    var onLink = function (e) {
      var a = e.target.closest('a[href]');
      if (!a || a.closest('.bdd-reader') || !root.classList.contains('is-stage')) return;
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.button) return;
      var u; try { u = new URL(a.href); } catch (err) { return; }
      var slug = u.pathname.replace(/^\/+|\/+$/g, '');
      if (u.origin !== site || !slug || slug.indexOf('/') !== -1) return; // only single articles
      e.preventDefault();
      var off = root.querySelector('#bdd-wire-off');
      if (off && off.checked) off.checked = false; // news hidden? bring the left screen back
      var t = a.cloneNode(true); t.querySelectorAll('time').forEach(function (n) { n.remove(); });
      openArticle(slug, a.href, t.textContent.replace(/^Our story:\s*/, '').trim());
    };
    [wire, root.querySelector('.bdd-pad'), root.querySelector('.bdd-term')].forEach(function (el) {
      if (el) el.addEventListener('click', onLink);
    });
    reader.querySelector('.bdd-reader-back').addEventListener('click', closeReader);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeReader(); });
  }

  /* ---- the plant: leaves part and the BlockDesk monster says hi ---- */
  var plant = root.querySelector('.bdd-plant');
  if (plant) {
    var peekT = 0;
    plant.addEventListener('click', function () {
      clearTimeout(peekT);
      plant.classList.remove('is-peek'); plant.offsetWidth; plant.classList.add('is-peek');
      peekT = setTimeout(function () { plant.classList.remove('is-peek'); }, 3600);
    });
  }

  var raf = 0;
  window.addEventListener('resize', function () { cancelAnimationFrame(raf); raf = requestAnimationFrame(fit); });
  fit();
  window.addEventListener('load', fit);
  setTimeout(fit, 2500); // the ticker bar can arrive late

  /* ---- the entrance: once per visit the room opens out like cinema masking ---- */
  if (root.classList.contains('is-intro')) {
    try { sessionStorage.setItem('bdd-intro', '1'); } catch (e) {}
    setTimeout(function () { root.classList.remove('is-intro'); }, 250);
  }

  /* ---- relative times and an honest "delayed" flag ---- */
  function ago(iso) {
    var t = Date.parse(iso);
    if (!t) return null;
    var s = Math.max(0, (Date.now() - t) / 1000);
    if (s < 90) return 'just now';
    if (s < 3600) return Math.round(s / 60) + ' min ago';
    if (s < 86400) return Math.round(s / 3600) + ' h ago';
    var d = Math.round(s / 86400);
    return d === 1 ? 'yesterday' : d + ' days ago';
  }
  function statuses() { return root.querySelectorAll('.bdd-status'); }
  function paintTimes() {
    root.querySelectorAll('time[data-ago]').forEach(function (el) {
      var a = ago(el.getAttribute('datetime'));
      if (a) { if (!el.title) el.title = el.textContent; el.textContent = a; }
    });
    statuses().forEach(function (st) {
      var t = st.querySelector('time'), asof = t && Date.parse(t.getAttribute('datetime'));
      if (asof && Date.now() - asof > 45 * 60 * 1000) {
        st.classList.add('is-stale');
        st.querySelector('.bdd-status-word').textContent = 'Data delayed';
      }
    });
  }

  /* ---- hide/show news, remembered ---- */
  var box = document.getElementById('bdd-wire-off');
  try {
    if (box && localStorage.getItem('bdd-wire-off') === '1') box.checked = true;
    if (box) box.addEventListener('change', function () { if (box.checked && typeof closeReader === 'function') closeReader(); localStorage.setItem('bdd-wire-off', box.checked ? '1' : '0'); });
  } catch (e) {}

  /* ---- desk finish: glass or walnut, remembered ---- */
  var finish = root.querySelector('.bdd-finish');
  if (finish) {
    var setFinish = function (f) {
      if (f !== 'glass' && f !== 'walnut') return;
      root.setAttribute('data-desk', f);
      finish.querySelectorAll('button').forEach(function (b) {
        b.setAttribute('aria-checked', b.getAttribute('data-finish') === f ? 'true' : 'false');
      });
    };
    try { setFinish(localStorage.getItem('bdd-desk') || root.getAttribute('data-desk')); } catch (e) {}
    finish.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-finish]');
      if (!b) return;
      setFinish(b.getAttribute('data-finish'));
      try { localStorage.setItem('bdd-desk', b.getAttribute('data-finish')); } catch (err) {}
    });
    finish.hidden = false;
  }

  /* ---- bobblehead: wobble and say a real number ---- */
  var bob = root.querySelector('.bdd-bob');
  if (bob) {
    var lines = [].map.call(bob.querySelectorAll('.bdd-bob-lines span'), function (s) { return s.textContent; });
    var say = bob.querySelector('.bdd-bob-say'), li = 0, hide = 0;
    bob.addEventListener('click', function () {
      bob.classList.remove('is-bob'); bob.offsetWidth; bob.classList.add('is-bob');
      if (!lines.length) return;
      say.textContent = lines[li++ % lines.length];
      say.classList.add('is-on');
      clearTimeout(hide);
      hide = setTimeout(function () { say.classList.remove('is-on'); }, 4500);
    });
  }

  /* ---- coffee: five sips, then a refill ---- */
  var mug = root.querySelector('.bdd-mug');
  if (mug) {
    var lvl = 5, busy = false;
    var paint = function () {
      mug.style.setProperty('--lvl', lvl / 5);
      mug.setAttribute('data-level', lvl);
      mug.setAttribute('aria-label', lvl ? 'Coffee mug, ' + lvl * 20 + '% left: take a sip' : 'Coffee mug, empty: refill it');
      mug.title = lvl ? 'Take a sip' : 'Refill';
    };
    mug.addEventListener('click', function () {
      if (busy) return;
      busy = true;
      if (lvl > 0) {
        mug.classList.add('is-sip');
        setTimeout(function () { lvl--; paint(); }, reduce ? 0 : 420);
        setTimeout(function () { mug.classList.remove('is-sip'); busy = false; }, reduce ? 0 : 900);
      } else {
        mug.classList.add('is-pour'); lvl = 5; paint();
        setTimeout(function () { mug.classList.remove('is-pour'); busy = false; }, 1100);
      }
    });
    paint();
  }

  /* ---- quiet refresh of the numbers ---- */
  var MINUS = '−';
  function usd(v, compact) {
    if (typeof v !== 'number' || !isFinite(v)) return '—';
    var a = Math.abs(v), s;
    if (compact && a >= 1e12) s = (a / 1e12).toFixed(2) + 'T';
    else if (compact && a >= 1e9) s = (a / 1e9).toFixed(2) + 'B';
    else if (compact && a >= 1e6) s = (a / 1e6).toFixed(2) + 'M';
    else if (compact && a >= 1e4) s = (a / 1e3).toFixed(1) + 'K';
    else if (a >= 1) s = a.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    else s = String(Number(a.toPrecision(4)));
    return (v < 0 ? MINUS : '') + '$' + s;
  }
  function pct(p) {
    if (typeof p !== 'number' || !isFinite(p)) return '—';
    var s = Math.abs(p).toFixed(2);
    if (Number(s) === 0) return '0.00%';
    return (p > 0 ? '+' : MINUS) + s + '%';
  }
  function setChg(key, p) {
    root.querySelectorAll('[data-k="' + key + '"]').forEach(function (el) {
      el.textContent = pct(p);
      el.classList.remove('up', 'dn', 'flat');
      el.classList.add(Math.round(p * 100) === 0 ? 'flat' : (p > 0 ? 'up' : 'dn'));
    });
  }
  function setVal(key, text) {
    root.querySelectorAll('[data-k="' + key + '"]').forEach(function (el) { el.textContent = text; });
  }
  var endpoint = root.getAttribute('data-endpoint');
  var firstTime = root.querySelector('.bdd-status time');
  var lastAsOf = firstTime ? firstTime.getAttribute('datetime') : '';
  function refresh() {
    if (!endpoint || document.hidden) return;
    fetch(endpoint, { credentials: 'omit', cache: 'no-store' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (s) {
      if (!s || !s.stats || s.data_as_of === lastAsOf) return;
      lastAsOf = s.data_as_of;
      var st = s.stats;
      if (st.price) { setVal('price', usd(st.price.value_usd, false)); setChg('price_chg', st.price.change_24h_pct); }
      if (st.market_cap) { setVal('market_cap', usd(st.market_cap.value_usd, true)); if (typeof st.market_cap.change_24h_pct === 'number') setChg('market_cap_chg', st.market_cap.change_24h_pct); }
      if (st.volume_24h) setVal('volume_24h', usd(st.volume_24h.value_usd, true));
      if (st.tps && typeof st.tps.value === 'number') setVal('tps', Math.round(st.tps.value).toLocaleString('en-US'));
      statuses().forEach(function (status) {
        var t = status.querySelector('time');
        if (t) t.setAttribute('datetime', s.data_as_of);
        status.classList.toggle('is-stale', !!s.delayed);
        status.querySelector('.bdd-status-word').textContent = s.delayed ? 'Data delayed' : 'Live';
      });
      paintTimes();
    }).catch(function () {});
  }

  paintTimes();
  setInterval(paintTimes, 30000);
  setInterval(refresh, 60000);
})();
