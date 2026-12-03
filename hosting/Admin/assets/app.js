/* Print Work — yagona admin panel (PW Ombor, Qarz bot, Herbalife kalkulator)
 * Build talab qilinmaydi: oddiy JavaScript. Backend: ./api/*.php va ../PWombor/api/*.php
 */
'use strict';

const CFG = Object.assign({ api: 'api', pw: '../PWombor/api' }, window.ADMIN_CONFIG || {});
let TOKEN = localStorage.getItem('pwadmin_token');
let USER = (() => { try { return JSON.parse(localStorage.getItem('pwadmin_user') || 'null'); } catch { return null; } })();

/* =====================================================================
 *  Yordamchilar
 * ===================================================================== */
function h(tag, attrs, ...kids) {
  const el = document.createElement(tag);
  let value;
  if (attrs) {
    for (const [k, v] of Object.entries(attrs)) {
      if (v === null || v === undefined || v === false) continue;
      if (k === 'class') el.className = v;
      else if (k === 'value') value = v;
      else if (k === 'html') el.innerHTML = v;
      else if (k === 'style' && typeof v === 'object') Object.assign(el.style, v);
      else if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2), v);
      else if (k === 'checked' || k === 'disabled' || k === 'selected') el[k] = !!v;
      else el.setAttribute(k, v === true ? '' : v);
    }
  }
  for (const c of kids.flat(Infinity)) {
    if (c === null || c === undefined || c === false) continue;
    el.append(c instanceof Node ? c : document.createTextNode(String(c)));
  }
  if (value !== undefined) el.value = value;
  return el;
}
const $ = (sel, root = document) => root.querySelector(sel);
const num = (n) => {
  const x = Number(n) || 0;
  const [i, d] = (Math.round(x * 100) / 100).toString().split('.');
  return i.replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + (d ? ',' + d : '');
};
const money = (n) => num(Math.round(Number(n) || 0)) + ' so‘m';
const dt = (s) => (s ? String(s).replace('T', ' ').slice(0, 16) : '—');
const today = () => new Date().toISOString().slice(0, 10);
const qs = (p) => {
  if (!p) return '';
  const e = Object.entries(p).filter(([, v]) => v !== undefined && v !== null && v !== '');
  return e.length ? '&' + new URLSearchParams(e).toString() : '';
};
const debounce = (fn, ms = 350) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
const tgUser = (id) => h('a', { href: 'tg://user?id=' + id, class: 'mono', title: 'Telegram’da ochish' }, id);

function toast(msg, type = '') {
  const t = h('div', { class: 'toast ' + type }, msg);
  $('#toasts').append(t);
  setTimeout(() => t.remove(), type === 'err' ? 6000 : 3200);
}
const ok = (m) => toast(m || 'Saqlandi', 'ok');
const fail = (e) => toast(e && e.message ? e.message : String(e), 'err');

/* Ikonkalar (SVG, emoji ishlatilmaydi) */
const ICON_PATHS = {
  home: '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/>',
  box: '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5"/><path d="M12 13v8"/>',
  wallet: '<rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 10h18"/><path d="M16 15h2"/><path d="M6 6V4h11v2"/>',
  leaf: '<path d="M5 19c0-8 5-14 15-15-1 10-7 15-15 15z"/><path d="M5 19 13 11"/>',
  grid: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
  edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
  trash: '<path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13h10l1-13"/>',
  x: '<path d="M6 6l12 12M18 6 6 18"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  refresh: '<path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/>',
  logout: '<path d="M15 4h4v16h-4"/><path d="M10 8l-4 4 4 4"/><path d="M6 12h10"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>',
  menu: '<path d="M4 7h16M4 12h16M4 17h16"/>',
  back: '<path d="M15 5l-7 7 7 7"/>',
};
function icon(name, size = 18) {
  const s = h('span', { class: 'ico', 'aria-hidden': 'true' });
  s.innerHTML = `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">${ICON_PATHS[name] || ''}</svg>`;
  return s;
}

/* =====================================================================
 *  API
 * ===================================================================== */
async function request(url, { method = 'GET', body } = {}) {
  const headers = {};
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (TOKEN) headers.Authorization = 'Bearer ' + TOKEN;
  let res;
  try {
    res = await fetch(url, { method, headers, body: body !== undefined ? JSON.stringify(body) : undefined, cache: 'no-store' });
  } catch {
    throw new Error('Server bilan aloqa yo‘q. Internetni tekshiring.');
  }
  const txt = await res.text();
  let data = null;
  try { data = txt ? JSON.parse(txt) : null; } catch { data = null; }
  if (res.status === 401 && TOKEN) { logout(true); throw new Error((data && data.error) || 'Sessiya tugagan'); }
  if (!res.ok) throw new Error((data && data.error) || `So‘rov xato bilan tugadi (${res.status})`);
  if (data === null && txt) throw new Error('Server noto‘g‘ri javob qaytardi: ' + txt.replace(/<[^>]+>/g, ' ').trim().slice(0, 160));
  return data;
}
const get = (file, action, params) => request(`${CFG.api}/${file}.php?action=${action}${qs(params)}`);
const post = (file, action, body = {}) => request(`${CFG.api}/${file}.php?action=${action}`, { method: 'POST', body });
const PW = (path, opts) => request(CFG.pw + path, opts);
const photoUrl = (bot, fileId) => fileId ? `${CFG.api}/${bot}.php?action=photo&file_id=${encodeURIComponent(fileId)}&t=${TOKEN}` : '';

/* =====================================================================
 *  UI bloklar: modal, forma, jadval, tasdiqlash
 * ===================================================================== */
function openModal({ title, body, foot, wide, onClose }) {
  const close = () => { if (!ov.isConnected) return; ov.remove(); document.removeEventListener('keydown', esc); if (onClose) onClose(); };
  const esc = (e) => { if (e.key === 'Escape') close(); };
  const ov = h('div', { class: 'overlay', onmousedown: (e) => { if (e.target === ov) close(); } },
    h('div', { class: 'modal' + (wide ? ' wide' : '') },
      h('div', { class: 'modal-head' }, h('h3', null, title), h('button', { class: 'btn ghost icon-only', onclick: close, title: 'Yopish' }, icon('x'))),
      h('div', { class: 'modal-body' }, body),
      foot ? h('div', { class: 'modal-foot' }, foot) : null));
  document.addEventListener('keydown', esc);
  document.body.append(ov);
  return close;
}

function ask(text, { okText = 'Ha', danger = true, title = 'Tasdiqlash' } = {}) {
  return new Promise((resolve) => {
    let done = false;
    const close = openModal({
      title,
      onClose: () => { if (!done) resolve(false); },
      body: h('p', { style: { margin: 0, whiteSpace: 'pre-line' } }, text),
      foot: [
        h('button', { class: 'btn', onclick: () => { done = true; close(); resolve(false); } }, 'Bekor qilish'),
        h('button', { class: 'btn ' + (danger ? 'danger' : 'primary'), onclick: () => { done = true; close(); resolve(true); } }, okText),
      ],
    });
  });
}

/**
 * fields: [{ name, label, type, options:[[v,l]], full, hint, placeholder, step, rows }]
 * onSubmit(values) — xato tashlasa oyna ochiq qoladi.
 */
function formModal({ title, fields, values = {}, submit = 'Saqlash', wide, onSubmit, intro }) {
  const inputs = {};
  const grid = h('div', { class: 'form-grid' });
  for (const f of fields) {
    if (f.type === 'html') { grid.append(h('div', { class: 'full' }, f.node)); continue; }
    const v = values[f.name] ?? f.default ?? '';
    let input;
    if (f.type === 'textarea') input = h('textarea', { class: 'input', rows: f.rows || 4, placeholder: f.placeholder, value: v });
    else if (f.type === 'select') input = h('select', { class: 'input', value: String(v) }, (f.options || []).map(([ov, ol]) => h('option', { value: String(ov) }, ol)));
    else if (f.type === 'checkbox') input = h('input', { type: 'checkbox', checked: !!v });
    else input = h('input', { class: 'input', type: f.type || 'text', step: f.step || (f.type === 'number' ? 'any' : null), placeholder: f.placeholder, value: v, autocomplete: f.type === 'password' ? 'new-password' : 'off' });
    inputs[f.name] = input;
    const wrap = f.type === 'checkbox'
      ? h('label', { class: 'check' + (f.full ? ' full' : '') }, input, f.label)
      : h('div', { class: 'field' + (f.full || f.type === 'textarea' ? ' full' : '') }, h('label', null, f.label), input, f.hint ? h('div', { class: 'hint' }, f.hint) : null);
    grid.append(wrap);
  }
  const btn = h('button', { class: 'btn primary', type: 'submit' }, submit);
  const form = h('form', {
    onsubmit: async (e) => {
      e.preventDefault();
      const out = {};
      for (const f of fields) {
        const i = inputs[f.name];
        if (!i) continue;
        out[f.name] = f.type === 'checkbox' ? i.checked : i.value;
      }
      btn.disabled = true;
      try { await onSubmit(out); close(); } catch (err) { fail(err); } finally { btn.disabled = false; }
    },
  }, intro ? h('div', { class: 'mb muted' }, intro) : null, grid, h('button', { type: 'submit', style: { display: 'none' } }));
  const close = openModal({ title, wide, body: form, foot: [h('button', { class: 'btn', onclick: () => close() }, 'Bekor qilish'), h('button', { class: 'btn primary', onclick: () => form.requestSubmit() }, submit)] });
  const first = Object.values(inputs)[0];
  if (first && first.focus) setTimeout(() => first.focus(), 30);
  return close;
}

/** cols: [{ t: sarlavha, k: kalit, r: (row)=>node, cls }] */
function table(cols, rows, { empty = 'Ma’lumot yo‘q', onRow } = {}) {
  if (!rows || !rows.length) return h('div', { class: 'card' }, h('div', { class: 'empty' }, empty));
  // Telefonda: asosiy ustun kartochka sarlavhasi bo'ladi, '#' va m:false ustunlar yashiriladi
  const pi = cols.findIndex((c) => c.t && c.t !== '#' && !(c.cls || '').includes('num'));
  const tdCls = (c, i) => [c.cls, i === pi ? 'pc' : '', c.t === '#' || c.m === false ? 'hm' : '', !c.t && !(c.cls || '').includes('act') ? 'full' : ''].filter(Boolean).join(' ');
  return h('div', { class: 'card table-wrap' }, h('table', { class: 'tbl' },
    h('thead', null, h('tr', null, cols.map((c) => h('th', { class: c.cls || '' }, c.t)))),
    h('tbody', null, rows.map((r) => h('tr', { class: onRow ? 'clickable' : '', onclick: onRow ? (e) => { if (!e.target.closest('button,a,input,select')) onRow(r); } : null },
      cols.map((c, i) => h('td', { class: tdCls(c, i), 'data-label': c.t || null }, c.r ? c.r(r) : (r[c.k] ?? '—'))))))));
}

