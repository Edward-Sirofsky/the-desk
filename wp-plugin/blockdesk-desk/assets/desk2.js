/* The Desk v2: tabs, explain popover, watchlist, token checker, articles in the news screen, the monster. */
(() => {
  const $ = s => document.querySelector(s), scene = $('#scene'), stage = $('.bdd2.stage');
  if (!scene) return;
  const API = stage.dataset.api;
  $('#solo') && $('#solo').addEventListener('click', e => {
    const on = scene.classList.toggle('is-solo'); e.currentTarget.setAttribute('aria-pressed', on);
    e.currentTarget.textContent = on ? 'Show news' : 'Big screen';
  });
  const facts = JSON.parse($('#bubble').dataset.facts || '[]'); let fi = 0, bt;
  $('#mascot').addEventListener('click', e => {
    const b = e.currentTarget, bub = $('#bubble');
    b.classList.remove('wob'); void b.offsetWidth; b.classList.add('wob');
    bub.querySelector('.bt').textContent = facts[fi++ % facts.length];
    bub.classList.add('is-on'); clearTimeout(bt); bt = setTimeout(() => bub.classList.remove('is-on'), 4200);
  });
  const reader = $('#reader');
  const clean = html => {
    const d = new DOMParser().parseFromString(html, 'text/html');
    d.querySelectorAll('script,style,iframe,object,embed,form,link,meta').forEach(n => n.remove());
    d.querySelectorAll('*').forEach(n => [...n.attributes].forEach(a => {
      if (/^on/i.test(a.name) || (/^(href|src)$/i.test(a.name) && !/^https:\/\//i.test(a.value))) n.removeAttribute(a.name);
    }));
    return d.body.innerHTML;
  };
  const open = async url => {
    if (scene.classList.contains('is-solo')) $('#solo').click();
    const slug = new URL(url).pathname.split('/').filter(Boolean).pop();
    reader.innerHTML = '<p>Loading…</p>'; reader.classList.add('is-open');
    try {
      const r = await fetch(API + '?_fields=title,content,link&slug=' + encodeURIComponent(slug));
      const [p] = await r.json(); if (!p) throw 0;
      const t = document.createElement('h2'); t.innerHTML = clean(p.title.rendered);
      reader.innerHTML = '<button class="btn back">← Back</button>';
      reader.append(t); reader.insertAdjacentHTML('beforeend', clean(p.content.rendered));
      reader.querySelector('.back').onclick = () => reader.classList.remove('is-open');
      reader.scrollTop = 0;
    } catch { location.href = url; }
  };
  document.querySelectorAll('a[data-read]').forEach(a => a.addEventListener('click', e => { e.preventDefault(); open(a.href); }));
})();
(() => {
  if (!document.querySelector('.bdd2 #scene')) return;
  const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const money = v => { if (v == null || isNaN(v)) return '–'; const a = Math.abs(v);
    return a >= 1e9 ? '$' + (v / 1e9).toFixed(1) + 'B' : a >= 1e6 ? '$' + (v / 1e6).toFixed(1) + 'M' : a >= 1e3 ? '$' + (v / 1e3).toFixed(0) + 'k'
      : a >= 1 ? '$' + v.toFixed(2) : '$' + Number(v.toPrecision(3)); };
  const pct = v => v == null || isNaN(v) ? '–' : (v >= 0 ? '+' : '') + v.toFixed(1) + '%';
  const cls = v => (v || 0) >= 0 ? 'up' : 'dn';
  const ago = h => h < 48 ? Math.round(h) + ' hours' : h < 24 * 60 ? Math.round(h / 24) + ' days' : h < 24 * 730 ? Math.round(h / 720) + ' months' : (h / 8766).toFixed(1) + ' years';

  /* ---------- tabs */
  const tabs = $$('.tabs [role=tab]');
  const show = name => {
    tabs.forEach(t => t.setAttribute('aria-selected', t.dataset.tab === name));
    $$('.pane').forEach(p => { const on = p.dataset.pane === name; p.hidden = !on; p.classList.toggle('is-on', on); if (on) p.scrollTop = 0; });
    if (name === 'watch') renderWatch();
  };
  tabs.forEach(t => t.addEventListener('click', () => show(t.dataset.tab)));
  $$('.three .go').forEach(b => b.addEventListener('click', () => show(b.dataset.go)));

  /* ---------- tap to explain */
  const EX = {
    mcap: ['Market cap', 'The price times all the coins that exist. It tells you how big a coin is.'],
    vol: ['Traded in 24h', 'How much money changed hands in the last 24 hours. More trading means more interest.'],
    tps: ['Network speed', 'Transactions per second: how many actions Solana handles each second. Higher means busier.'],
    movers: ['Biggest movers', 'The Solana coins worth over $10M whose price changed most in the last 24 hours.'],
    pool: ['Pools', 'A pool is a pot of two coins that people trade against each other on a decentralised exchange. Trending pools are the ones getting the most attention right now.'],
    risk: ['Risk label', 'We count warning signs in the numbers: a small pool, a brand-new pool, a value far bigger than the cash in its pool, or heavy selling. High means 2 or more, Caution means 1, Lower means none.'],
    vsmkt: ['Solana vs the market', "SOL's 24-hour change next to the change in the value of all crypto together (CoinGecko's global market cap)."],
    breadth: ['Coins up vs down', 'How many coins are rising compared with falling. It shows if a move is broad or carried by just a few coins.'],
    fg: ['Fear & Greed', "CoinGecko's 0 to 100 score of the crypto mood. Low means fear, high means greed."],
    funding: ['Funding rate', 'A small fee futures traders pay each other every 8 hours. Positive means more traders are betting on a rise, negative means more are betting on a fall.'],
    oi: ['Open bets (open interest)', 'The total value of futures bets on SOL that are still open.'],
    sectors: ['Sectors', "CoinGecko's groups of similar coins, like AI coins or meme coins. This shows which groups gained or lost the most value today."],
    searched: ['Most searched', 'The coins people looked up most on CoinGecko in the last 24 hours.'],
    turnover: ['Unusual trading', "How much of a coin's total value was traded today, compared with a typical Solana coin."],
    score: ['Track record', 'Every trending pool we list is saved with its price and risk label, then checked again about a day later.'],
    liq: ['Money in the pool', 'The cash sitting in the pool for trading. In a small pool, one big sale can crash the price.'],
    age: ['Age', "How long ago the token's first trading pool opened. Brand-new tokens have no track record."],
    htest: ['Real rally or not?', 'We compare the price move with the number of wallets holding the coin over the same 24 hours. Price up with more holders means new buyers are coming in. Price up with flat or falling holders means the move comes from wallets that already held it. Wallet counts come from GeckoTerminal and can include bots, so use this as a clue, not proof.'],
    holders: ['Big holders', 'The share of all coins held by the 10 biggest wallets. These can include exchanges and the team.'],
    mint: ['Can more be made?', 'Mint authority: someone can still create new coins. That can water down what holders own.'],
    freeze: ['Can wallets be frozen?', 'Freeze authority: someone can freeze wallets so the coin cannot be moved or sold.'],
    honeypot: ['Honeypot', "A scam coin you can buy but can't sell."],
    dev: ['Creator holds', "How much of the supply the token creator's wallet holds."],
    sells: ['Selling right now', "Buys and sells in the last hour in the token's biggest pool."],
    fdv: ['Value vs cash', "The token's full value (price times every coin that can exist) compared with the cash in its pool. A huge gap means the price rests on very little money."],
    gt: ['Trust score', "GeckoTerminal's own 0 to 100 score, based on the pool, trading, holders and token info."],
  };
  const pop = $('#explain');
  const openEx = el => {
    const [t, d] = EX[el.dataset.ex] || []; if (!t) return;
    pop.innerHTML = `<b>${esc(t)}</b>${esc(d)}`; pop.hidden = false;
    const r = el.getBoundingClientRect(), w = pop.offsetWidth, h = pop.offsetHeight;
    pop.style.left = Math.max(8, Math.min(innerWidth - w - 8, r.left)) + 'px';
    pop.style.top = (r.bottom + h + 10 > innerHeight ? r.top - h - 8 : r.bottom + 8) + 'px';
  };
  document.addEventListener('click', e => {
    const el = e.target.closest('.bdd2 .ex'); if (el) { e.preventDefault(); e.stopPropagation(); openEx(el); return; }
    if (!e.target.closest('#explain')) pop.hidden = true;
  }, true);
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') pop.hidden = true;
    if (e.key === 'Enter' && e.target.classList?.contains('ex')) openEx(e.target);
  });

  /* ---------- watchlist (this browser only) */
  const W = {
    get() { try { return JSON.parse(localStorage.getItem('bdd_watch') || '[]'); } catch { return []; } },
    set(l) { localStorage.setItem('bdd_watch', JSON.stringify(l)); paintStars(); },
    has(k, id) { return W.get().some(x => x.kind === k && x.id === id); },
    toggle(item) {
      const l = W.get(), i = l.findIndex(x => x.kind === item.kind && x.id === item.id);
      if (i >= 0) l.splice(i, 1); else l.push({ ...item, added: Date.now() });
      W.set(l); badge(l.length ? null : 0);
    },
  };
  const paintStars = () => $$('.star[data-w]').forEach(b => {
    const d = JSON.parse(b.dataset.w), on = W.has(d.kind, d.id);
    b.classList.toggle('on', on); b.textContent = b.dataset.long ? (on ? '★ On your watchlist' : '☆ Add to watchlist') : (on ? '★' : '☆');
    b.setAttribute('aria-pressed', on);
  });
  document.addEventListener('click', e => {
    const b = e.target.closest('.star[data-w]'); if (!b) return;
    e.preventDefault(); const d = JSON.parse(b.dataset.w), adding = !W.has(d.kind, d.id); W.toggle(d);
    b.animate([{ transform: 'scale(1.5)' }, { transform: 'scale(1)' }], { duration: 300 });
    toast(adding ? `★ ${d.label} added to your watchlist.` : `${d.label} removed from your watchlist.`, adding);
  });
  /* small note after a star tap, with a shortcut to the Watchlist tab */
  let tt;
  const toast = (text, link) => {
    let t = $('#wtoast');
    if (!t) { t = document.createElement('div'); t.id = 'wtoast'; t.className = 'wtoast'; t.setAttribute('role', 'status'); $('#desk').appendChild(t); }
    t.innerHTML = esc(text) + (link ? ' <button type="button">Open watchlist</button>' : '');
    t.querySelector('button')?.addEventListener('click', () => { show('watch'); t.classList.remove('on'); });
    t.classList.add('on'); clearTimeout(tt); tt = setTimeout(() => t.classList.remove('on'), 3500);
    $('[data-tab="watch"]')?.animate([{ color: 'var(--t-amb)', transform: 'scale(1.12)' }, { transform: 'scale(1)' }], { duration: 600 });
  };
  const GT = 'https://api.geckoterminal.com/api/v2', CG = 'https://api.coingecko.com/api/v3';
  // Free public APIs allow ~30 calls a minute per visitor. Cache answers for a minute and retry once when busy.
  const cache = new Map();
  const get = async (url, retry = true) => {
    const hit = cache.get(url); if (hit && Date.now() - hit.t < 60000) return hit.j;
    let r;
    try { r = await fetch(url, { headers: { accept: 'application/json' } }); }
    catch { r = { status: 429 }; }  // a busy reply comes without CORS headers, so the browser reports a network error
    if (r.status === 429) { if (retry) { await new Promise(ok => setTimeout(ok, 2500)); return get(url, false); } throw new Error('busy'); }
    if (!r.ok) throw new Error('http ' + r.status);
    const j = await r.json(); cache.set(url, { t: Date.now(), j }); return j; };
  const live = async l => {
    const out = {}, by = k => l.filter(x => x.kind === k).map(x => x.id);
    const coins = by('coin'), pools = by('pool'), toks = by('token');
    const jobs = [];
    if (coins.length) jobs.push(get(`${CG}/simple/price?vs_currencies=usd&include_24hr_change=true&ids=${coins.map(encodeURIComponent).join(',')}`)
      .then(j => coins.forEach(id => j[id] && (out['coin:' + id] = { p: j[id].usd, c: j[id].usd_24h_change }))));
    if (pools.length) jobs.push(get(`${GT}/networks/solana/pools/multi/${pools.slice(0, 30).join(',')}`)
      .then(j => (j.data || []).forEach(d => { const a = d.attributes; out['pool:' + a.address] = { p: +a.base_token_price_usd, c: +a.price_change_percentage?.h24 }; })));
    if (toks.length) jobs.push(get(`${GT}/networks/solana/tokens/multi/${toks.slice(0, 30).join(',')}`)
      .then(j => (j.data || []).forEach(d => { const a = d.attributes; out['token:' + a.address] = { p: +a.price_usd, c: null }; })));
    const res = await Promise.allSettled(jobs);
    return { out, failed: res.some(r => r.status === 'rejected') };
  };
  const badge = n => { const b = $('#wbadge'), l = W.get().length;
    if (n) { b.hidden = false; b.className = 'badge'; b.textContent = n; b.title = n + ' alert' + (n > 1 ? 's' : ''); }
    else if (l) { b.hidden = false; b.className = 'badge n'; b.textContent = l; b.title = l + ' on your watchlist'; }
    else b.hidden = true; };
  let lastAt = null;
  const renderWatch = async () => {
    const box = $('#wlout'), l = W.get();
    if (!l.length) { box.innerHTML = '<p class="wl-empty">Your watchlist is empty.<br>Tap ☆ next to any coin or pool, or after you check a token, to follow it here.</p>'; badge(0); return; }
    box.innerHTML = '<p class="msg">Getting live prices…</p>';
    let r; try { r = await live(l); } catch { r = { out: {}, failed: true }; }
    lastAt = new Date(); let alerts = 0;
    const rows = l.map(x => {
      const d = r.out[x.kind + ':' + x.id], since = d && x.price ? (d.p / x.price - 1) * 100 : null;
      const al = since != null && Math.abs(since) >= 10; if (al) alerts++;
      return `<tr><td><b>${esc(x.label)}</b><span class="kind">${x.kind}</span>${al ? `<span class="alert ${cls(since)}">${since > 0 ? 'Up' : 'Down'} ${Math.abs(since).toFixed(0)}%</span>` : ''}</td>
        <td>${d ? money(d.p) : '–'}</td><td class="${cls(since)}">${pct(since)}</td><td class="${cls(d?.c)}">${d ? pct(d.c) : '–'}</td>
        <td>${new Date(x.added).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })}</td>
        <td><button class="rm" data-k="${esc(x.kind)}" data-id="${esc(x.id)}" aria-label="Remove ${esc(x.label)}">✕</button></td></tr>`;
    }).join('');
    box.innerHTML = `<table class="wl-t"><thead><tr><th>Name</th><th>Price now</th><th>Since you added it</th><th>24h</th><th>Added</th><th></th></tr></thead><tbody>${rows}</tbody></table>
      <p class="wl-note">Live from CoinGecko and GeckoTerminal, ${lastAt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}.${r.failed ? ' Some prices could not load just now; try Refresh.' : ''} Alerts show when something moved 10% or more since you added it. Not advice.</p>`;
    $$('.rm', box).forEach(b => b.addEventListener('click', () => { W.set(W.get().filter(x => !(x.kind === b.dataset.k && x.id === b.dataset.id))); renderWatch(); }));
    badge(alerts);
  };
  $('#wref').addEventListener('click', renderWatch);
  paintStars();
  if (W.get().length) live(W.get()).then(r => badge(W.get().filter(x => { const d = r.out[x.kind + ':' + x.id]; return d && x.price && Math.abs(d.p / x.price - 1) >= .1; }).length)).catch(() => badge(0));

  /* ---------- token checker (live, GeckoTerminal public API, no key) */
  const RF = { liq: 50000, newH: 24, fdvX: 100, sellX: 2, top10: 50, dev: 10 };
  const out = $('#chkout'), isAddr = q => /^[1-9A-HJ-NP-Za-km-z]{32,44}$/.test(q);
  const msg = t => { out.innerHTML = `<p class="msg">${t}</p>`; };
  const fail = e => msg(e.message === 'busy' ? 'Too many checks in a short time. Please wait a minute and try again.' : "Couldn't reach GeckoTerminal just now. Please try again.");
  const check = async q => {
    q = q.trim(); if (!q) return;
    if (isAddr(q)) return report(q);
    msg('Searching Solana…');
    try {
      const j = await get(`${GT}/search/pools?network=solana&query=${encodeURIComponent(q)}`);
      const m = new Map();
      for (const p of j.data || []) {
        const id = (p.relationships?.base_token?.data?.id || '').replace(/^solana_/, ''), liq = +p.attributes.reserve_in_usd || 0;
        if (id && (!m.has(id) || m.get(id).liq < liq)) m.set(id, { id, name: p.attributes.name.split(' / ')[0], liq, dex: p.relationships?.dex?.data?.id || '' });
      }
      const Q = q.toLowerCase(), rank = x => { const n = x.name.toLowerCase(); return n === Q ? 0 : n.startsWith(Q) ? 1 : n.includes(Q) ? 2 : 3; };
      const list = [...m.values()].filter(x => rank(x) < 3).sort((a, b) => rank(a) - rank(b) || b.liq - a.liq).slice(0, 5);
      if (!list.length) return msg(`No Solana token found for “${esc(q)}”. Try pasting its address.`);
      if (list.length === 1 || (rank(list[0]) === 0 && (list.length < 2 || rank(list[1]) > 0 || list[0].liq > 10 * list[1].liq))) return report(list[0].id);
      out.innerHTML = `<p class="msg">Several tokens match “${esc(q)}”. Which one? (biggest pool first)</p><div class="picks">` +
        list.map(x => `<button class="pick" data-a="${esc(x.id)}"><b>${esc(x.name)}</b> · ${money(x.liq)} in its biggest pool · ${esc(x.dex)} · ${esc(x.id.slice(0, 4))}…${esc(x.id.slice(-4))}</button>`).join('') + '</div>';
      $$('.pick', out).forEach(b => b.addEventListener('click', () => report(b.dataset.a)));
    } catch (e) { fail(e); }
  };
  const report = async addr => {
    msg('Reading the live numbers…');
    let info, pools;
    try { [info, pools] = await Promise.all([get(`${GT}/networks/solana/tokens/${addr}/info`), get(`${GT}/networks/solana/tokens/${addr}/pools?page=1`)]); }
    catch (e) { return e.message === 'http 404' ? msg('That address is not a Solana token GeckoTerminal knows.') : fail(e); }
    const a = info.data.attributes, ps = pools.data || [];
    const big = ps.reduce((m, p) => (!m || +p.attributes.reserve_in_usd > +m.attributes.reserve_in_usd ? p : m), null);
    const ba = big?.attributes || {}, isBase = big?.relationships?.base_token?.data?.id === 'solana_' + addr;
    const price = +ba.token_price_usd || null, chg = isBase ? +ba.price_change_percentage?.h24 : null;
    const liq = big ? +ba.reserve_in_usd : null;
    const first = ps.map(p => Date.parse(p.attributes.pool_created_at)).filter(Boolean).sort((x, y) => x - y)[0];
    const ageH = first ? (Date.now() - first) / 36e5 : null;
    const h1 = ba.transactions?.h1 || {}, buys = +h1.buys || 0, sells = +h1.sells || 0;
    const fdv = +ba.fdv_usd || null, top10 = +a.holders?.distribution_percentage?.top_10, dev = +a.developer_holding_percentage;
    const S = [];
    const add = (st, key, title, val) => S.push({ st, key, title, val });
    if (liq == null) add('na', 'liq', 'Money in the pool', 'No trading pool found.');
    else add(liq < RF.liq ? 'bad' : 'ok', 'liq', 'Money in the pool', `${money(liq)} in its biggest pool.${liq < RF.liq ? ' Small: one big sale can crash the price.' : ''}`);
    if (ageH == null) add('na', 'age', 'Age', 'Unknown.');
    else add(ageH < RF.newH ? 'bad' : 'ok', 'age', 'Age', `First pool opened ${ago(ageH)} ago.${ageH < RF.newH ? ' Brand new: no track record.' : ''}`);
    if (isNaN(top10)) add('na', 'holders', 'Big holders', 'Not reported for this token.');
    else add(top10 > RF.top10 ? 'bad' : 'ok', 'holders', 'Big holders', `Top 10 wallets hold ${top10.toFixed(0)}%${a.holders?.count ? ` of ${a.holders.count.toLocaleString()} holders` : ''}.${top10 > RF.top10 ? ' A few wallets can move the price.' : ''}`);
    if (a.mint_authority === 'yes') add('bad', 'mint', 'Can more be made?', 'Yes. Someone can still create new coins.');
    else if (a.mint_authority === 'no') add('ok', 'mint', 'Can more be made?', 'No. The supply is fixed.');
    else add('na', 'mint', 'Can more be made?', 'Not reported.');
    if (a.freeze_authority === 'yes') add('bad', 'freeze', 'Can wallets be frozen?', 'Yes. Someone can freeze holders’ coins.');
    else if (a.freeze_authority === 'no') add('ok', 'freeze', 'Can wallets be frozen?', 'No.');
    else add('na', 'freeze', 'Can wallets be frozen?', 'Not reported.');
    if (a.is_honeypot === 'yes') add('bad', 'honeypot', 'Can you sell it?', 'Flagged as a honeypot: you may not be able to sell.');
    else if (a.is_honeypot === 'no') add('ok', 'honeypot', 'Can you sell it?', 'Not flagged as a honeypot.');
    else add('na', 'honeypot', 'Can you sell it?', 'Not checked by GeckoTerminal for this token.');
    if (isNaN(dev)) add('na', 'dev', 'Creator holds', 'Not reported.');
    else add(dev > RF.dev ? 'bad' : 'ok', 'dev', 'Creator holds', `${dev.toFixed(1)}% of the supply.`);
    if (!isBase || !(buys + sells)) add('na', 'sells', 'Selling right now', 'Not enough trades in the last hour to judge.');
    else add(sells / Math.max(buys, 1) > RF.sellX ? 'bad' : 'ok', 'sells', 'Selling right now', `${buys} buys and ${sells} sells in the last hour.${sells / Math.max(buys, 1) > RF.sellX ? ' Sellers far outnumber buyers.' : ''}`);
    if (fdv && liq) add(fdv / liq > RF.fdvX ? 'bad' : 'ok', 'fdv', 'Value vs cash', `Valued at ${(fdv / liq).toFixed(0)}× the cash in its pool.`);
    else add('na', 'fdv', 'Value vs cash', 'Not enough data.');
    const n = S.filter(x => x.st === 'bad').length, na = S.filter(x => x.st === 'na').length;
    const risk = n >= 3 ? 'high' : n >= 1 ? 'caution' : 'lower', RL = { high: 'High risk', caution: 'Caution', lower: 'Lower risk' };
    let HM = {}; try { HM = JSON.parse(out.dataset.holders || '{}'); } catch (e) { /* none */ }
    const hm = HM[addr], HL = { real: 'New buyers', dip: 'Buying the dip', thin: 'Few new buyers', steady: 'Holding steady', exit: 'Wallets leaving', leaving: 'Wallets leaving' };
    const ht = hm && HL[hm.verdict] ? `<li class="info"><span class="ic">i</span><div><p class="t"><span class="ex" data-ex="htest" tabindex="0" role="button">Real rally or not?</span> · ${esc(HL[hm.verdict])}</p><p class="v">${esc(hm.note)}</p></div></li>` : '';
    const gt = a.gt_score != null ? `<li class="info"><span class="ic">i</span><div><p class="t"><span class="ex" data-ex="gt" tabindex="0" role="button">Trust score</span></p><p class="v">${Math.round(a.gt_score)} out of 100 on GeckoTerminal.</p></div></li>` : '';
    const ic = { ok: '✓', bad: '!', na: '–' };
    const w = JSON.stringify({ kind: 'token', id: addr, label: a.symbol || a.name, price });
    out.innerHTML = `<div class="rep">
      <div class="rep-h">${a.image_url && /^https:\/\//.test(a.image_url) ? `<img src="${esc(a.image_url)}" alt="">` : ''}
        <div class="t"><b>${esc(a.name)} (${esc(a.symbol)})</b><span>${esc(addr)}</span></div>
        <span class="px">${money(price)}</span><span class="${cls(chg)}">${chg == null || isNaN(chg) ? '' : pct(chg) + ' 24h'}</span></div>
      <div class="verd"><span class="risk risk--${risk}">${RL[risk]}</span>
        <p><b>${n} of ${S.length} warning signs found.</b> High risk means 3 or more, Caution 1 or 2.${na ? ` ${na} could not be checked.` : ''}</p></div>
      <ul class="signs">${S.map(x => `<li class="${x.st}"><span class="ic">${ic[x.st]}</span><div><p class="t"><span class="ex" data-ex="${x.key}" tabindex="0" role="button">${esc(x.title)}</span></p><p class="v">${esc(x.val)}</p></div></li>`).join('')}${ht}${gt}</ul>
      <div class="rep-f"><button class="star" data-long="1" data-w="${esc(w)}"></button>
        <a href="https://www.geckoterminal.com/solana/tokens/${esc(addr)}" target="_blank" rel="noopener">See it on GeckoTerminal</a>
        <span>Live from GeckoTerminal (CoinGecko). Read from the numbers only. Not advice.</span></div></div>`;
    paintStars();
  };
  $('#chkf').addEventListener('submit', e => { e.preventDefault(); check($('#chkq').value); });
  $$('.try button').forEach(b => b.addEventListener('click', () => { $('#chkq').value = b.dataset.q; check(b.dataset.q); }));
})();

