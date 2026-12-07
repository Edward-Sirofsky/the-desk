/* The Desk: adds the mint box next to Fear & Greed and a menu item. The SOL price comes from a never-cached endpoint. */
(() => {
  const C = window.BDD_BOX; if (!C) return;
  const fng = document.getElementById('bd-almanac-fng');
  if (fng && !document.querySelector('.bdd-deskbox')) {
    const a = document.createElement('a');
    a.className = 'bdd-deskbox'; a.href = C.url;
    a.setAttribute('aria-label', 'The Desk: live Solana data');
    a.innerHTML = '<span class="dot" aria-hidden="true"></span><img alt="" width="58" height="72"><span><span class="k">LIVE</span><span class="t">THE DESK</span><span class="l">Solana data →</span></span>';
    a.querySelector('img').src = C.img;
    fng.parentNode.insertBefore(a, fng);
    fetch(C.pulse, { headers: { accept: 'application/json' } }).then(r => r.ok ? r.json() : null).then(j => {
      if (!j || typeof j.price !== 'number') return;
      const l = a.querySelector('.l'), c = j.change_24h, money = j.price >= 1 ? '$' + j.price.toFixed(2) : '$' + j.price.toPrecision(3);
      l.textContent = 'SOL ' + money + ' ';
      if (typeof c === 'number') { const s = document.createElement('span'); s.className = c >= 0 ? 'up' : 'dn'; s.textContent = (c >= 0 ? '+' : '') + c.toFixed(1) + '%'; l.append(s, ' →'); }
      else l.append('→');
      if (j.delayed) a.title = 'Data delayed';
    }).catch(() => {});
  }
  const nav = document.querySelector('.bd-nav-list');
  if (nav && ![...nav.querySelectorAll('a')].some(x => /\/desk\/?/.test(new URL(x.href, location.href).pathname))) {
    const li = document.createElement('li'), a = document.createElement('a');
    li.className = 'bdd-nav-desk' + (C.here ? ' current-menu-item' : ''); a.href = C.url; a.textContent = 'The Desk';
    if (C.here) a.setAttribute('aria-current', 'page');
    li.append(a); nav.append(li);
  }
  /* footer: "About us · The monster", just left of Contact Us */
  const col = [...document.querySelectorAll('.bd-colophon > div')].find(d => /contact us/i.test(d.querySelector('.ttl')?.textContent || ''));
  if (col && C.monster && !document.querySelector('.bdd-about-link')) {
    const d = document.createElement('div');
    d.innerHTML = '<div class="ttl">About us</div><div class="links"><a class="bdd-about-link"></a></div>';
    const a = d.querySelector('a'); a.style.cssText = 'color:var(--bd-red,#a8331d)!important;font-weight:700'; a.href = C.monster; a.textContent = 'The monster';
    col.parentNode.insertBefore(d, col); col.parentNode.classList.add('bdd-has-about');
  }
})();