const btn = (label, onclick, cls = '') => h('button', { class: 'btn sm ' + cls + (label instanceof Node ? ' icon-only' : ''), title: label instanceof Node ? (cls.includes('danger') ? 'O‘chirish' : 'Tahrirlash') : null, onclick: async (e) => { e.stopPropagation(); const b = e.currentTarget; b.disabled = true; try { await onclick(e); } catch (err) { fail(err); } finally { b.disabled = false; } } }, label);
const badge = (text, cls = '') => h('span', { class: 'badge ' + cls }, text);
const stat = (lbl, val, sub, ic, tone = 'blue') => h('div', { class: 'card stat' }, ic ? h('div', { class: 'stat-ico ' + tone }, icon(ic, 18)) : null, h('div', { class: 'lbl' }, lbl), h('div', { class: 'val' }, val), sub ? h('div', { class: 'sub' }, sub) : null);
const spinner = () => h('div', { class: 'spinner' });

function pageHead(el, title, desc, ...actions) {
  el.append(h('div', { class: 'page-head' }, h('div', null, h('h1', null, title), desc ? h('p', null, desc) : null), h('div', { class: 'actions' }, actions)));
}

function tabs(items, active, onChange) {
  return h('div', { class: 'tabs' }, items.map(([k, l]) => h('button', { class: k === active ? 'active' : '', onclick: () => onChange(k) }, l)));
}

/** Matnlar ro'yxatini tahrirlash (kanallar, adminlar) */
function listEditor(values, placeholder) {
  const box = h('div', { class: 'list-edit' });
  const add = (v = '') => {
    const row = h('div', { class: 'row' }, h('input', { class: 'input', value: v, placeholder }), h('button', { class: 'btn sm danger', type: 'button', onclick: () => row.remove() }, icon('x', 16)));
    box.insertBefore(row, addBtn);
  };
  const addBtn = h('button', { class: 'btn sm', type: 'button', onclick: () => add() }, '+ Qo‘shish');
  box.append(addBtn);
  (values.length ? values : ['']).forEach((v) => add(v));
  box.getValues = () => [...box.querySelectorAll('input')].map((i) => i.value.trim()).filter(Boolean);
  return box;
}

/* =====================================================================
 *  Router va karkas
 * ===================================================================== */
const SECTIONS = [
  { key: 'dashboard', label: 'Bosh', title: 'Bosh sahifa', icon: 'home', items: [['dashboard', 'Bosh sahifa']] },
  { key: 'pw', label: 'Ombor', title: 'PW Ombor', icon: 'box', items: [['pw/products', 'Mahsulotlar'], ['pw/transactions', 'Operatsiyalar'], ['pw/warehouses', 'Omborlar'], ['pw/categories', 'Kategoriyalar'], ['pw/suppliers', 'Yetkazib beruvchilar'], ['pw/users', 'Foydalanuvchilar'], ['pw/settings', 'Sozlamalar']] },
  { key: 'qarz', label: 'Qarz', title: 'Qarz bot', icon: 'wallet', badge: 'qarzPay', items: [['qarz/clients', 'Mijozlar'], ['qarz/payments', 'Cheklar', 'qarzPay'], ['qarz/stats', 'Statistika'], ['qarz/templates', 'Stiker va matnlar'], ['qarz/settings', 'Sozlamalar']] },
  { key: 'hl', label: 'Herbalife', title: 'Herbalife', icon: 'leaf', items: [['hl/products', 'Mahsulotlar'], ['hl/news', 'Yangiliklar'], ['hl/settings', 'Sozlamalar']] },
  { key: 'more', label: 'Boshqa', title: 'Boshqa', icon: 'grid', items: [['system', 'Tizim holati'], ['account', 'Hisob']] },
];
const sectionOf = (path) => {
  const k = path.split('/')[0];
  return SECTIONS.find((s) => s.key === k) || SECTIONS.find((s) => s.items.some(([p]) => p === path)) || SECTIONS[0];
};
const ROUTES = [];
const ROUTE_FN = {};
const route = (pattern, fn) => { ROUTE_FN[pattern] = fn; ROUTES.push({ re: new RegExp('^' + pattern.replace(/:\w+/g, '([^/]+)') + '$'), fn }); };
const go = (path) => { location.hash = '#/' + path; };
let renderSeq = 0;
const BADGES = {};
const badgeEl = (key) => key ? h('span', { class: 'count', 'data-badge': key, style: { display: 'none' } }) : null;
const isActive = (path, p) => path === p || path.startsWith(p + '/') || path.startsWith(p.replace(/s$/, '') + '/');

function shell() {
  const app = $('#app');
  app.innerHTML = '';
  const side = h('aside', { class: 'sidebar', id: 'sidebar' },
    h('div', { class: 'brand' }, h('div', { class: 'brand-logo' }, 'PW'), h('div', null, h('b', null, 'Print Work'), h('small', null, 'Admin panel'))),
    SECTIONS.map((g) => h('div', { class: 'nav-group' },
      h('div', { class: 'nav-title' }, icon(g.icon, 16), g.title),
      h('nav', { class: 'nav' }, g.items.map(([path, label, bk]) => h('a', { href: '#/' + path, 'data-path': path }, h('span', null, label), badgeEl(bk)))))),
    h('button', { class: 'nav-logout', onclick: () => logout() }, icon('logout', 16), 'Chiqish'));
  const main = h('div', { class: 'main' },
    h('header', { class: 'topbar' },
      h('div', { class: 'brand-logo sm mobile-only' }, 'PW'),
      h('div', { class: 'top-title', id: 'topTitle' }),
      h('div', { class: 'grow' }),
      h('a', { class: 'user-chip', href: '#/account' }, icon('user', 16), h('span', null, USER ? USER.username : ''))),
    h('div', { class: 'subnav', id: 'subnav' }),
    h('div', { class: 'content', id: 'content' }));
  const tabbar = h('nav', { class: 'tabbar', id: 'tabbar' }, SECTIONS.map((g) => h('a', { href: '#/' + g.items[0][0], 'data-sec': g.key },
    h('span', { class: 'tab-ico' }, icon(g.icon, 22), badgeEl(g.badge)), h('span', null, g.label))));
  app.append(h('div', { class: 'layout' }, side, main), tabbar);
}

function updateNav(path) {
  const sec = sectionOf(path);
  document.querySelectorAll('.nav a').forEach((a) => a.classList.toggle('active', isActive(path, a.dataset.path)));
  document.querySelectorAll('.tabbar a').forEach((a) => a.classList.toggle('active', a.dataset.sec === sec.key));
  $('#topTitle').textContent = sec.title;
  const sub = $('#subnav');
  sub.innerHTML = '';
  if (sec.items.length > 1) {
    sub.append(...sec.items.map(([p, label, bk]) => h('a', { href: '#/' + p, class: isActive(path, p) ? 'active' : '' }, label, badgeEl(bk))));
    sub.style.display = '';
    const act = sub.querySelector('.active');
    if (act) act.scrollIntoView({ inline: 'center', block: 'nearest' });
  } else sub.style.display = 'none';
  paintBadges();
}