/* fit the room into the window below the site header, above the fixed price ticker */
(() => {
  const st = document.querySelector('.bdd2.stage'); if (!st) return;
  const f = () => {
    let bot = 0;
    document.querySelectorAll('.ccpw-footer-ticker-fixedbar').forEach(el => {
      const r = el.getBoundingClientRect();
      if (getComputedStyle(el).position === 'fixed' && r.height && r.height < 90 && r.bottom >= innerHeight - 2) bot = Math.max(bot, Math.ceil(r.height));
    });
    /* break out of the theme's page column so the room can use the whole window width */
    const vw = document.documentElement.clientWidth, par = st.parentElement.getBoundingClientRect();
    st.style.setProperty('--vw', vw + 'px');
    st.style.setProperty('--ml', Math.round(-par.left) + 'px');
    st.style.setProperty('--top', Math.round(st.getBoundingClientRect().top + scrollY) + 'px');
    st.style.setProperty('--bot', bot + 'px');
  };
  f(); addEventListener('resize', f); addEventListener('load', f); setTimeout(f, 1500);
  addEventListener('bdd:refit', f);
})();

/* desk page on big screens: fold the site header into one slim bar; a button shows it again, scrolling folds it */
(() => {
  const body = document.body, nav = document.querySelector('.bd-nav');
  if (!body.classList.contains('bdd-desk-page') || !nav || !document.querySelector('.bdd2.stage')) return;
  const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };
  const txt = s => (document.querySelector(s)?.textContent || '').trim();

  const mark = el('a', 'bdd-bar-mark', 'Blockdesk News'); mark.append(el('span', 'dot', '.'));
  mark.href = document.querySelector('.bd-nameplate a')?.href || '/';

  /* SOL from the desk's own terminal, Fear & Greed from the masthead: copied as shown, nothing new */
  const stats = el('div', 'bdd-bar-stats');
  const solPx = txt('.bdd2 .t-top .px'), solCh = document.querySelector('.bdd2 .t-top .px + span');
  if (solPx) {
    const s = el('span'); s.append('SOL ', el('b', '', solPx));
    if (solCh && solCh.textContent.trim()) s.append(' ', el('span', solCh.classList.contains('dn') ? 'dn' : 'up', solCh.textContent.trim()));
    stats.append(s);
  }
  const fgV = txt('#bd-almanac-fng .val'), fgD = txt('#bd-almanac-fng .delta');
  if (fgV) { const s = el('span'); s.append('Fear & Greed ', el('b', '', fgV)); if (fgD) s.append(el('span', 'fgw', ' · ' + fgD)); stats.append(s); }

  const btn = el('button', 'bdd-hdr-btn'); btn.type = 'button';
  let openAt = 0;
  const set = open => {
    body.classList.toggle('bdd-hdr-open', open);
    btn.setAttribute('aria-expanded', open);
    btn.textContent = open ? 'Hide header ▴' : 'Show header ▾';
    openAt = scrollY;
    dispatchEvent(new Event('bdd:refit'));
  };
  btn.addEventListener('click', () => set(!body.classList.contains('bdd-hdr-open')));
  addEventListener('scroll', () => { if (body.classList.contains('bdd-hdr-open') && scrollY > openAt + 40) set(false); }, { passive: true });

  nav.classList.add('bdd-bar');
  nav.prepend(mark); nav.append(stats, btn);
  set(false);
})();