async function render() {
  if (!TOKEN) return loginPage();
  if (!$('#sidebar')) shell();
  const path = (location.hash.replace(/^#\/?/, '') || 'dashboard').split('?')[0];
  updateNav(path);
  const content = $('#content');
  content.innerHTML = '';
  content.append(spinner());
  const seq = ++renderSeq;
  const r = ROUTES.find((x) => x.re.test(path)) || ROUTES[0];
  const params = path.match(r.re)?.slice(1) || [];
  const el = h('div', { class: 'page' });
  try {
    await r.fn(el, ...params.map(decodeURIComponent));
  } catch (e) {
    el.append(h('div', { class: 'card card-pad' }, h('b', null, 'Xatolik: '), e.message || String(e)));
  }
  if (seq !== renderSeq) return;
  content.innerHTML = '';
  content.append(el);
  window.scrollTo(0, 0);
}
const reload = () => render();

function paintBadges() {
  document.querySelectorAll('[data-badge]').forEach((b) => {
    const n = BADGES[b.dataset.badge] || 0;
    b.textContent = n > 99 ? '99+' : n;
    b.style.display = n ? '' : 'none';
  });
}
async function refreshBadges() {
  if (!TOKEN) return;
  try { BADGES.qarzPay = (await get('qarz', 'overview')).pending_payments || 0; } catch { BADGES.qarzPay = 0; }
  paintBadges();
}

function logout(silent) {
  if (!silent && TOKEN) post('auth', 'logout').catch(() => {});
  TOKEN = null; USER = null;
  localStorage.removeItem('pwadmin_token');
  localStorage.removeItem('pwadmin_user');
  if (!silent) loginPage(); else setTimeout(loginPage, 0);
}

function loginPage() {
  const app = $('#app');
  app.innerHTML = '';
  const u = h('input', { class: 'input', autocomplete: 'username', placeholder: 'username' });
  const p = h('input', { class: 'input', type: 'password', autocomplete: 'current-password', placeholder: '••••••' });
  const b = h('button', { class: 'btn primary', type: 'submit', style: { width: '100%', justifyContent: 'center', padding: '10px' } }, 'Kirish');
  app.append(h('div', { class: 'login-wrap' }, h('form', {
    class: 'card login',
    onsubmit: async (e) => {
      e.preventDefault();
      b.disabled = true;
      try {
        const r = await request(`${CFG.api}/auth.php?action=login`, { method: 'POST', body: { username: u.value.trim(), password: p.value } });
        TOKEN = r.token; USER = r.user;
        localStorage.setItem('pwadmin_token', TOKEN);
        localStorage.setItem('pwadmin_user', JSON.stringify(USER));
        // PW Ombor sayti bilan bir xil token — o'sha brauzerda ombor sayti ham ochiq bo'ladi
        app.innerHTML = '';
        render();
        refreshBadges();
      } catch (err) { fail(err); } finally { b.disabled = false; }
    },
  },
  h('div', { class: 'brand-logo lg' }, 'PW'),
  h('h1', null, 'Admin panel'),
  h('p', null, 'PW Ombor, Qarz bot va Herbalife kalkulatori. PW Ombor administrator login/paroli bilan kiring.'),
  h('div', { class: 'field' }, h('label', null, 'Login'), u),
  h('div', { class: 'field' }, h('label', null, 'Parol'), p),
  b)));
  setTimeout(() => u.focus(), 30);
}

/* =====================================================================
 *  BOSH SAHIFA
 * ===================================================================== */
function sysCard({ ic, title, link, res, rows, extra }) {
  const card = h('div', { class: 'card sys-card' },
    h('div', { class: 'head' }, h('div', { class: 'icon' }, icon(ic, 20)), h('b', { style: { flex: 1 } }, title),
      h('span', { class: 'dot ' + (res.status === 'fulfilled' ? 'ok' : 'bad'), title: res.status === 'fulfilled' ? 'Ishlayapti' : 'Xato' })));
  if (res.status !== 'fulfilled') {
    card.append(h('div', { class: 'small muted' }, res.reason?.message || 'Ulanib bo‘lmadi'));
  } else {
    card.append(h('div', { class: 'kv' }, rows(res.value).flatMap(([k, v]) => [h('span', null, k), h('span', null, v)])));
    const ex = extra ? extra(res.value) : null;
    if (ex) card.append(ex);
  }
  card.append(h('a', { class: 'more-link', href: '#/' + link }, 'Batafsil', icon('back', 14)));
  return card;
}

route('dashboard', async (el) => {
  const hr = new Date().getHours();
  const greet = hr < 5 ? 'Xayrli tun' : hr < 12 ? 'Xayrli tong' : hr < 18 ? 'Xayrli kun' : 'Xayrli kech';
  const MONTHS = ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr'];
  const nd = new Date();
  const dateStr = `${nd.getDate()}-${MONTHS[nd.getMonth()]}, ${nd.getFullYear()}`;
  el.append(h('div', { class: 'hero' },
    h('div', null, h('div', { class: 'hero-sub' }, dateStr), h('h1', null, `${greet}, ${USER?.username || ''}`)),
    h('button', { class: 'btn glass icon-only', onclick: reload, title: 'Yangilash' }, icon('refresh'))));
  const [pw, qz, hl, low] = await Promise.allSettled([
    PW('/dashboard.php'), get('qarz', 'overview'), get('herbalife', 'overview'), get('pwombor', 'low_stock'),
  ]);
  const g = h('div', { class: 'grid g4 mb' });
  if (pw.status === 'fulfilled') g.append(stat('Ombor qiymati', money(pw.value.inventoryValue), `${pw.value.totalProducts} ta mahsulot`, 'box', 'blue'));
  if (qz.status === 'fulfilled') {
    g.append(stat('Mijozlar qarzi', money(qz.value.total_debt), `${qz.value.debtors} ta qarzdor`, 'wallet', 'violet'));
    g.append(stat('Kutilayotgan cheklar', num(qz.value.pending_payments), 'tasdiqlash kerak', 'refresh', 'amber'));
  }
  if (hl.status === 'fulfilled') g.append(stat('Herbalife', `${num(hl.value.products)} ta`, `${num(hl.value.news)} ta yangilik`, 'leaf', 'green'));
  if (g.childNodes.length) el.append(g);
  el.append(h('div', { class: 'grid g3' },
    sysCard({
      ic: 'box', title: 'PW Ombor', link: 'pw/products', res: pw,
      rows: (d) => [['Bugun kirim', money(d.summary?.today?.kirim)], ['Bugun chiqim', money(d.summary?.today?.chiqim)], ['Kam qoldiq', d.lowStock], ['Omborlar', d.totalWarehouses]],
    }),
    sysCard({
      ic: 'wallet', title: 'Qarz bot', link: 'qarz/clients', res: qz,
      rows: (d) => [['Ochiq qarz', money(d.total_debt)], ['Bugun berildi', money(d.today_given.sum)], ['Bugun to‘landi', money(d.today_paid.sum)], ['Business', d.business_connected ? 'ulangan' : 'ulanmagan']],
    }),
    sysCard({
      ic: 'leaf', title: 'Herbalife', link: 'hl/products', res: hl,
      rows: (d) => [...Object.entries(d.by_category || {}).map(([k, v]) => [k[0].toUpperCase() + k.slice(1), `${v.active} / ${v.total}`]), ['Yangilangan', dt(d.last_update)]],
      extra: (d) => d.products ? null : h('div', { class: 'small' }, badge('Bo‘sh', 'warn'), ' Mahsulotlar sahifasidan standart ro‘yxatni import qiling.'),
    })));

  if (low.status === 'fulfilled' && low.value.length) {
    el.append(h('h3', { class: 'section-title' }, 'Kam qoldiqli mahsulotlar'),
      table([
        { t: 'Mahsulot', k: 'name' }, { t: 'Ombor', k: 'warehouse' },
        { t: 'Qoldiq', cls: 'num', r: (r) => `${num(r.qty)} ${r.unit}` }, { t: 'Minimum', cls: 'num', r: (r) => num(r.min_qty) },
      ], low.value.slice(0, 15)));
  }
  if (pw.status === 'fulfilled' && pw.value.recentTransactions?.length) {
    el.append(h('h3', { class: 'section-title' }, 'Oxirgi operatsiyalar'),
      table([{ t: 'Hujjat', k: 'doc_no' }, { t: 'Turi', r: (r) => txBadge(r.type) }, { t: 'Izoh', k: 'reference' }, { t: 'Summa', cls: 'num', r: (r) => money(r.amount) }, { t: 'Sana', r: (r) => dt(r.created_at) }], pw.value.recentTransactions));
  }
});

/* =====================================================================
 *  PW OMBOR
 * ===================================================================== */
const TX_TYPES = [['kirim', 'Kirim'], ['chiqim', 'Chiqim'], ['transfer', 'Ko‘chirish'], ['hisobdan_chiqarish', 'Hisobdan chiqarish']];
const PRODUCT_TYPES = [['tayyor', 'Tayyor mahsulot'], ['xom', 'Xom ashyo'], ['yarim_tayyor', 'Yarim tayyor']];
function txBadge(t) {
  const m = { kirim: ['Kirim', 'ok'], Kirim: ['Kirim', 'ok'], chiqim: ['Chiqim', 'info'], Chiqim: ['Chiqim', 'info'], transfer: ['Ko‘chirish', ''], 'Ko‘chirish': ['Ko‘chirish', ''], hisobdan_chiqarish: ['Hisobdan chiqarish', 'warn'], 'Hisobdan chiqarish': ['Hisobdan chiqarish', 'warn'] };
  const [l, c] = m[t] || [t, ''];
  return badge(l, c);
}
function categoryOptions(cats, withEmpty = true) {
  const byId = Object.fromEntries(cats.map((c) => [c.id, c]));
  const opts = cats.map((c) => [c.id, c.parentId ? `${byId[c.parentId]?.name || '?'} / ${c.name}` : `${c.name} (bo‘lim)`]).sort((a, b) => a[1].localeCompare(b[1]));
  return withEmpty ? [['', '— tanlanmagan —'], ...opts] : opts;
}

route('pw/products', async (el) => {
  const [products, cats, whs] = await Promise.all([PW('/products.php'), PW('/categories.php'), PW('/warehouses.php')]);
  let q = '', wh = '';
  const add = () => formModal({
    title: 'Yangi mahsulot',
    fields: [
      { name: 'name', label: 'Nomi', full: true },
      { name: 'type', label: 'Turi', type: 'select', options: PRODUCT_TYPES },
      { name: 'categoryId', label: 'Kategoriya', type: 'select', options: categoryOptions(cats) },
      { name: 'warehouse', label: 'Ombor', type: 'select', options: whs.map((w) => [w.name, w.name]) },
      { name: 'unit', label: 'O‘lchov birligi', default: 'dona' },
      { name: 'price', label: 'Narx (so‘m)', type: 'number' },
      { name: 'stock', label: 'Boshlang‘ich qoldiq', type: 'number', default: 0 },
      { name: 'minStock', label: 'Minimal qoldiq', type: 'number', default: 0 },
      { name: 'barcode', label: 'Shtrix kod', hint: 'Bo‘sh qoldirsangiz avtomatik beriladi' },
    ],
    onSubmit: async (v) => { await PW('/products.php', { method: 'POST', body: v }); ok('Mahsulot qo‘shildi'); reload(); },
  });
  const edit = (p) => formModal({
    title: 'Mahsulotni tahrirlash',
    values: p,
    fields: [
      { name: 'name', label: 'Nomi', full: true },
      { name: 'type', label: 'Turi', type: 'select', options: PRODUCT_TYPES },
      { name: 'categoryId', label: 'Kategoriya', type: 'select', options: categoryOptions(cats) },
      { name: 'price', label: 'Narx (so‘m)', type: 'number' },
      { name: 'barcode', label: 'Shtrix kod' },
      { name: 'stock', label: `Qoldiq (${p.warehouse})`, type: 'number', hint: 'To‘g‘ridan-to‘g‘ri o‘zgartirish (hujjatsiz)' },
      { name: 'minStock', label: 'Minimal qoldiq', type: 'number' },
    ],
    onSubmit: async (v) => { await PW('/products.php', { method: 'PUT', body: { id: p.id, ...v, categoryId: v.categoryId || 0 } }); ok(); reload(); },
  });
  const list = h('div');
  const draw = () => {
    const ql = q.toLowerCase();
    const rows = products.filter((p) => (!wh || p.warehouseId === wh) && (!ql || [p.name, p.sku, p.barcode, p.category].some((x) => String(x || '').toLowerCase().includes(ql))));
    list.innerHTML = '';
    list.append(h('div', { class: 'muted small mb' }, `${rows.length} ta yozuv`), table([
      { t: 'Mahsulot', r: (p) => h('div', null, h('b', null, p.name), h('div', { class: 'small muted' }, `${p.sku} · ${PRODUCT_TYPES.find((t) => t[0] === p.type)?.[1] || p.type}`)) },
      { t: 'Shtrix kod', r: (p) => h('span', { class: 'mono' }, p.barcode || '—') },
      { t: 'Kategoriya', k: 'category' }, { t: 'Ombor', k: 'warehouse' },
      { t: 'Qoldiq', cls: 'num', r: (p) => `${num(p.stock)} ${p.unit}` }, { t: 'Min', cls: 'num', r: (p) => num(p.minStock) },
      { t: 'Narx', cls: 'num', r: (p) => money(p.price) },
      { t: 'Holat', r: (p) => badge(p.status, p.status === 'Faol' ? 'ok' : 'warn') },
      { t: '', cls: 'act', r: (p) => [btn(icon('edit', 16), () => edit(p)), btn(icon('trash', 16), async () => { if (await ask(`"${p.name}" (${p.warehouse}) qoldig‘i o‘chirilsinmi?`)) { await PW('/products.php?id=' + p.id, { method: 'DELETE' }); ok('O‘chirildi'); reload(); } }, 'danger')] },
    ], rows, { empty: 'Mahsulot topilmadi' }));
  };
  pageHead(el, 'Mahsulotlar', 'PW Ombor — barcha omborlardagi mahsulotlar va qoldiqlar', h('button', { class: 'btn primary', onclick: add }, '+ Mahsulot'));
  el.append(h('div', { class: 'toolbar' },
    h('input', { class: 'input', placeholder: 'Qidirish: nom, SKU, shtrix kod…', oninput: debounce((e) => { q = e.target.value; draw(); }, 150) }),
    h('select', { class: 'input', onchange: (e) => { wh = e.target.value; draw(); } }, h('option', { value: '' }, 'Barcha omborlar'), whs.map((w) => h('option', { value: w.id }, w.name)))), list);
  draw();
});

route('pw/transactions', async (el, type = '') => {
  let cur = type === 'all' ? '' : type;
  const [rows, products, whs, sups] = await Promise.all([PW('/transactions.php' + (cur ? '?type=' + cur : '')), PW('/products.php'), PW('/warehouses.php'), PW('/suppliers.php')]);
  const uniq = [...new Map(products.map((p) => [p.productId, p])).values()].sort((a, b) => a.name.localeCompare(b.name));
  const create = () => formModal({
    title: 'Yangi operatsiya',
    fields: [
      { name: 'type', label: 'Turi', type: 'select', options: TX_TYPES, default: cur || 'kirim' },
      { name: 'date', label: 'Sana', type: 'date', default: today() },
      { name: 'productId', label: 'Mahsulot', type: 'select', options: uniq.map((p) => [p.productId, `${p.name}${p.barcode ? ' · ' + p.barcode : ''}`]), full: true },
      { name: 'warehouse', label: 'Ombor (qayerdan / qayerga)', type: 'select', options: whs.map((w) => [w.name, w.name]) },
      { name: 'targetWarehouse', label: 'Qaysi omborga (faqat ko‘chirish)', type: 'select', options: [['', '—'], ...whs.map((w) => [w.name, w.name])] },
      { name: 'qty', label: 'Miqdor', type: 'number' },
      { name: 'price', label: 'Narx (bo‘sh — mahsulot narxi)', type: 'number' },
      { name: 'supplier', label: 'Yetkazib beruvchi (faqat kirim)', type: 'select', options: [['', '—'], ...sups.map((s) => [s.name, s.name])] },
      { name: 'reference', label: 'Izoh / hujjat' },
      { name: 'reason', label: 'Sabab (hisobdan chiqarish)', full: true },
    ],
    onSubmit: async (v) => {
      const p = uniq.find((x) => x.productId === v.productId);
      if (!p) throw new Error('Mahsulotni tanlang');
      if (!(Number(v.qty) > 0)) throw new Error('Miqdor 0 dan katta bo‘lsin');
      if (v.type === 'transfer' && (!v.targetWarehouse || v.targetWarehouse === v.warehouse)) throw new Error('Ko‘chirish uchun boshqa omborni tanlang');
      await PW('/transactions.php', { method: 'POST', body: { ...v, productName: p.name, barcode: p.barcode || undefined, category: p.category, unit: p.unit, price: v.price === '' ? p.price : Number(v.price), qty: Number(v.qty) } });
      ok('Operatsiya saqlandi'); reload();
    },
  });
  pageHead(el, 'Operatsiyalar', 'Kirim, chiqim, ko‘chirish va hisobdan chiqarish hujjatlari', h('button', { class: 'btn primary', onclick: create }, '+ Operatsiya'));
  el.append(tabs([['', 'Hammasi'], ...TX_TYPES], cur, (k) => go('pw/transactions/' + (k || 'all'))));
  el.append(table([
    { t: 'Hujjat', r: (r) => h('span', { class: 'mono' }, r.docNo) }, { t: 'Turi', r: (r) => txBadge(r.type) },
    { t: 'Izoh', k: 'reference' }, { t: 'Miqdor', cls: 'num', r: (r) => num(r.qty) }, { t: 'Summa', cls: 'num', r: (r) => money(r.amount) },
    { t: 'Sana', r: (r) => dt(r.date) },
    { t: '', cls: 'act', r: (r) => btn(icon('trash', 16), async () => { if (await ask(`${r.docNo} hujjati o‘chirilsinmi?\nQoldiq avtomatik ORQAGA qaytariladi.`)) { await post('pwombor', 'tx_delete', { id: r.id }); ok('Hujjat o‘chirildi, qoldiq qaytarildi'); reload(); } }, 'danger') },
  ], rows, { empty: 'Operatsiyalar yo‘q' }));
});
route('pw/transactions/:type', (el, t) => ROUTE_FN['pw/transactions'](el, t));

route('pw/warehouses', async (el) => {
  const rows = await PW('/warehouses.php');
  const form = (w = {}) => formModal({
    title: w.id ? 'Omborni tahrirlash' : 'Yangi ombor', values: w,
    fields: [{ name: 'name', label: 'Nomi' }, { name: 'code', label: 'Kodi', placeholder: 'ASO-01' }],
    onSubmit: async (v) => { await PW('/warehouses.php', { method: w.id ? 'PUT' : 'POST', body: { id: w.id, ...v } }); ok(); reload(); },
  });
  pageHead(el, 'Omborlar', 'Saqlash joylari', h('button', { class: 'btn primary', onclick: () => form() }, '+ Ombor'));
  el.append(table([
    { t: 'Nomi', k: 'name' }, { t: 'Kodi', r: (r) => h('span', { class: 'mono' }, r.code) },
    { t: 'Mahsulotlar', cls: 'num', k: 'products' }, { t: 'Qiymati', cls: 'num', r: (r) => money(r.value) },
    { t: '', cls: 'act', r: (r) => [btn(icon('edit', 16), () => form(r)), btn(icon('trash', 16), async () => { if (await ask(`"${r.name}" ombori o‘chirilsinmi? Undagi barcha qoldiqlar ham o‘chadi!`)) { await PW('/warehouses.php?id=' + r.id, { method: 'DELETE' }); ok('O‘chirildi'); reload(); } }, 'danger')] },
  ], rows));
});

route('pw/categories', async (el) => {
  const cats = await PW('/categories.php');
  const sections = cats.filter((c) => !c.parentId);
  const add = (parentId) => formModal({
    title: parentId === undefined ? 'Yangi bo‘lim' : 'Yangi kategoriya',
    fields: [
      { name: 'name', label: 'Nomi' },
      ...(parentId === undefined ? [] : [{ name: 'parentId', label: 'Bo‘lim', type: 'select', options: sections.map((s) => [s.id, s.name]) }]),
    ],
    values: { parentId },
    onSubmit: async (v) => { await PW('/categories.php', { method: 'POST', body: { name: v.name, parentId: v.parentId || null } }); ok(); reload(); },
  });
  const del = async (c) => {
    if (!(await ask(`"${c.name}" o‘chirilsinmi?`))) return;
    try { await PW('/categories.php?id=' + c.id, { method: 'DELETE' }); }
    catch (e) {
      if (!(await ask(e.message + '\n\nBaribir o‘chirilsinmi?', { okText: 'Baribir o‘chirish' }))) return;
      await PW('/categories.php?id=' + c.id + '&force=1', { method: 'DELETE' });
    }
    ok('O‘chirildi'); reload();
  };
  pageHead(el, 'Bo‘lim va kategoriyalar', 'Ikki darajali tuzilma: bo‘lim → kategoriya',
    h('button', { class: 'btn', onclick: () => add() }, '+ Bo‘lim'), h('button', { class: 'btn primary', onclick: () => add(sections[0]?.id || '') }, '+ Kategoriya'));
  const orphan = cats.filter((c) => c.parentId && !cats.some((s) => s.id === c.parentId));
  el.append(h('div', { class: 'grid g3' }, sections.map((s) => h('div', { class: 'card card-pad' },
    h('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } }, h('h3', { style: { margin: 0, flex: 1 } }, s.name), btn('+', () => add(s.id)), btn(icon('trash', 16), () => del(s), 'danger')),
    h('div', { class: 'sep' }),
    cats.filter((c) => c.parentId === s.id).map((c) => h('div', { style: { display: 'flex', alignItems: 'center', padding: '4px 0' } }, h('span', { style: { flex: 1 } }, '• ' + c.name), btn(icon('x', 16), () => del(c), 'danger'))),
    cats.some((c) => c.parentId === s.id) ? null : h('div', { class: 'muted small' }, 'Kategoriya yo‘q')))));
  if (!sections.length) el.append(h('div', { class: 'card empty' }, 'Bo‘limlar yo‘q'));
  if (orphan.length) el.append(h('p', { class: 'muted' }, 'Bo‘limsiz: ', orphan.map((c) => c.name).join(', ')));
});

route('pw/suppliers', async (el) => {
  const rows = await PW('/suppliers.php');
  const form = (s = {}) => formModal({
    title: s.id ? 'Yetkazib beruvchi' : 'Yangi yetkazib beruvchi', values: s,
    fields: [
      { name: 'name', label: 'Nomi' }, { name: 'phone', label: 'Telefon' },
      ...(s.id ? [{ name: 'status', label: 'Holat', type: 'select', options: [['Faol', 'Faol'], ['Tekshirish kerak', 'Tekshirish kerak'], ['Nofaol', 'Nofaol']] }, { name: 'debt', label: 'Qarzdorlik (so‘m)', type: 'number' }] : []),
    ],
    onSubmit: async (v) => { await PW('/suppliers.php', { method: s.id ? 'PUT' : 'POST', body: { id: s.id, ...v } }); ok(); reload(); },
  });
  pageHead(el, 'Yetkazib beruvchilar', null, h('button', { class: 'btn primary', onclick: () => form() }, '+ Qo‘shish'));
  el.append(table([
    { t: 'Nomi', k: 'name' }, { t: 'Telefon', k: 'phone' }, { t: 'Buyurtmalar', cls: 'num', k: 'orders' },
    { t: 'Qarz', cls: 'num', r: (r) => money(r.debt) }, { t: 'Holat', r: (r) => badge(r.status, r.status === 'Faol' ? 'ok' : 'warn') },
    { t: '', cls: 'act', r: (r) => [btn(icon('edit', 16), () => form(r)), btn(icon('trash', 16), async () => { if (await ask(`"${r.name}" o‘chirilsinmi?`)) { await PW('/suppliers.php?id=' + r.id, { method: 'DELETE' }); ok('O‘chirildi'); reload(); } }, 'danger')] },
  ], rows));
});

const ROLES = [['admin', 'Administrator'], ['manager', 'Ombor mudiri'], ['operator', 'Operator']];
route('pw/users', async (el) => {
  const rows = await get('pwombor', 'users');
  const add = () => formModal({
    title: 'Yangi foydalanuvchi',
    fields: [{ name: 'username', label: 'Username' }, { name: 'phone', label: 'Telefon' }, { name: 'password', label: 'Parol', type: 'password' }, { name: 'role', label: 'Rol', type: 'select', options: ROLES, default: 'operator' }],
    onSubmit: async (v) => { await post('pwombor', 'user_create', v); ok('Foydalanuvchi yaratildi'); reload(); },
  });
  pageHead(el, 'Foydalanuvchilar', 'PW Ombor xodimlari. Administratorlar shu admin panelga ham kira oladi.', h('button', { class: 'btn primary', onclick: add }, '+ Foydalanuvchi'));
  el.append(table([
    { t: 'Username', r: (r) => h('b', null, r.username, r.id === USER?.id ? ' (siz)' : '') }, { t: 'Telefon', k: 'phone' },
    { t: 'Rol', r: (r) => h('select', { class: 'input', style: { width: 'auto' }, value: r.role, onchange: async (e) => { try { await post('pwombor', 'user_update', { id: r.id, role: e.target.value }); ok('Rol o‘zgardi'); } catch (err) { fail(err); e.target.value = r.role; } } }, ROLES.map(([k, l]) => h('option', { value: k }, l))) },
    { t: 'Holat', r: (r) => r.is_active ? badge('Faol', 'ok') : badge('Bloklangan', 'bad') },
    { t: 'Yaratilgan', r: (r) => dt(r.created_at) }, { t: 'Oxirgi kirish', r: (r) => dt(r.last_login) },
    { t: '', cls: 'act', r: (r) => [
      btn(r.is_active ? 'Bloklash' : 'Faollashtirish', async () => { await post('pwombor', 'user_update', { id: r.id, is_active: !r.is_active }); ok(); reload(); }, r.is_active ? 'danger' : 'ok'),
      btn('Parol', () => formModal({ title: `${r.username} — yangi parol`, fields: [{ name: 'password', label: 'Yangi parol', type: 'password' }], onSubmit: async (v) => { await post('pwombor', 'user_password', { id: r.id, password: v.password }); ok('Parol o‘zgartirildi'); } })),
      btn(icon('trash', 16), async () => { if (await ask(`${r.username} o‘chirilsinmi?`)) { await post('pwombor', 'user_delete', { id: r.id }); ok('O‘chirildi'); reload(); } }, 'danger'),
    ] },
  ], rows));
});

route('pw/settings', async (el) => {
  const s = await PW('/settings.php');
  pageHead(el, 'PW Ombor sozlamalari');
  const keys = [['company_name', 'Kompaniya nomi'], ['app_name', 'Tizim nomi'], ['currency', 'Valyuta belgisi']];
  const inputs = {};
  el.append(h('div', { class: 'card card-pad', style: { maxWidth: '560px' } },
    keys.map(([k, l]) => h('div', { class: 'field mb' }, h('label', null, l), inputs[k] = h('input', { class: 'input', value: s[k] || '' }))),
    btn('Saqlash', async () => { for (const [k] of keys) await PW('/settings.php', { method: 'POST', body: { key: k, value: inputs[k].value } }); ok(); }, 'primary')));
});

/* =====================================================================
 *  QARZ BOT
 * ===================================================================== */
const ORDER_STATUS = { open: ['Ochiq', 'warn'], closed: ['To‘langan', 'ok'], voided: ['O‘chirilgan', ''] };

route('qarz/clients', async (el) => {
  const ov = await get('qarz', 'overview');
  let q = '', filter = 'debt';
  pageHead(el, 'Qarz bot — mijozlar', 'Telegram Business orqali yozilgan qarzlar',
    h('button', { class: 'btn', onclick: () => formModal({
      title: 'Barcha qarzdorlarga eslatma',
      intro: 'Har bir qarzdorga botdagi bilan bir xil formatda (har bir ochiq qarz + jami summa + karta raqami) xabar yuboriladi.',
      fields: [{ name: 'except_hours', label: 'Oxirgi necha soat ichida qarz olganlarni o‘tkazib yuborish', type: 'number', default: 0, hint: '0 — hammaga yuboriladi' }],
      submit: 'Yuborish',
      onSubmit: async (v) => {
        const r = await post('qarz', 'notify_all', { except_hours: Number(v.except_hours) || 0 });
        toast(`Yuborildi: ${r.sent}, yuborilmadi: ${r.failed}, o‘tkazildi: ${r.skipped}`, r.failed ? 'err' : 'ok');
      },
    }) }, 'Hammaga eslatma'));
  el.append(h('div', { class: 'grid g4 mb' },
    stat('Jami ochiq qarz', money(ov.total_debt), `${ov.open_orders} ta yozuv`), stat('Qarzdorlar', ov.debtors, `jami mijozlar: ${ov.clients}`),
    stat('Bugun berildi', money(ov.today_given.sum), `${ov.today_given.count} ta`), stat('Bugun to‘landi', money(ov.today_paid.sum), `${ov.today_paid.count} ta`)));
  if (!ov.business_connected) el.append(h('div', { class: 'card card-pad mb' }, badge('Diqqat', 'warn'), ' Business Connection topilmadi — mijozlarga xabar yuborib bo‘lmaydi. Telegram → Sozlamalar → Telegram Business → Chatbots bo‘limida botni ulang.'));
  const list = h('div', null, spinner());
  const load = async () => {
    try {
      const rows = await get('qarz', 'clients', { q, filter });
      list.innerHTML = '';
      list.append(h('div', { class: 'muted small mb' }, `${rows.length} ta mijoz · jami ${money(rows.reduce((s, r) => s + r.total_debt, 0))}`), table([
        { t: 'Mijoz', r: (r) => h('div', null, h('b', null, r.name), h('div', { class: 'small muted' }, [r.username ? '@' + r.username : null, r.id].filter(Boolean).join(' · '))) },
        { t: 'Telefon', r: (r) => r.phone || '—' },
        { t: 'Ochiq', cls: 'num', k: 'open_count' },
        { t: 'Qarz', cls: 'num', r: (r) => h('b', { style: { color: r.total_debt > 0 ? 'var(--bad)' : '' } }, money(r.total_debt)) },
        { t: 'Oxirgi qarz', r: (r) => dt(r.last_order) },
      ], rows, { empty: 'Mijoz topilmadi', onRow: (r) => go('qarz/client/' + r.id) }));
    } catch (e) { list.innerHTML = ''; list.append(h('div', { class: 'card card-pad' }, e.message)); }
  };
  el.append(h('div', { class: 'toolbar' },
    h('input', { class: 'input', placeholder: 'Qidirish: ism, @username, ID, telefon, kalit so‘z…', oninput: debounce((e) => { q = e.target.value.trim(); load(); }) }),
    h('select', { class: 'input', onchange: (e) => { filter = e.target.value; load(); } }, h('option', { value: 'debt' }, 'Faqat qarzdorlar'), h('option', { value: 'all' }, 'Barcha mijozlar'))), list);
  await load();
});

route('qarz/client/:id', async (el, id) => {
  const d = await get('qarz', 'client', { id });
  const c = d.client;
  const act = (a, body, msg) => async () => { await post('qarz', a, body); ok(msg); reload(); };
  pageHead(el, c.name, [c.username ? '@' + c.username : null, 'ID ' + c.id, c.phone].filter(Boolean).join(' · '),
    h('a', { class: 'btn', href: '#/qarz/clients' }, icon('back', 16), 'Ro‘yxat'),
    h('a', { class: 'btn', href: 'tg://user?id=' + c.id }, 'Telegram'));
  el.append(h('div', { class: 'grid g3 mb' }, stat('Jami berilgan', money(d.summary.given)), stat('To‘langan', money(d.summary.paid)), stat('Qolgan qarz', money(d.summary.debt))));
  el.append(h('div', { class: 'card card-pad mb' }, h('div', { class: 'actions' },
    h('button', { class: 'btn primary', onclick: () => formModal({ title: 'Qarz qo‘shish', fields: [{ name: 'amount', label: 'Summa (so‘m)', type: 'number' }], onSubmit: async (v) => { await post('qarz', 'order_add', { user_id: c.id, amount: v.amount }); ok('Qarz qo‘shildi'); reload(); } }) }, 'Qarz qo‘shish'),
    h('button', { class: 'btn', disabled: d.summary.debt <= 0, onclick: () => formModal({
      title: 'Summa bo‘yicha ayirish', intro: `Joriy qarz: ${money(d.summary.debt)}. Summa eng eski qarzdan boshlab ayiriladi (FIFO).`,
      fields: [{ name: 'amount', label: 'Mijoz bergan summa', type: 'number' }, { name: 'notify', label: 'Mijozga "Siz bergansiz / Qolgan qarz" xabarini yuborish', type: 'checkbox', default: true }],
      onSubmit: async (v) => { const r = await post('qarz', 'reduce', { user_id: c.id, amount: v.amount, notify: v.notify }); ok(`Ayirildi. Qoldi: ${money(r.after)}` + (r.sent === false ? ' (xabar yuborilmadi)' : '')); reload(); },
    }) }, 'Summa ayirish'),
    h('button', { class: 'btn ok', disabled: d.summary.debt <= 0, onclick: async () => { if (await ask('Barcha ochiq qarzlar TO‘LANGAN deb yopilsinmi? (statistikaga kiradi)', { danger: false })) await act('close_all', { user_id: c.id }, 'Hammasi yopildi')(); } }, 'Hammasi to‘landi'),
    h('button', { class: 'btn danger', disabled: d.summary.debt <= 0, onclick: async () => { if (await ask('Barcha ochiq qarzlar statistikaga kiritilmasdan O‘CHIRILSINmi?')) await act('void_all', { user_id: c.id }, 'O‘chirildi')(); } }, 'Hammasini o‘chirish'),
    h('button', { class: 'btn', disabled: d.summary.debt <= 0, onclick: async (e) => { e.target.disabled = true; try { await post('qarz', 'notify', { user_id: c.id }); ok('Eslatma yuborildi'); } catch (er) { fail(er); } e.target.disabled = false; } }, 'Eslatma yuborish'),
    h('button', { class: 'btn', onclick: () => formModal({ title: 'Mijozga xabar', fields: [{ name: 'text', label: 'Matn', type: 'textarea' }], submit: 'Yuborish', onSubmit: async (v) => { await post('qarz', 'send_message', { user_id: c.id, text: v.text }); ok('Yuborildi'); } }) }, 'Xabar yozish'),
    h('button', { class: 'btn', onclick: () => formModal({ title: 'Mijoz ma’lumotlari', values: { alias: c.alias || '', phone: c.phone || '' }, fields: [{ name: 'alias', label: 'Kalit so‘z (alias)', hint: 'Ro‘yxatda shu nom ko‘rinadi' }, { name: 'phone', label: 'Telefon' }], onSubmit: async (v) => { await post('qarz', 'client_update', { id: c.id, ...v }); ok(); reload(); } }) }, 'Tahrirlash'),
    d.undo_id ? h('button', { class: 'btn', onclick: async () => { if (await ask('Oxirgi "summa ayirish" amali bekor qilinsinmi?', { danger: false })) await act('undo_adjustment', { id: d.undo_id }, 'Qaytarildi')(); } }, 'Oxirgi ayirishni qaytarish') : null)));
  el.append(h('h3', null, 'Qarz yozuvlari'), table([
    { t: '#', r: (o) => h('span', { class: 'muted' }, o.id) },
    { t: 'Sana', r: (o) => dt(o.created_at) },
    { t: 'Summa', cls: 'num', r: (o) => o.paid_amount > 0 ? h('div', null, h('b', null, money(o.amount)), h('div', { class: 'small muted' }, `${money(o.amount + o.paid_amount)} dan ${money(o.paid_amount)} to‘langan`)) : h('b', null, money(o.amount)) },
    { t: 'Holat', r: (o) => badge(...ORDER_STATUS[o.status]) },
    { t: 'Yopilgan', r: (o) => dt(o.closed_at) },
    { t: 'Manba', r: (o) => h('span', { class: 'small muted' }, o.sticker_id ? 'stiker' : (Number(o.chek_message_id) ? 'matn/chek' : 'panel')) },
    { t: '', cls: 'act', r: (o) => o.status === 'open' ? [
      btn(icon('edit', 16), () => formModal({ title: 'Summani o‘zgartirish', values: { amount: o.amount }, fields: [{ name: 'amount', label: 'Qolgan summa', type: 'number' }], onSubmit: async (v) => { await post('qarz', 'order_edit', { id: o.id, amount: v.amount }); ok(); reload(); } })),
      btn('To‘landi', act('order_close', { id: o.id }, 'Yopildi'), 'ok'),
      btn(icon('trash', 16), async () => { if (await ask('Bu qarz statistikasiz o‘chirilsinmi?')) await act('order_void', { id: o.id }, 'O‘chirildi')(); }, 'danger'),
    ] : btn('Qayta ochish', async () => { if (await ask('Yozuv yana OCHIQ qarzga aylantirilsinmi?', { danger: false })) await act('order_reopen', { id: o.id }, 'Qayta ochildi')(); }) },
  ], d.orders, { empty: 'Qarz yozuvlari yo‘q' }));
  if (d.adjustments.length) {
    el.append(h('h3', { class: 'mt' }, 'Ayirishlar tarixi'), table([
      { t: 'Sana', r: (a) => dt(a.created_at) }, { t: 'Summa', cls: 'num', r: (a) => money(a.amount) }, { t: 'Holat', r: (a) => Number(a.undone) ? badge('Qaytarilgan') : badge('Amalda', 'ok') },
    ], d.adjustments));
  }
});

route('qarz/payments', async (el, st = 'pending') => {
  const rows = await get('qarz', 'payments', { status: st });
  pageHead(el, 'To‘lov cheklari', 'Mijozlar Telegram orqali yuborgan cheklar. Tasdiqlansa mijozning BARCHA ochiq qarzlari yopiladi.');
  el.append(tabs([['pending', 'Kutilmoqda'], ['confirmed', 'Tasdiqlangan'], ['cancelled', 'Bekor qilingan']], st, (k) => go('qarz/payments/' + k)));
  if (!rows.length) { el.append(h('div', { class: 'card empty' }, 'Cheklar yo‘q')); return; }
  el.append(h('div', { class: 'grid g2' }, rows.map((p) => h('div', { class: 'card card-pad photo-card' },
    p.photo_file_id ? h('img', { src: photoUrl('qarz', p.photo_file_id), loading: 'lazy', alt: 'chek', onclick: (e) => window.open(e.target.src, '_blank') }) : h('div', { class: 'thumb lg' }),
    h('div', { style: { flex: 1 } },
      h('b', null, p.name), h('div', { class: 'small muted' }, 'ID ', tgUser(p.user_id), ' · ', dt(p.created_at)),
      h('div', { class: 'mt' }, 'Joriy qarz: ', h('b', null, money(p.debt))),
      h('div', { class: 'mt' }, badge({ pending: 'Kutilmoqda', confirmed: 'Tasdiqlangan', cancelled: 'Bekor qilingan' }[p.status], { pending: 'warn', confirmed: 'ok', cancelled: 'bad' }[p.status])),
      p.status === 'pending' ? h('div', { class: 'actions mt' },
        btn('Tasdiqlash', async () => { if (!(await ask(`${p.name}ning barcha ochiq qarzlari (${money(p.debt)}) yopilsinmi?`, { danger: false }))) return; const r = await post('qarz', 'payment_confirm', { id: p.id }); ok(`${r.closed} ta qarz yopildi` + (r.sent ? '' : ' (mijozga xabar yuborilmadi)')); refreshBadges(); reload(); }, 'ok'),
        btn('Bekor qilish', async () => { if (!(await ask('Chek bekor qilinsinmi? Qarz o‘zgarmaydi.'))) return; await post('qarz', 'payment_cancel', { id: p.id }); ok('Bekor qilindi'); refreshBadges(); reload(); }, 'danger'),
        h('a', { class: 'btn sm', href: '#/qarz/client/' + p.user_id }, 'Mijoz')) : h('div', { class: 'actions mt' }, h('a', { class: 'btn sm', href: '#/qarz/client/' + p.user_id }, 'Mijoz')))))));
});
route('qarz/payments/:st', (el, st) => ROUTE_FN['qarz/payments'](el, st));

route('qarz/stats', async (el) => {
  const now = new Date();
  const iso = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
  const from = h('input', { class: 'input', type: 'date', value: iso(new Date(now.getFullYear(), now.getMonth(), 1)), style: { width: 'auto' } });
  const to = h('input', { class: 'input', type: 'date', value: iso(now), style: { width: 'auto' } });
  const out = h('div');
  const load = async () => {
    out.innerHTML = ''; out.append(spinner());
    try {
      const s = await get('qarz', 'stats', { from: from.value, to: to.value });
      out.innerHTML = '';
      const t = s.totals;
      out.append(h('div', { class: 'grid g4 mb' },
        stat('Berilgan qarzlar', money(t.given), `${t.c} ta yozuv`), stat('To‘langan', money(t.paid), `${t.closed_c} ta yopilgan`),
        stat('Hali ochiq', money(t.open_sum), `${t.open_c} ta`), stat('To‘lov foizi', t.given > 0 ? Math.round((t.paid / t.given) * 100) + '%' : '—')));
      if (s.daily.length) {
        const max = Math.max(...s.daily.map((x) => Number(x.s)), 1);
        out.append(h('div', { class: 'card card-pad mb' }, h('h3', null, 'Kunlar bo‘yicha berilgan qarz'),
          h('div', { class: 'bars' }, s.daily.map((x) => h('div', { class: 'bar', style: { height: Math.max(2, (x.s / max) * 100) + '%' }, 'data-tip': `${x.d}: ${money(x.s)} (${x.c} ta)` }))),
          h('div', { class: 'bars-labels' }, s.daily.map((x) => h('span', null, x.d.slice(8))))));
      }
      out.append(h('div', { class: 'grid g2' },
        h('div', null, h('h3', null, 'Summalar bo‘yicha taqsimot'), table([
          { t: 'Summa', r: (r) => h('b', null, money(r.amount)) }, { t: 'Jami', cls: 'num', r: (r) => r.total_c ?? r.c },
          { t: 'To‘langan', cls: 'num', r: (r) => r.paid_c ?? '—' }, { t: 'Ochiq', cls: 'num', r: (r) => r.unpaid_c ?? '—' },
        ], s.breakdown)),
        h('div', null, h('h3', null, 'Eng katta qarzdorlar (hozir)'), table([{ t: 'Mijoz', k: 'name' }, { t: 'Qarz', cls: 'num', r: (r) => money(r.debt) }], s.top, { onRow: (r) => go('qarz/client/' + r.id) }))));
    } catch (e) { out.innerHTML = ''; fail(e); }
  };
  const quick = (label, f, t2 = now) => h('button', { class: 'btn sm', onclick: () => { from.value = f ? iso(f) : ''; to.value = iso(t2); load(); } }, label);
  const mon = new Date(now); mon.setDate(now.getDate() - ((now.getDay() + 6) % 7));
  pageHead(el, 'Qarz statistikasi', 'Statistikasiz o‘chirilgan (voided) yozuvlar hisobga olinmaydi');
  el.append(h('div', { class: 'toolbar' }, from, '—', to, h('button', { class: 'btn primary', onclick: load }, 'Ko‘rsatish'),
    quick('Bugun', now), quick('Shu hafta', mon), quick('Shu oy', new Date(now.getFullYear(), now.getMonth(), 1)), quick('Shu yil', new Date(now.getFullYear(), 0, 1)), quick('Hammasi', null)), out);
  await load();
});

route('qarz/templates', async (el) => {
  const [stickers, templates] = await Promise.all([get('qarz', 'stickers'), get('qarz', 'templates').catch((e) => { fail(e); return []; })]);
  const tplForm = (t = {}) => formModal({
    title: t.id ? 'Matn shablonini tahrirlash' : 'Yangi matn shabloni', values: { type: 'debt', ...t },
    intro: 'Business chatda xabarga reply qilib shu iborani yozsangiz, summa avtomatik qo‘llanadi. Summa har safar o‘zgarsa, iboraga /summa yozing (masalan: "/summa som tolov qabul qilib qoyasiz").',
    fields: [
      { name: 'type', label: 'Turi', type: 'select', options: [['debt', 'Qarz qo‘shish'], ['payment', 'To‘lov']] },
      { name: 'amount', label: 'Summa (so‘m)', type: 'number', hint: '/summa bo‘lsa bo‘sh qoldiring' },
      { name: 'phrase', label: 'Ibora', full: true },
    ],
    onSubmit: async (v) => { await post('qarz', 'template_save', { id: t.id, ...v }); ok(); reload(); },
  });
  pageHead(el, 'Stikerlar va matn shablonlari', 'Stikerlar botning o‘zida (stiker yuborib) qo‘shiladi; bu yerda summasini o‘zgartirish yoki o‘chirish mumkin.');
  el.append(h('h3', null, 'Stikerlar'), table([
    { t: '', r: (s) => s.file_id ? h('img', { class: 'thumb', src: photoUrl('qarz', s.file_id), loading: 'lazy', onerror: (e) => { e.target.style.visibility = 'hidden'; } }) : null },
    { t: 'Turi', r: (s) => s.type === 'debt' ? badge('Qarz', 'warn') : badge('To‘lov', 'ok') },
    { t: 'Summa', cls: 'num', r: (s) => s.amount !== null ? money(s.amount) : '—' }, { t: 'Izoh', r: (s) => s.title || '—' }, { t: 'Qo‘shilgan', r: (s) => dt(s.created_at) },
    { t: '', cls: 'act', r: (s) => [
      btn(icon('edit', 16), () => formModal({ title: 'Stiker', values: { amount: s.amount ?? '', title: s.title ?? '' }, fields: [...(s.type === 'debt' ? [{ name: 'amount', label: 'Summa', type: 'number' }] : []), { name: 'title', label: 'Izoh' }], onSubmit: async (v) => { await post('qarz', 'sticker_update', { id: s.id, ...v }); ok(); reload(); } })),
      btn(icon('trash', 16), async () => { if (await ask('Stiker o‘chirilsinmi?')) { await post('qarz', 'sticker_delete', { id: s.id }); ok('O‘chirildi'); reload(); } }, 'danger'),
    ] },
  ], stickers, { empty: 'Stikerlar yo‘q — botga admin sifatida "Stiker qo‘shish" orqali qo‘shing' }));
  el.append(h('div', { class: 'page-head mt' }, h('h3', { style: { margin: 0 } }, 'Matn shablonlari'), h('button', { class: 'btn primary', onclick: () => tplForm() }, '+ Shablon')), table([
    { t: 'Turi', r: (s) => s.type === 'debt' ? badge('Qarz', 'warn') : badge('To‘lov', 'ok') }, { t: 'Ibora', r: (s) => h('code', null, s.phrase) },
    { t: 'Summa', cls: 'num', r: (s) => s.amount !== null ? money(s.amount) : badge('/summa — dinamik', 'info') },
    { t: '', cls: 'act', r: (s) => [btn(icon('edit', 16), () => tplForm(s)), btn(icon('trash', 16), async () => { if (await ask('Shablon o‘chirilsinmi?')) { await post('qarz', 'template_delete', { id: s.id }); ok('O‘chirildi'); reload(); } }, 'danger')] },
  ], templates, { empty: 'Shablonlar yo‘q' }));
});

route('qarz/settings', async (el) => {
  const s = await get('qarz', 'settings');
  const card = h('input', { class: 'input', value: s.card_number });
  const owner = h('input', { class: 'input', value: s.card_owner });
  const logBox = h('div', { class: 'logbox' }, 'Yuklanmoqda…');
  const loadLog = async () => { const r = await get('qarz', 'logs'); logBox.textContent = r.text || 'Log bo‘sh'; logBox.scrollTop = logBox.scrollHeight; };
  pageHead(el, 'Qarz bot sozlamalari');
  el.append(h('div', { class: 'grid g2' },
    h('div', { class: 'card card-pad' }, h('h3', null, 'To‘lov kartasi'), h('p', { class: 'muted small' }, 'Qarz eslatmalarida mijozga shu karta ko‘rsatiladi.'),
      h('div', { class: 'field mb' }, h('label', null, 'Karta raqami'), card), h('div', { class: 'field mb' }, h('label', null, 'Karta egasi'), owner),
      btn('Saqlash', async () => { await post('qarz', 'settings', { card_number: card.value, card_owner: owner.value }); ok(); }, 'primary')),
    h('div', { class: 'card card-pad' }, h('h3', null, 'Bot holati'), h('div', { class: 'kv-table' },
      'Bot', s.bot_username ? h('a', { href: 'https://t.me/' + s.bot_username, target: '_blank' }, '@' + s.bot_username) : badge('Javob bermadi', 'bad'),
      'Admin ID', h('span', { class: 'mono' }, s.admin_id),
      'Webhook', s.webhook_url ? h('span', { class: 'small mono' }, s.webhook_url) : badge('O‘rnatilmagan', 'bad'),
      'Navbatdagi yangilanishlar', String(s.webhook_pending ?? '—'),
      'Oxirgi xato', s.webhook_error ? h('span', { style: { color: 'var(--bad)' } }, s.webhook_error) : '—',
      'Business ulanish', s.business_connected ? badge('Bor', 'ok') : badge('Yo‘q', 'warn')))));
  el.append(h('div', { class: 'page-head mt' }, h('h3', { style: { margin: 0 } }, 'Xatolar logi (Qarz/logs/error.log)'),
    h('div', { class: 'actions' }, btn(icon('refresh', 16), loadLog), btn('Tozalash', async () => { if (await ask('Log fayli tozalansinmi?')) { await post('qarz', 'logs_clear'); loadLog(); } }, 'danger'))), logBox);
  loadLog().catch(fail);
});

/* =====================================================================
 *  HERBALIFE KALKULATOR
 * ===================================================================== */
const HL_CATS = [['mahsulotlar', 'Mahsulotlar'], ['kosmetika', 'Kosmetika'], ['boshqa', 'Boshqa']];
let HL_SITE = null;
async function hlSite() {
  if (HL_SITE === null) { try { HL_SITE = (await get('herbalife', 'settings')).site_url || ''; } catch { HL_SITE = ''; } }
  return HL_SITE;
}
const hlImg = (src) => !src ? '' : /^https?:\/\//.test(src) ? src : (src.startsWith('/') && HL_SITE ? HL_SITE + src : '');

route('hl/products', async (el, cat = 'all') => {
  await hlSite();
  const rows = await get('herbalife', 'products');
  let q = '';
  const form = (p = {}) => formModal({
    title: p.id ? 'Mahsulotni tahrirlash' : 'Yangi mahsulot', wide: true,
    values: { category: cat !== 'all' ? cat : 'mahsulotlar', isActive: true, ...p },
    fields: [
      { name: 'name', label: 'Nomi', full: true },
      { name: 'category', label: 'Bo‘lim', type: 'select', options: HL_CATS },
      { name: 'vp', label: 'VP (ball)', type: 'number' },
      { name: 'recommendedPrice', label: 'Tavsiya etilgan narx (0%)', type: 'number' },
      { name: 'price25', label: '25% chegirma narxi', type: 'number', hint: 'Bo‘sh — tavsiya narx' },
      { name: 'price35', label: '35% chegirma narxi', type: 'number' },
      { name: 'price42', label: '42% chegirma narxi', type: 'number' },
      { name: 'price50', label: '50% chegirma narxi', type: 'number' },
      { name: 'sortOrder', label: 'Tartib raqami', type: 'number', hint: 'Kichigi birinchi chiqadi' },
      { name: 'image', label: 'Rasm', full: true, hint: '/images/assets/... (kalkulator saytidagi) yoki to‘liq https:// havola' },
      { name: 'likes', label: 'Like', type: 'number' },
      { name: 'unlikes', label: 'Unlike', type: 'number' },
      { name: 'isActive', label: 'Kalkulatorda ko‘rinsin', type: 'checkbox' },
    ],
    onSubmit: async (v) => { await post('herbalife', 'product_save', { id: p.id, ...v }); ok(); reload(); },
  });
  const bulk = () => formModal({
    title: 'Narxlarni foizga o‘zgartirish',
    intro: 'Barcha narx ustunlari (tavsiya, 25/35/42/50%) bir vaqtda o‘zgaradi. Masalan, kurs oshganda +5 kiriting.',
    fields: [
      { name: 'percent', label: 'Foiz (+ yoki −)', type: 'number', placeholder: '5' },
      { name: 'category', label: 'Bo‘lim', type: 'select', options: [['', 'Hammasi'], ...HL_CATS] },
      { name: 'round', label: 'Yaxlitlash', type: 'select', options: [['1', '1 so‘mgacha'], ['100', '100 so‘mgacha'], ['1000', '1000 so‘mgacha']] },
    ],
    submit: 'Qo‘llash',
    onSubmit: async (v) => {
      if (!(await ask(`Narxlar ${v.percent}% ga o‘zgartirilsinmi?`, { danger: false }))) throw new Error('Bekor qilindi');
      const r = await post('herbalife', 'bulk_price', v); ok(`${r.updated} ta mahsulot yangilandi`); reload();
    },
  });
  const seed = async () => {
    const replace = rows.length > 0;
    if (!(await ask(replace ? 'DIQQAT: hozirgi barcha mahsulot va yangiliklar o‘chirilib, kalkulatordagi standart ro‘yxat bilan ALMASHTIRILADI.' : 'Kalkulatordagi standart mahsulotlar (35 ta) va yangiliklar import qilinsinmi?', { danger: replace, okText: 'Import qilish' }))) return;
    const r = await post('herbalife', 'seed', { replace }); ok(`${r.products} ta mahsulot, ${r.news} ta yangilik import qilindi`); reload();
  };
  const list = h('div');
  const draw = () => {
    const ql = q.toLowerCase();
    const f = rows.filter((p) => (cat === 'all' || p.category === cat) && (!ql || p.name.toLowerCase().includes(ql)));
    list.innerHTML = '';
    list.append(table([
      { t: '', r: (p) => hlImg(p.image) ? h('img', { class: 'thumb', src: hlImg(p.image), loading: 'lazy', onerror: (e) => { e.target.replaceWith(h('div', { class: 'thumb' })); } }) : h('div', { class: 'thumb' }) },
      { t: 'Nomi', r: (p) => h('div', null, h('b', null, p.name), h('div', { class: 'small muted' }, HL_CATS.find((c) => c[0] === p.category)?.[1], ' · #', p.sortOrder)) },
      { t: 'VP', cls: 'num', r: (p) => num(p.vp) },
      { t: 'Tavsiya', cls: 'num', r: (p) => num(p.recommendedPrice) },
      { t: '25%', cls: 'num', r: (p) => num(p.price25) }, { t: '35%', cls: 'num', r: (p) => num(p.price35) },
      { t: '42%', cls: 'num', r: (p) => num(p.price42) }, { t: '50%', cls: 'num', r: (p) => num(p.price50) },
      { t: 'Holat', r: (p) => h('button', { class: 'btn sm ' + (p.isActive ? 'ok' : ''), onclick: async () => { await post('herbalife', 'product_toggle', { id: p.id }); reload(); } }, p.isActive ? 'Ko‘rinadi' : 'Yashirin') },
      { t: '', cls: 'act', r: (p) => [btn(icon('edit', 16), () => form(p)), btn(icon('trash', 16), async () => { if (await ask(`"${p.name}" o‘chirilsinmi?`)) { await post('herbalife', 'product_delete', { id: p.id }); ok('O‘chirildi'); reload(); } }, 'danger')] },
    ], f, { empty: 'Mahsulot yo‘q' }));
  };
  pageHead(el, 'Herbalife — mahsulotlar va narxlar', 'O‘zgarishlar kalkulator saytida ~1 daqiqada ko‘rinadi',
    h('button', { class: 'btn', onclick: seed }, rows.length ? 'Standart ro‘yxatni qayta import' : 'Standart ro‘yxatni import qilish'),
    h('button', { class: 'btn', onclick: bulk, disabled: !rows.length }, 'Narxlarni o‘zgartirish'),
    h('button', { class: 'btn primary', onclick: () => form() }, '+ Mahsulot'));
  if (!rows.length) el.append(h('div', { class: 'card card-pad mb' }, badge('Bo‘sh', 'warn'), ' Baza hali bo‘sh. "Standart ro‘yxatni import qilish" tugmasini bosing — kalkulatordagi hozirgi 35 ta mahsulot va yangiliklar bazaga yoziladi. Bo‘sh bo‘lsa ham kalkulator eski (ichki) ro‘yxat bilan ishlayveradi.'));
  if (!HL_SITE) el.append(h('div', { class: 'card card-pad mb small' }, 'Rasmlarni ko‘rish uchun ', h('a', { href: '#/hl/settings' }, 'Sozlamalar'), 'da kalkulator sayti manzilini kiriting.'));
  el.append(tabs([['all', `Hammasi (${rows.length})`], ...HL_CATS.map(([k, l]) => [k, `${l} (${rows.filter((r) => r.category === k).length})`])], cat, (k) => go('hl/products/' + k)),
    h('div', { class: 'toolbar' }, h('input', { class: 'input', placeholder: 'Qidirish…', oninput: debounce((e) => { q = e.target.value; draw(); }, 150) })), list);
  draw();
});
route('hl/products/:cat', (el, c) => ROUTE_FN['hl/products'](el, c));

route('hl/news', async (el) => {
  const rows = await get('herbalife', 'news');
  const form = (n = {}) => formModal({
    title: n.id ? 'Yangilikni tahrirlash' : 'Yangi yangilik', wide: true, values: { isActive: true, ...n },
    fields: [
      { name: 'title', label: 'Sarlavha', full: true },
      { name: 'date', label: 'Sana (matn)', placeholder: '5-Iyun, 2026' },
      { name: 'category', label: 'Kategoriya', placeholder: 'Yangiliklar' },
      { name: 'image', label: 'Rasm', hint: 'Belgi yoki https:// rasm havolasi' },
      { name: 'sortOrder', label: 'Tartib (kichigi birinchi)', type: 'number' },
      { name: 'description', label: 'Qisqa tavsif', type: 'textarea', rows: 3 },
      { name: 'content', label: 'To‘liq matn', type: 'textarea', rows: 10 },
      { name: 'slug', label: 'Slug (URL)', hint: 'Bo‘sh — avtomatik', full: true },
      { name: 'isActive', label: 'Saytda ko‘rinsin', type: 'checkbox' },
    ],
    onSubmit: async (v) => { await post('herbalife', 'news_save', { id: n.id, ...v }); ok(); reload(); },
  });
  pageHead(el, 'Herbalife — yangiliklar', 'Kalkulatordagi "Yangiliklar" sahifasi. Birinchi (tartibi eng kichik) yangilik katta qilib ko‘rsatiladi.', h('button', { class: 'btn primary', onclick: () => form() }, '+ Yangilik'));
  el.append(table([
    { t: '#', k: 'sortOrder' }, { t: '', r: (n) => /^https?:/.test(n.image) ? h('img', { class: 'thumb', src: n.image }) : '' },
    { t: 'Sarlavha', r: (n) => h('div', null, h('b', null, n.title), h('div', { class: 'small muted' }, (n.description || '').slice(0, 110))) },
    { t: 'Kategoriya', k: 'category' }, { t: 'Sana', k: 'date' },
    { t: 'Holat', r: (n) => n.isActive ? badge('Ko‘rinadi', 'ok') : badge('Yashirin') },
    { t: '', cls: 'act', r: (n) => [btn(icon('edit', 16), () => form(n)), btn(icon('trash', 16), async () => { if (await ask('Yangilik o‘chirilsinmi?')) { await post('herbalife', 'news_delete', { id: n.id }); ok('O‘chirildi'); reload(); } }, 'danger')] },
  ], rows, { empty: 'Yangiliklar yo‘q (Mahsulotlar sahifasidagi import tugmasi yangiliklarni ham qo‘shadi)' }));
});

route('hl/settings', async (el) => {
  const s = await get('herbalife', 'settings');
  const site = h('input', { class: 'input', value: s.site_url, placeholder: 'https://herbalife-kalkulator.vercel.app' });
  const apiBase = new URL('../../Herbalife/api/', new URL(CFG.api.replace(/\/?$/, '/'), location.href)).href;
  pageHead(el, 'Herbalife kalkulator sozlamalari');
  el.append(h('div', { class: 'grid g2' },
    h('div', { class: 'card card-pad' }, h('h3', null, 'Kalkulator sayti'),
      h('div', { class: 'field mb' }, h('label', null, 'Sayt manzili (Vercel)'), site, h('div', { class: 'hint' }, 'Panelda mahsulot rasmlarini ko‘rsatish uchun kerak.')),
      h('div', { class: 'actions' }, btn('Saqlash', async () => { await post('herbalife', 'settings', { site_url: site.value.trim() }); HL_SITE = null; ok(); }, 'primary'),
        s.site_url ? h('a', { class: 'btn sm', href: s.site_url, target: '_blank' }, 'Saytni ochish') : null)),
    h('div', { class: 'card card-pad' }, h('h3', null, 'Ommaviy API (kalkulator shu yerdan o‘qiydi)'),
      h('div', { class: 'kv-table small' },
        'Mahsulotlar', h('a', { href: apiBase + 'products.php', target: '_blank', class: 'mono' }, apiBase + 'products.php'),
        'Yangiliklar', h('a', { href: apiBase + 'news.php', target: '_blank', class: 'mono' }, apiBase + 'news.php')),
      h('p', { class: 'small muted' }, 'Vercel → Project → Settings → Environment Variables: ', h('code', null, 'NEXT_PUBLIC_HERBALIFE_API = ' + apiBase.replace(/\/$/, '')), '. Kiritilmasa ham shu manzil ishlatiladi.'))));
});

/* =====================================================================
 *  TIZIM
 * ===================================================================== */
route('system', async (el) => {
  const s = await get('system', 'health');
  const block = (title, d, extra) => h('div', { class: 'card card-pad' },
    h('div', { class: 'row-head' }, h('h3', null, title), d.ok ? badge('OK', 'ok') : badge('Xato', 'bad')),
    d.ok ? h('div', { class: 'kv-table small' }, Object.entries(extra(d)).flatMap(([k, v]) => [h('span', null, k), h('span', null, v)])) : h('p', { class: 'small', style: { color: 'var(--bad)' } }, d.error));
  const tbl = (t) => Object.entries(t || {}).map(([k, v]) => `${k}: ${v}`).join(' · ');
  pageHead(el, 'Tizim holati', `PHP ${s.php} · cURL ${s.curl ? 'bor' : 'YO‘Q'} · ${s.time}`, h('button', { class: 'btn icon-only', onclick: reload, title: 'Tekshirish' }, icon('refresh')));
  el.append(h('div', { class: 'grid g3' },
    block('PW Ombor', s.pwombor, (d) => ({ 'Config': d.path, 'Jadvallar': tbl(d.tables), 'Baza tuzilishi': d.missing?.length ? h('span', null, badge('Yangilash kerak: ' + d.missing.join(', '), 'warn'), ' ', btn('Yangilash', async () => { const r = await post('system', 'migrate'); ok('Qo‘shildi: ' + (r.added.join(', ') || '—')); reload(); }, 'primary')) : badge('To‘liq', 'ok') })),
    block('Qarz bot', s.qarz, (d) => ({ 'Papka': d.path, 'Bot token': d.token ? 'bor' : 'YO‘Q', 'Jadvallar': tbl(d.tables) })),
    block('Herbalife', s.herbalife, (d) => ({ 'Baza': d.database, 'Mahsulotlar': d.products, 'Yangiliklar': d.news }))));
});

route('account', async (el) => {
  pageHead(el, 'Hisob', `Siz: ${USER?.username || ''}. Parol PW Ombor bilan umumiy.`);
  el.append(h('div', { class: 'card list-card' },
    h('button', { class: 'list-item', onclick: () => formModal({
      title: 'Parolni o‘zgartirish',
      fields: [{ name: 'old_password', label: 'Joriy parol', type: 'password', full: true }, { name: 'new_password', label: 'Yangi parol (kamida 6 belgi)', type: 'password', full: true }, { name: 'confirm', label: 'Yangi parolni takrorlang', type: 'password', full: true }],
      onSubmit: async (v) => { if (v.new_password !== v.confirm) throw new Error('Parollar mos emas'); await post('auth', 'change_password', v); ok('Parol o‘zgartirildi. Boshqa qurilmalardagi sessiyalar yopildi.'); },
    }) }, icon('user'), h('span', null, 'Parolni o‘zgartirish')),
    h('a', { class: 'list-item', href: '#/system' }, icon('grid'), h('span', null, 'Tizim holati')),
    h('button', { class: 'list-item danger', onclick: () => logout() }, icon('logout'), h('span', null, 'Chiqish'))));
});

/* =====================================================================
 *  Ishga tushirish
 * ===================================================================== */
window.addEventListener('hashchange', render);
window.addEventListener('unhandledrejection', (e) => { fail(e.reason || 'Xatolik'); });
(async () => {
  if (TOKEN) {
    try { USER = await get('auth', 'me'); localStorage.setItem('pwadmin_user', JSON.stringify(USER)); }
    catch { /* 401 bo'lsa logout() o'zi login sahifasini ochadi */ }
  }
  render();
  refreshBadges();
  setInterval(refreshBadges, 60000);
})();
