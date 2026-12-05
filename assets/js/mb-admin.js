(function () {
  'use strict';
  var D = window.mbData;
  var root = document.getElementById('mb-app');
  if (!D || !root) return;
  D.menus = window.mbMenus || D.menus || {};

  var values = D.values;
  var feats = D.features.filter(function (f) { return !f.hidden; });
  var allFeats = D.features;
  var byId = {};
  allFeats.forEach(function (f) { byId[f.id] = f; });
  var route = 'overview';
  var query = '';
  var ddOpen = {};
  var stepTimers = {};
  var I18N = D.i18n || {};
  function T(s) { return I18N[s] || s; }
  function featureOf(id) {
    if (byId[id]) return byId[id];
    var r = null;
    allFeats.forEach(function (f) { (f.fields || []).forEach(function (fl) { if (fl.id === id) r = f; }); });
    return r;
  }

  var layer = document.createElement('div');
  layer.className = 'mb-layer';
  var tipbox = document.createElement('div');
  tipbox.className = 'mb-tipbox';
  tipbox.setAttribute('role', 'tooltip');
  tipbox.hidden = true;
  layer.appendChild(tipbox);

  /* ───── ابزارها ───── */
  var ICONS = {
    grid: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    message: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    layout: '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
    edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
    cart: '<circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M2 3h3l2.7 12.4a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.6L21 7H6"/>',
    puzzle: '<path d="M10 3h4v3a2 2 0 1 0 4 0V3h3v7h-3a2 2 0 1 0 0 4h3v7H3V3z"/>',
    sparkles: '<path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
    trash: '<path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/>',
    shield: '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
    globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
    menu: '<path d="M4 6h16M4 12h16M4 18h10"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
    sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
    moon: '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
    alert: '<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/>',
    reset: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
    wand: '<path d="M15 4l5 5L9 20l-5-5z"/><path d="M13 6l5 5"/>',
    chevron: '<path d="M6 9l6 6 6-6"/>',
    star: '<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.2 6.4 20.2l1.1-6.2L3 9.6l6.2-.9z"/>',
    download: '<path d="M12 3v12M7 11l5 5 5-5M4 21h16"/>',
    upload: '<path d="M12 21V9M7 13l5-5 5 5M4 3h16"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    cloud: '<path d="M20 16.5A4.5 4.5 0 0 0 17.5 8h-1.3A6 6 0 1 0 4 14.9"/><path d="M12 12v9M8 17l4 4 4-4"/>',
    image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.5"/><path d="M21 16l-5-5-8 8"/>',
    x: '<path d="M6 6l12 12M18 6L6 18"/>',
    chart: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    chat: '<path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9 9 0 0 1-3.6-.8L3 21l1.9-5.1A8.4 8.4 0 1 1 21 11.5z"/>',
    coffee: '<path d="M17 8h1a4 4 0 1 1 0 8h-1"/><path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4z"/><path d="M6 2v2M10 2v2M14 2v2"/>',
    history: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 3"/>',
    copy: '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
    grip: '<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>',
    power: '<path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><path d="M12 2v10"/>',
    heart: '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/>',
    shieldlogo: '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>'
  };
  function icon(n) { return '<svg viewBox="0 0 24 24" aria-hidden="true">' + (ICONS[n] || '') + '</svg>'; }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function fa(n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); }
  function isOn(f) {
    var v = values[f.id];
    if (f.type === 'select') return v !== f['default'];
    if (f.type === 'checks' || f.type === 'tree') return Array.isArray(v) && v.length > 0;
    if (f.type === 'text' || f.type === 'textarea') return String(v || '') !== '';
    if (f.type === 'learned' || f.type === 'palettes') return false;
    return String(v) === '1';
  }
  function isDisabled(f) {
    if (f.available === false) return true;
    if (f.disabled_when && String(values[f.disabled_when]) === '1') return true;
    return false;
  }
  function hasFields(f) { return (f.fields && f.fields.length) || ['checks', 'textarea', 'tree', 'learned', 'palettes', 'text'].indexOf(f.type) > -1; }
  function isWide(f) { return f.type === 'tree' || f.type === 'palettes' || f.type === 'checks' || f.type === 'textarea' || f.type === 'learned' || !!f.wide; }
  function catOf(id) { var found = null; D.groups.forEach(function (g) { g.items.forEach(function (c) { if (c.id === id) found = c; }); }); return found; }
  var SYN = [
    ['رنگ', 'color', 'colour', 'colors', 'scheme'], ['فونت', 'font', 'fonts'], ['دیدگاه', 'کامنت', 'comment', 'comments'], ['ایموجی', 'emoji'],
    ['فید', 'feed', 'rss'], ['ورود', 'login', 'signin'], ['امنیت', 'security', 'secure'], ['فایروال', 'firewall'], ['ووکامرس', 'woocommerce', 'woo'],
    ['المنتور', 'elementor'], ['منو', 'menu', 'menus'], ['ابزارک', 'ویجت', 'widget', 'widgets'], ['بروزرسانی', 'بهروزرسانی', 'update', 'updates', 'upgrade'],
    ['هوش مصنوعی', 'ai', 'artificial'], ['سرعت', 'کارایی', 'speed', 'performance'], ['اسکریپت', 'script', 'javascript'], ['استایل', 'style', 'css'],
    ['اعلان', 'notice', 'notification'], ['دامنه', 'domain', 'host'], ['گوتنبرگ', 'بلوک', 'gutenberg', 'block'], ['پیشخوان', 'dashboard', 'admin'],
    ['نوار', 'bar', 'toolbar'], ['رمز', 'گذرواژه', 'password'], ['تصویر', 'رسانه', 'image', 'media'], ['ایمیل', 'email', 'mail'], ['کاربر', 'user', 'users'],
    ['خطا', 'error'], ['لوگو', 'logo'], ['جستجو', 'search']
  ];
  function norm(s) { return String(s).toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[\u200c\u200f]/g, ''); }
  function matcher(q) {
    var groups = norm(q).split(/\s+/).filter(Boolean).map(function (w) {
      var g = null;
      SYN.forEach(function (grp) { if (g) return; var hit = grp.some(function (x) { x = norm(x); return x === w || (x.length > 2 && w.length > 2 && (x.indexOf(w) > -1 || w.indexOf(x) > -1)); }); if (hit) g = grp.map(norm); });
      return g || [w];
    });
    return function (f) {
      if (f.cat === 'menus') return false;
      var hay = norm(f.title + ' ' + f.tip + ' ' + (f.kw || '') + ' ' + f.id.replace(/_/g, ' '));
      return groups.every(function (g) { return g.some(function (t) { return hay.indexOf(t) > -1; }); });
    };
  }
  function menuKeysPresent() {
    var present = {};
    (D.menus.menus || []).forEach(function (m) { present[m.key] = 1; (m.children || []).forEach(function (c) { present[c.key] = 1; }); });
    (D.menus.bar || []).forEach(function (m) { present[m.key] = 1; });
    return present;
  }
  function activeIn(cat) {
    if (cat === 'menus') {
      var present = menuKeysPresent(), n = 0;
      ['menus_hide', 'menus_bar'].forEach(function (id) { (values[id] || []).forEach(function (k) { if (present[k]) n++; }); });
      return n;
    }
    return feats.filter(function (f) { return f.cat === cat && isOn(f); }).length;
  }
  function totalIn(cat) {
    if (cat === 'menus') return (D.menus.menus || []).length + (D.menus.bar || []).length;
    return feats.filter(function (f) { return f.cat === cat; }).length;
  }
  function findDef(id) { var r = null; allFeats.forEach(function (x) { if (x.id === id) r = x; (x.fields || []).forEach(function (fl) { if (fl.id === id) r = fl; }); }); return r; }

  /* ───── ارتباط با سرور (صف ذخیره‌سازی) ───── */
  function post(action, extra) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('nonce', D.nonce);
    Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
    return fetch(D.ajax, { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (!j || !j.success) throw new Error((j && j.data && j.data.message) || 'fail'); return j.data; });
  }
  var saveQueue = [], saving = false;
  function enqueueSave(id, val, prev) {
    saveQueue.push({ id: id, val: val, prev: prev });
    processQueue();
  }
  function processQueue() {
    if (saving || !saveQueue.length) return;
    saving = true;
    var item = saveQueue.shift();
    var v = item.val;
    post('mb_save', { key: item.id, value: (Array.isArray(v) || (v && typeof v === 'object')) ? JSON.stringify(v) : v })
      .then(function () { /* حالت خوش‌بینانه حفظ می‌شود */ })
      .catch(function () {
        values[item.id] = item.prev;
        refreshRow(item.id);
        toast(T('ذخیره نشد. دوباره تلاش کنید.'), true);
      })
      .then(function () { saving = false; processQueue(); });
  }
  var toastTimer;
  function toast(msg, err) {
    var old = layer.querySelector('.mb-toast');
    if (old) old.remove();
    var t = document.createElement('div');
    t.className = 'mb-toast' + (err ? ' err' : '');
    t.setAttribute('role', 'status');
    t.textContent = msg;
    layer.appendChild(t);
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.remove(); }, 2600);
  }
  /* ───── پنجره‌ها ───── */
  function confirmBox(title, lines, okText, onOk, danger) {
    var bg = document.createElement('div');
    bg.className = 'mb-modal-bg';
    var items = lines.filter(Boolean).map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('');
    bg.innerHTML = '<div class="mb-modal" role="dialog" aria-modal="true" aria-label="' + esc(title) + '">' +
      '<h3>' + icon('alert') + esc(title) + '</h3><ul>' + items + '</ul>' +
      '<div class="mb-modal-f"><button class="mb-btn ' + (danger ? 'danger' : 'primary') + '" data-ok>' + esc(okText) + '</button>' +
      '<button class="mb-btn" data-cancel>' + esc(T('انصراف')) + '</button></div></div>';
    function close() { bg.remove(); document.removeEventListener('keydown', onKey); }
    function onKey(e) { if (e.key === 'Escape') close(); }
    bg.addEventListener('click', function (e) { if (e.target === bg) close(); });
    bg.querySelector('[data-cancel]').addEventListener('click', close);
    bg.querySelector('[data-ok]').addEventListener('click', function () { close(); onOk(); });
    document.addEventListener('keydown', onKey);
    layer.appendChild(bg);
    bg.querySelector('[data-cancel]').focus();
  }
  function modalShell(title, bodyHtml, wide) {
    var bg = document.createElement('div');
    bg.className = 'mb-modal-bg';
    bg.innerHTML = '<div class="mb-modal' + (wide ? ' wide' : '') + '" role="dialog" aria-modal="true" aria-label="' + esc(title) + '">' +
      '<h3>' + esc(title) + '<button class="mb-ibtn" data-close aria-label="' + esc(T('بستن')) + '">' + icon('x') + '</button></h3>' +
      '<div class="mb-modal-b">' + bodyHtml + '</div></div>';
    function close() { bg.remove(); document.removeEventListener('keydown', onKey); }
    function onKey(e) { if (e.key === 'Escape') close(); }
    bg.addEventListener('click', function (e) { if (e.target === bg) close(); });
    bg.querySelector('[data-close]').addEventListener('click', close);
    document.addEventListener('keydown', onKey);
    layer.appendChild(bg);
    return { el: bg, close: close };
  }
  function copyText(txt, btn) {
    function ok() { toast(T('کپی شد')); if (btn) { var o = btn.innerHTML; btn.innerHTML = icon('eye'); setTimeout(function () { btn.innerHTML = o; }, 900); } }
    function fallback() { var ta = document.createElement('textarea'); ta.value = txt; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); ok(); } catch (e) {} ta.remove(); }
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(txt).then(ok, fallback); else fallback();
  }

  /* ───── حمایت از توسعه‌دهنده (مطابق طرح، با رنگ‌بندی افزونه) ───── */
  function supportModal() {
    var card = '6219861908508731', cardFmt = '6219 8619 0850 8731', invite = 'MFHQZY', wallet = '0xa2760D444475A0cFf051471E4E35F48c8d9D0DD9';
    var gh = D.repo ? '<a class="mb-sup-gh" href="' + esc(D.repo) + '" target="_blank" rel="noopener noreferrer">' + icon('star') + esc(T('گیت‌هاب')) + '</a>' : '';
    var html =
      '<div class="mb-sup-head"><span class="mb-sup-dev">' + icon('shieldlogo') + esc(T('توسعه‌دهنده: مهدی بینام')) + '</span>' + gh + '</div>' +
      '<div class="mb-sup-msg">' + esc(T('اگر این افزونه به کارت آمد و دوستش داشتی، می‌توانی برای حمایت و ادامه‌ی توسعه هر مبلغی که دوست داشتی دونیت کنی.')) + ' ' + icon('heart') + '</div>' +
      '<div class="mb-sup-box"><div class="mb-sup-box-h">' + icon('copy') + esc(T('شماره کارت بلوبانک')) + '<span class="mb-tag blue">BluBank</span></div>' +
        '<div class="mb-sup-row"><span class="mb-sup-val" dir="ltr">' + esc(cardFmt) + '</span><button type="button" class="mb-btn sm" data-copy="' + esc(card) + '">' + esc(T('کپی شماره کارت')) + '</button></div>' +
        '<div class="mb-sup-row"><span class="mb-sup-lbl">' + esc(T('کد دعوت')) + '</span><span class="mb-sup-val" dir="ltr">' + esc(invite) + '</span><button type="button" class="mb-btn sm" data-copy="' + esc(invite) + '">' + esc(T('کپی کد دعوت')) + '</button></div></div>' +
      '<div class="mb-sup-box crypto"><div class="mb-sup-box-h">' + icon('cloud') + esc(T('آدرس ولت (شبکه پالیگان)')) + '<span class="mb-tag yellow">Polygon (POL)</span></div>' +
        '<div class="mb-sup-row"><span class="mb-sup-val small" dir="ltr">' + esc(wallet) + '</span></div>' +
        '<button type="button" class="mb-btn primary sm block" data-copy="' + esc(wallet) + '">' + icon('copy') + esc(T('کپی آدرس ولت')) + '</button></div>' +
      '<p class="mb-sup-th">' + esc(T('با سپاس فراوان از همراهی و حمایت ارزشمند شما')) + ' 🙏</p>';
    var m = modalShell(T('حمایت از توسعه دهنده'), html);
    m.el.querySelectorAll('[data-copy]').forEach(function (b) { b.addEventListener('click', function () { copyText(b.getAttribute('data-copy'), b); }); });
  }

  /* ───── دانگرید (۵ نسخه‌ی آخر) ───── */
  function releasesModal() {
    var m = modalShell(T('بازگشت به نسخه‌ی قبلی (دانگرید)'), '<div class="mb-empty">' + esc(T('در حال دریافت فهرست نسخه‌ها از گیت‌هاب…')) + '</div>', true);
    post('mb_releases', {}).then(function (d) {
      var list = (d.releases || []).slice(0, 5);
      if (!list.length) { m.el.querySelector('.mb-modal-b').innerHTML = '<div class="mb-empty">' + esc(T('فهرست نسخه‌ها دریافت نشد. اتصال به گیت‌هاب را بررسی کنید.')) + '</div>'; return; }
      var html = '<p class="mb-rel-d">' + esc(T('نسخه‌ی فعلی:')) + ' <b>' + esc(d.current) + '</b> — ' + esc(T('با انتخاب هر نسخه، بسته‌ی آن از گیت‌هاب نصب می‌شود. قبل از دانگرید از تنظیمات برون‌بری بگیرید.')) + '</p>' +
        '<div class="mb-rel">' + list.map(function (r) {
          return '<div class="mb-rel-r' + (r.current ? ' cur' : '') + '"><b dir="ltr">' + esc(r.version) + '</b>' +
            '<span class="mb-rel-n">' + esc(r.name || '') + '</span><small dir="ltr">' + esc(r.date) + '</small>' +
            (r.current ? '<span class="mb-badge rec">' + esc(T('نسخه‌ی فعلی')) + '</span>' : '<button type="button" class="mb-btn sm" data-ver="' + esc(r.version) + '">' + esc(T('نصب این نسخه')) + '</button>') + '</div>';
        }).join('') + '</div>';
      m.el.querySelector('.mb-modal-b').innerHTML = html;
      m.el.querySelectorAll('[data-ver]').forEach(function (b) {
        b.addEventListener('click', function () {
          var v = b.getAttribute('data-ver');
          confirmBox(T('دانگرید به نسخه‌ی ') + v, [T('بسته‌ی این نسخه از گیت‌هاب دانلود و جایگزین نسخه‌ی فعلی می‌شود.'), T('تنظیمات شما حفظ می‌شود؛ ولی اگر فایل پشتیبان دارید، مطمئن‌تر است.')], T('دانگرید شود'), function () {
            post('mb_downgrade', { version: v }).then(function (r) { toast(T('در حال انتقال به صفحه‌ی نصب…')); window.location.href = r.url; }).catch(function (e) { toast(e.message || T('انجام نشد.'), true); });
          }, true);
        });
      });
    }).catch(function () { m.el.querySelector('.mb-modal-b').innerHTML = '<div class="mb-empty">' + esc(T('فهرست نسخه‌ها دریافت نشد.')) + '</div>'; });
  }

  /* ───── قطع اضطراری ───── */
  function emergencyToggle() {
    var on = String(values.net_emergency) === '1';
    if (on) return confirmBox(T('بازگرداندن اتصال‌های خارجی'), [T('همه‌ی اتصال‌های خارجی دوباره برقرار می‌شوند.')], T('بازگردانی شود'), function () { values.net_emergency = 0; enqueueSave('net_emergency', 0, 1); render(); });
    confirmBox(T('قطع اضطراری همه‌ی اتصال‌های خارجی'), [
      T('همه‌ی درخواست‌های خروجی سایت و مرورگر به دامنه‌های بیرونی قطع می‌شوند.'),
      T('درگاه پرداخت، پیامک، به‌روزرسانی وردپرس و همه‌ی سرویس‌های خارجی از کار می‌افتند.'),
      T('فقط در شرایط اضطراری (قطعی اینترنت، حمله) استفاده کنید.')
    ], T('مرحله‌ی اول تأیید'), function () {
      confirmBox(T('تأیید نهایی'), [T('این کار بلافاصله اعمال می‌شود. آیا مطمئن هستید؟')], T('قطع شود'), function () { values.net_emergency = 1; enqueueSave('net_emergency', 1, 0); render(); }, true);
    }, true);
  }

  /* ───── هشدارها ───── */
  function warnings(f) {
    var out = [];
    if (f.warn) out.push(f.warn);
    var ext = (D.external || {})[f.id];
    if (ext && ext.length) out.push('«' + ext.join('، ') + '» ' + T('همین امکان را اجرا می‌کند؛ بهتر است فقط در یکی روشن باشد.'));
    feats.forEach(function (o) {
      if (o.id === f.id || !isOn(o)) return;
      var a = (f.overlaps || []).indexOf(o.id) > -1, b = (o.overlaps || []).indexOf(f.id) > -1;
      if (a || b) out.push(T('با «') + o.title + T('» که فعال است هم‌پوشانی دارد؛ لازم نیست هر دو را روشن نگه دارید.'));
    });
    return out;
  }
  /* ───── ساخت ردیف‌ها ───── */
  function tipText(f) { return f.tip + (f.gain ? '\n' + T('مزیت:') + ' ' + f.gain : ''); }
  function tipHtml(f) { var t = tipText(f); return '<span class="mb-tip" tabindex="0" role="note" aria-label="' + esc(t) + '" data-tip="' + esc(t) + '">?</span>'; }
  function badgeHtml(f) {
    var h = '';
    if (f.badge === 'rec') h += '<span class="mb-badge rec">' + esc(T('پیشنهادی')) + '</span>';
    if (f.badge === 'caution') h += '<span class="mb-badge caution">' + esc(T('نیازمند بررسی')) + '</span>';
    if (f.badge === 'danger') h += '<span class="mb-badge danger">' + esc(T('حساسیت بالا')) + '</span>';
    var ext = (D.external || {})[f.id];
    if (ext && ext.length) h += '<span class="mb-badge ext" tabindex="0" data-tip="' + esc(T('این امکان همزمان توسط ') + ext.join('، ') + T(' هم اجرا می‌شود.')) + '">' + esc(T('در ') + ext.join('، ')) + '</span>';
    return h;
  }
  function chip(attr, id, val, label, checked, cls, drag) {
    return '<label class="mb-chip' + (cls ? ' ' + cls : '') + '"' + (drag ? ' draggable="true" data-drag="' + esc(val) + '"' : '') + '><input type="checkbox" ' + attr + '="' + esc(id) + '" value="' + esc(val) + '"' + (checked ? ' checked' : '') + '><span>' + esc(label) + '</span></label>';
  }
  function allKeys(id) {
    var def = findDef(id);
    if (def && def.type === 'tree') {
      if (def.source === 'bar') return (D.menus.bar || []).map(function (m) { return m.key; });
      var keys = [];
      menuDisplayList().forEach(function (m) { if (!m.locked) keys.push(m.key); m.children.forEach(function (c) { keys.push(c.key); }); });
      return keys;
    }
    return def && def.options ? Object.keys(def.options) : [];
  }
  function allNone(id) {
    var keys = allKeys(id), cur = values[id] || [];
    var allSel = keys.length > 0 && keys.every(function (k) { return cur.indexOf(k) > -1; });
    return '<button type="button" class="mb-btn sm mb-toggle-all" data-toggle-all="' + esc(id) + '">' + esc(allSel ? T('لغو همه') : T('انتخاب همه')) + '</button>';
  }
  function checksHtml(id, opts, ui, off) {
    var cur = values[id] || [], keys = Object.keys(opts), dis = off ? ' disabled' : '';
    var chips = '<div class="mb-chips' + (off ? ' is-disabled' : '') + '">' + keys.map(function (k) {
      return chip('data-chk', id, k, opts[k], cur.indexOf(k) > -1).replace('<input ', '<input' + dis + ' ');
    }).join('') + '</div>';
    var tools = allNone(id);
    if (ui === 'dropdown' && keys.length > 8) {
      var open = !!ddOpen[id] && !off, n = cur.length;
      return tools + '<button type="button" class="mb-dd-b" data-dd="' + id + '" aria-expanded="' + open + '"' + dis + '><span>' + (n ? fa(n) + ' ' + esc(T('مورد انتخاب شده')) : esc(T('هیچ موردی انتخاب نشده'))) + '</span>' + icon('chevron') + '</button>' + (open ? '<div class="mb-dd-p">' + chips + '</div>' : '');
    }
    return tools + chips; // فهرست‌های کوچک مستقیم در صفحه
  }
  function selectHtml(id, options, ui, dis) {
    var keys = Object.keys(options || {});
    if (ui === 'buttons') {
      return '<div class="mb-btns' + (dis ? ' is-disabled' : '') + '">' + keys.map(function (k) {
        return '<button type="button" class="mb-seg' + (values[id] === k ? ' on' : '') + '" data-btnsel="' + esc(id) + '" data-val="' + esc(k) + '"' + dis + '>' + esc(options[k]) + '</button>';
      }).join('') + '</div>';
    }
    return '<select class="mb-sel" data-sel="' + esc(id) + '"' + dis + '>' + keys.map(function (k) {
      return '<option value="' + esc(k) + '"' + (values[id] === k ? ' selected' : '') + '>' + esc(options[k]) + '</option>';
    }).join('') + '</select>';
  }
  function taHtml(f, fld, off) {
    var id = fld.id, presets = fld.presets || [];
    var pbtn = presets.map(function (p, i) { return '<button type="button" class="mb-btn sm" data-preset="' + id + '" data-pi="' + i + '">' + esc(p.label) + '</button>'; }).join('');
    var pr = '';
    if (presets.length || fld.clearable) {
      pr = '<div class="mb-presets">' + (presets.length ? '<span class="mb-unit">' + esc(T('افزودن سریع:')) + '</span>' + pbtn : '') +
        (fld.clearable ? '<button type="button" class="mb-ibtn danger" data-clear="' + id + '" data-tip="' + esc(T('پاک‌کردن فهرست')) + '">' + icon('trash') + '</button>' : '') + '</div>';
    }
    var lbl = fld.label ? '<span class="mb-fld-l">' + esc(fld.label) + '</span>' : '';
    return lbl + pr + '<textarea class="mb-ta" dir="ltr" rows="' + (fld.rows || 5) + '" data-ta="' + id + '" placeholder="' + esc(fld.placeholder || '') + '"' + (off ? ' disabled' : '') + '>' + esc(values[id] || '') + '</textarea>';
  }
  function menuDisplayList() {
    var list = (D.menus.menus || []).map(function (m) { return { key: m.key, title: m.title, locked: m.locked, children: (m.children || []).slice() }; });
    var ord = values.menus_order || { seq: [], move: {} }, move = ord.move || {}, childMap = {};
    list.forEach(function (m) { m.children.forEach(function (c) { childMap[c.key] = c; }); });
    Object.keys(move).forEach(function (ck) {
      var c = childMap[ck]; if (!c) return;
      list.forEach(function (m) { m.children = m.children.filter(function (x) { return x.key !== ck; }); });
      var target = move[ck];
      if (target === 'root') { if (!list.some(function (m) { return m.key === ck; })) list.push({ key: ck, title: c.title, children: [], promoted: true }); }
      else list.forEach(function (m) { if (m.key === target && !m.children.some(function (x) { return x.key === ck; })) m.children.push(c); });
    });
    var seq = ord.seq || [];
    if (seq.length) list.sort(function (a, b) { var ia = seq.indexOf(a.key), ib = seq.indexOf(b.key); if (ia < 0) ia = 9999; if (ib < 0) ib = 9999; return ia - ib; });
    return list;
  }
  function treeHtml(f) {
    var cur = values[f.id] || [];
    if (f.source === 'bar') {
      var bar = D.menus.bar || [];
      if (!bar.length) return '<div class="mb-empty">' + esc(T('فهرستی پیدا نشد. یک بار این صفحه را دوباره باز کنید.')) + '</div>';
      return allNone(f.id) + '<div class="mb-chips">' + bar.map(function (m) { return chip('data-tchk', f.id, m.key, m.title, cur.indexOf(m.key) > -1, 'top'); }).join('') + '</div>';
    }
    var list = menuDisplayList();
    if (!list.length) return '<div class="mb-empty">' + esc(T('فهرستی پیدا نشد. یک بار این صفحه را دوباره باز کنید.')) + '</div>';
    var ord = values.menus_order || { seq: [], move: {} };
    var hasOrd = (ord.seq && ord.seq.length) || (ord.move && Object.keys(ord.move).length);
    var html = '<div class="mb-tree-tools">' + allNone(f.id) + (hasOrd ? '<button type="button" class="mb-btn sm" data-order-reset>' + icon('reset') + esc(T('بازنشانی چیدمان')) + '</button>' : '') +
      '<span class="mb-tree-hint">' + esc(T('درگ کنید: جابه‌جایی ترتیب؛ رها روی یک منو: زیرمجموعه شدن؛ رها در کادر پایین: منوی اصلی شدن')) + '</span></div>';
    html += '<div class="mb-tree" data-tree="' + f.id + '">';
    list.forEach(function (m) {
      var kids = m.children.map(function (c) { return chip('data-tchk', f.id, c.key, c.title, cur.indexOf(c.key) > -1, 'sm', true); }).join('');
      var head = m.locked
        ? '<span class="mb-chip top locked" data-tip="' + esc(T('این منو قابل مخفی‌شدن نیست.')) + '"><span>' + esc(m.title) + ' (' + esc(T('قفل')) + ')</span></span>'
        : '<div class="mb-tree-head" draggable="true" data-drag="' + esc(m.key) + '"><span class="mb-grip">' + icon('grip') + '</span>' + chip('data-tchk', f.id, m.key, m.title, cur.indexOf(m.key) > -1, 'top') + '</div>';
      html += '<div class="mb-tree-g" data-drop="' + esc(m.key) + '">' + head + (kids ? '<div class="mb-chips">' + kids + '</div>' : '') + '</div>';
    });
    html += '<div class="mb-tree-root" data-drop="root">' + esc(T('رها کردن اینجا ← تبدیل به منوی اصلی')) + '</div></div>';
    return html;
  }
  function learnedHtml(f) {
    var list = D.learned || [];
    if (!list.length) return '<div class="mb-empty">' + esc(T('هنوز دامنه‌ای شناسایی نشده. با بازدید از صفحه‌های سایت، این فهرست خودکار پر می‌شود.')) + '</div>';
    return '<div class="mb-found">' + list.map(function (it) {
      return '<div class="mb-found-r"><span dir="ltr">' + esc(it.host) + '</span><small>' + fa(it.count) + ' ' + esc(T('بار')) + '</small><button type="button" class="mb-block" data-add="' + esc(it.host) + '" data-to="' + f.target + '">' + esc(T('مسدود کردن')) + '</button></div>';
    }).join('') + '</div>';
  }
  function palettesHtml() {
    var list = values.palettes_list || [], keys = ['c1', 'c2', 'c3', 'c4'];
    var labels = [T('زمینه‌ی منو'), T('رنگ برجسته'), T('رنگ اعلان'), T('رنگ لینک')];
    return '<div class="mb-pals">' + list.map(function (p, i) {
      return '<div class="mb-pal"><input class="mb-txt mb-pal-name" type="text" value="' + esc(p.name) + '" data-pal-name="' + i + '">' +
        keys.map(function (k, j) { return '<label class="mb-pal-c"><input class="mb-clr" type="color" value="' + esc(p[k]) + '" data-pal-color="' + i + ':' + k + '"><span>' + esc(labels[j]) + '</span></label>'; }).join('') +
        '<button type="button" class="mb-ibtn danger" data-pal-del="' + i + '">' + icon('trash') + '</button></div>';
    }).join('') + '</div>' + (list.length < 8 ? '<button type="button" class="mb-btn sm" data-pal-add>' + icon('plus') + esc(T('افزودن پالت')) + '</button>' : '');
  }
  function fieldActive(f, fld) {
    if (fld.always) return true;
    if (fld.show_if) { var allowed = Array.isArray(fld.show_if[1]) ? fld.show_if[1] : [fld.show_if[1]]; return allowed.indexOf(values[fld.show_if[0]]) > -1; }
    return f.type !== 'toggle' || isOn(f);
  }
  function fieldHtml(f, fld, off) {
    var dis = off ? ' disabled' : '', cls = 'mb-fld' + (off ? ' is-disabled' : '');
    if (fld.type === 'text') return '<label class="' + cls + ' wide"><input class="mb-txt" type="text" value="' + esc(values[fld.id] || '') + '" placeholder="' + esc(fld.placeholder || '') + '" data-txt="' + fld.id + '"' + dis + '></label>';
    if (fld.type === 'color') return '<label class="' + cls + '"><input class="mb-clr" type="color" value="' + esc(values[fld.id] || fld['default']) + '" data-color="' + fld.id + '"' + dis + '><span class="mb-unit">' + esc(fld.label || '') + '</span></label>';
    if (fld.type === 'select') return '<div class="' + cls + ' wide">' + (fld.label ? '<span class="mb-fld-l">' + esc(fld.label) + '</span>' : '') + selectHtml(fld.id, fld.options, fld.ui, dis) + '</div>';
    if (fld.type === 'toggle') { var on = String(values[fld.id]) === '1'; return '<div class="' + cls + '"><button type="button" class="mb-switch" role="switch" aria-checked="' + on + '" data-fsw="' + fld.id + '"' + dis + '></button><span class="mb-unit">' + esc(fld.label || '') + '</span></div>'; }
    if (fld.type === 'image') {
      var u = values[fld.id] || '';
      return '<div class="' + cls + ' wide mb-img">' + (u ? '<img src="' + esc(u) + '" alt="">' : '<span class="mb-img-ph">' + icon('image') + '</span>') +
        '<button type="button" class="mb-btn sm" data-pick="' + fld.id + '"' + dis + '>' + icon('image') + (u ? esc(T('تغییر تصویر')) : esc(T('انتخاب از رسانه‌ها'))) + '</button>' +
        (u ? '<button type="button" class="mb-ibtn danger" data-unpick="' + fld.id + '"' + dis + '>' + icon('x') + '</button>' : '') + '</div>';
    }
    return '<div class="' + cls + '"><span class="mb-step"><button type="button" class="mb-sb" data-step="1" data-for="' + fld.id + '"' + dis + '>+</button>' +
      '<input class="mb-num" type="number" min="' + fld.min + '" max="' + fld.max + '" value="' + esc(values[fld.id]) + '" data-num="' + fld.id + '"' + dis + '>' +
      '<button type="button" class="mb-sb" data-step="-1" data-for="' + fld.id + '"' + dis + '>−</button></span>' + (fld.unit ? '<span class="mb-unit">' + esc(fld.unit) + '</span>' : '') + '</div>';
  }
  function noticesHtml() {
    var list = D.hiddenNotices || [];
    if (!list.length) return '';
    return '<div class="mb-hn"><div class="mb-hn-h"><span>' + esc(T('اعلان‌های مخفی‌شده')) + ' (' + fa(list.length) + ')</span><button type="button" class="mb-ibtn" data-unhide="all">' + icon('eye') + '</button></div>' +
      list.map(function (n) { return '<div class="mb-found-r"><span class="mb-hn-t">' + esc(n.text || T('اعلان (متنی ذخیره نشده است)')) + '</span><button type="button" class="mb-ibtn" data-unhide="' + esc(n.hash) + '">' + icon('eye') + '</button></div>'; }).join('') + '</div>';
  }
  function extraHtml(f) {
    var out = '', inline = '';
    if (f.type === 'checks') out += checksHtml(f.id, f.options || {}, f.ui, isDisabled(f));
    if (f.type === 'textarea') out += taHtml(f, f, false);
    if (f.type === 'tree') out += treeHtml(f);
    if (f.type === 'learned') out += learnedHtml(f);
    if (f.id === 'admin_palette') out += palettesHtml();
    if (f.id === 'admin_notices') out += noticesHtml();
    (f.fields || []).forEach(function (fld) {
      if (fld.type === 'order' || fld.type === 'palettes') return;
      var off = !fieldActive(f, fld) || isDisabled(f);
      if (fld.type === 'textarea') out += taHtml(f, fld, off);
      else if (fld.type === 'checks') out += checksHtml(fld.id, fld.options || {}, fld.ui, off);
      else inline += fieldHtml(f, fld, off);
    });
    return (inline || out) ? '<div class="mb-extra">' + inline + out + '</div>' : '';
  }
  function rowHtml(f, showCat, forceWide) {
    var disabled = isDisabled(f), ctl = '';
    if (f.type === 'select') ctl = selectHtml(f.id, f.options, f.ui, disabled ? ' disabled' : '');
    else if (f.type === 'learned') ctl = '<button type="button" class="mb-ibtn danger" data-learn-clear>' + icon('trash') + '</button>';
    else if (['checks', 'textarea', 'tree', 'text', 'palettes'].indexOf(f.type) > -1) ctl = '';
    else ctl = '<button type="button" class="mb-switch" role="switch" aria-checked="' + (isOn(f) ? 'true' : 'false') + '" data-sw="' + f.id + '"' + (disabled ? ' disabled' : '') + '></button>';
    var req = '';
    if (f.available === false) req = '<span class="mb-req">' + esc(T('نیازمند ')) + esc(f.requires.label) + '</span>';
    else if (f.disabled_when && String(values[f.disabled_when]) === '1') req = '<span class="mb-req">' + esc(T('وقتی «')) + esc((byId[f.disabled_when] || {}).title || '') + esc(T('» روشن است، غیرفعال است.')) + '</span>';
    var cat = showCat ? '<span class="mb-res-c">' + esc((catOf(f.cat) || {}).title || '') + '</span>' : '';
    var head = f.cat === 'menus' ? '' : '<div class="mb-row-t"><span class="mb-title">' + esc(f.title) + '</span>' + badgeHtml(f) + tipHtml(f) + req + cat + '</div>';
    return '<div class="mb-row' + (forceWide || isWide(f) ? ' mb-wide' : '') + (disabled ? ' is-off-plugin' : '') + '" data-row="' + f.id + '">' +
      head + (ctl ? '<div class="mb-ctl">' + ctl + '</div>' : '') + extraHtml(f) + '</div>';
  }
  function rowsHtml(items, showCat) {
    if (showCat) return '<div class="mb-rows">' + items.map(function (f) { return rowHtml(f, true); }).join('') + '</div>';
    var wide = items.filter(isWide), light = items.filter(function (f) { return !isWide(f); });
    // موارد بدون متغیر اول چیده می‌شوند تا ارتفاع ردیف‌ها یکسان بماند
    light.sort(function (a, b) { return (hasFields(a) ? 1 : 0) - (hasFields(b) ? 1 : 0); });
    var out = '';
    light.forEach(function (f) { out += rowHtml(f, false); });
    if (light.length % 2) out += '<div class="mb-row mb-fill"></div>';
    wide.forEach(function (f) { out += rowHtml(f, false, true); });
    return '<div class="mb-rows">' + out + '</div>';
  }
  /* ───── صفحه‌ها ───── */
  function sideHtml() {
    var nav = '<button class="mb-nav-i" data-go="overview"' + (route === 'overview' && !query ? ' aria-current="page"' : '') + '>' + icon('grid') + '<span class="mb-grow">' + esc(T('نمای کلی')) + '</span></button>';
    D.groups.forEach(function (g) {
      if (g.title) nav += '<div class="mb-nav-g">' + esc(g.title) + '</div>';
      g.items.forEach(function (c) {
        var cur = route === c.id && !query ? ' aria-current="page"' : '';
        nav += '<button class="mb-nav-i" data-go="' + c.id + '"' + cur + '>' + icon(c.icon) + '<span class="mb-grow">' + esc(c.title) + '</span><span class="mb-count" data-cnt="' + c.id + '">' + fa(activeIn(c.id)) + '</span></button>';
      });
    });
    return '<aside class="mb-side"><div class="mb-brand"><span class="mb-logo">' + icon('shieldlogo') + '</span><span class="mb-brand-t">' + esc(T('مدیریت کارایی وردپرس')) + '</span></div>' +
      '<nav class="mb-nav">' + nav + '</nav>' +
      '<div class="mb-side-foot"><button type="button" class="mb-support" data-support>' + icon('coffee') + '<span>' + esc(T('حمایت از توسعه دهنده')) + '</span></button>' +
      '<span class="mb-ver">' + esc(T('نسخه‌ی')) + ' ' + fa(D.version) + '</span></div></aside>';
  }
  function updateBtn() {
    var u = D.update;
    if (!u || !u.available || !u.url) return '';
    return '<a class="mb-icon-btn mb-upd" href="' + esc(u.url) + '" data-tip="' + esc(T('نسخه‌ی جدید ') + u.version + T(' آماده است.')) + '">' + icon('cloud') + '<i></i></a>';
  }
  function topHtml() {
    return '<header class="mb-top"><div class="mb-search">' + icon('search') + '<input type="search" id="mb-q" placeholder="' + esc(T('جستجوی تنظیمات')) + '" value="' + esc(query) + '"><kbd>/</kbd></div>' +
      '<div class="mb-top-r">' +
      '<button class="mb-btn primary sm" id="mb-rec">' + esc(T('تنظیمات پیشنهادی')) + '</button>' +
      '<button class="mb-icon-btn" id="mb-export" data-tip="' + esc(T('برون‌بری تنظیمات')) + '">' + icon('download') + '</button>' +
      '<button class="mb-icon-btn" id="mb-import" data-tip="' + esc(T('درون‌ریزی تنظیمات')) + '">' + icon('upload') + '</button>' +
      '<button class="mb-icon-btn danger" id="mb-reset" data-tip="' + esc(T('بازنشانی تنظیمات')) + '">' + icon('reset') + '</button>' +
      '<button class="mb-icon-btn" id="mb-downgrade" data-tip="' + esc(T('دانگرید (۵ نسخه‌ی آخر)')) + '">' + icon('history') + '</button>' +
      updateBtn() +
      '<button class="mb-icon-btn" id="mb-theme"></button>' +
      '<input type="file" id="mb-file" accept="application/json,.json" hidden></div></header>';
  }
  function bulkables(id) { return feats.filter(function (f) { return f.cat === id && f.type === 'toggle' && f.bulk !== false && f.badge !== 'danger' && !isDisabled(f); }); }
  function impactHtml() {
    var st = D.stats || { totals: {}, days: [] }, TT = st.totals || {};
    var labels = [['http', T('درخواست خروجی مسدودشده')], ['fw', T('درخواست مشکوک مسدودشده')], ['login', T('ورود ناموفقِ قفل‌شده')], ['spam', T('دیدگاه اسپم ردشده')], ['assets', T('فایل خارجی حذف‌شده')]];
    var mx = Math.max(1, Math.max.apply(null, (st.days || []).map(function (d) { return d.n; }).concat([0])));
    return '<section class="mb-card mb-impact"><div class="mb-card-h">' + icon('chart') + esc(T('گزارش تأثیر (۳۰ روز اخیر)')) + '<small>' + esc(T('رویدادهای مسدودشده در ۱۴ روز اخیر')) + '</small></div><div class="mb-card-b">' +
      '<div class="mb-imp-grid">' + labels.map(function (l) { return '<div class="mb-imp"><b>' + fa(TT[l[0]] || 0) + '</b><span>' + esc(l[1]) + '</span></div>'; }).join('') + '</div>' +
      '<div class="mb-spark">' + (st.days || []).map(function (d) { return '<i data-tip="' + esc(d.d) + ': ' + fa(d.n) + '" style="height:' + Math.max(4, Math.round(d.n / mx * 56)) + 'px"' + (d.n ? '' : ' class="z"') + '></i>'; }).join('') + '</div></div></section>';
  }
  function categoryHtml(id) {
    var c = catOf(id), sections = [];
    feats.filter(function (f) { return f.cat === id; }).forEach(function (f) {
      var s = sections.filter(function (x) { return x.name === f.section; })[0];
      if (!s) { s = { name: f.section, items: [] }; sections.push(s); }
      s.items.push(f);
    });
    var bulk = bulkables(id), allOn = bulk.length && bulk.every(isOn);
    var em = id === 'domains' ? '<button class="mb-btn ' + (String(values.net_emergency) === '1' ? 'danger' : 'danger-o') + '" data-emergency>' + icon('power') + esc(String(values.net_emergency) === '1' ? T('قطع اضطراری فعال است — بازگردانی') : T('قطع اضطراری اتصال‌های خارجی')) + '</button>' : '';
    var html = '<div class="mb-head"><div class="mb-head-r"><h1>' + esc(c.title) + '</h1><p>' + esc(c.desc || '') + '</p></div>' +
      '<div class="mb-head-a">' + em + (bulk.length ? '<button class="mb-btn" data-bulk="' + id + '">' + esc(allOn ? T('غیرفعال‌سازی همه') : T('فعال‌سازی همه')) + '</button>' : '') + '</div></div>';
    if (id === 'domains') html += impactHtml();
    sections.forEach(function (s) {
      var secTip = id === 'menus' ? tipHtml(s.items[0]) : '';
      html += '<section class="mb-card"><div class="mb-card-h">' + esc(s.name) + secTip + '</div>' + rowsHtml(s.items) + '</section>';
    });
    return html;
  }
  function searchHtml() {
    var res = feats.filter(matcher(query));
    var html = '<div class="mb-head"><div class="mb-head-r"><h1>' + esc(T('نتیجه‌ی جستجو')) + '</h1><p>' + fa(res.length) + ' ' + esc(T('مورد برای «')) + esc(query) + esc(T('» پیدا شد.')) + '</p></div></div>';
    html += '<section class="mb-card">' + (res.length ? rowsHtml(res, true) : '<div class="mb-empty">' + esc(T('چیزی پیدا نشد.')) + '</div>') + '</section>';
    return html;
  }
  function kv(k, v) { return '<div class="mb-kv"><span>' + esc(k) + '</span><b>' + esc(v) + '</b></div>'; }
  function overviewHtml() {
    var active = feats.filter(isOn);
    var html = '<div class="mb-head"><div class="mb-head-r"><h1>' + esc(T('نمای کلی')) + '</h1><p>' + esc(T('وضعیت امکان‌های فعال و اطلاعات سایت.')) + '</p></div></div>';
    html += '<div class="mb-stats"><div class="mb-stat"><b>' + fa(active.length) + '</b><span>' + esc(T('امکان فعال')) + '</span></div>' +
      '<div class="mb-stat"><b>' + fa(feats.length) + '</b><span>' + esc(T('امکان موجود')) + '</span></div>' +
      '<div class="mb-stat"><b>' + fa(Math.round(active.length / feats.length * 100)) + '٪</b><span>' + esc(T('درصد فعال‌سازی')) + '</span></div></div>';
    var prog = '';
    D.groups.forEach(function (g) { g.items.forEach(function (c) { var a = activeIn(c.id), t = totalIn(c.id); prog += '<div class="mb-prog"><span>' + esc(c.title) + '</span><span class="mb-bar"><i style="width:' + (t ? Math.min(100, Math.round(a / t * 100)) : 0) + '%"></i></span><small>' + fa(a) + '/' + fa(t) + '</small></div>'; }); });
    var s = D.site;
    html += '<div class="mb-two"><section class="mb-card"><div class="mb-card-h">' + esc(T('امکانات فعال')) + '</div><div style="padding:8px 0">' + prog + '</div></section>' +
      '<section class="mb-card"><div class="mb-card-h">' + esc(T('اطلاعات سایت')) + '</div>' +
      kv(T('نسخه‌ی وردپرس'), s.wp) + kv(T('نسخه‌ی PHP'), s.php) + kv(T('قالب فعال'), s.theme) + kv(T('افزونه‌های فعال'), fa(s.plugins)) +
      kv(T('ووکامرس'), s.woo ? T('نصب و فعال') : T('نصب نیست')) + kv(T('المنتور'), s.elementor ? T('نصب و فعال') : T('نصب نیست')) + '</section></div>';
    var issues = D.repo ? '<a class="mb-btn primary" href="' + esc(D.repo.replace(/\/$/, '')) + '/issues/new" target="_blank" rel="noopener noreferrer">' + icon('chat') + esc(T('ثبت گزارش در گیت‌هاب')) + '</a>' : '';
    var star = D.repo ? '<a class="mb-btn" href="' + esc(D.repo) + '" target="_blank" rel="noopener noreferrer">' + icon('star') + esc(T('اگر این افزونه به کارتان آمد، در گیت‌هاب ستاره بدهید')) + '</a>' : '';
    html += '<section class="mb-card mb-contact"><div class="mb-card-h">' + esc(T('تماس با ما')) + '</div><div class="mb-card-b">' +
      '<p class="mb-tool-d">' + esc(T('اگر افزونه مشکلی داشت یا پیشنهادی دارید، آن را در بخش Issues گیت‌هاب ثبت کنید (نسخه‌ی وردپرس، نسخه‌ی افزونه و مراحل بروز مشکل را بنویسید).')) + '</p>' +
      '<div class="mb-tools">' + issues + star + '<button type="button" class="mb-btn" data-support>' + icon('coffee') + esc(T('حمایت مالی')) + '</button></div></div></section>';
    return html;
  }
  /* ───── رندر ───── */
  function theme() { return localStorage.getItem('mbTheme') === 'dark' ? 'dark' : 'light'; }
  function applyTheme() { var t = theme(); root.setAttribute('data-theme', t); var b = document.getElementById('mb-theme'); if (b) b.innerHTML = icon(t === 'dark' ? 'sun' : 'moon'); }
  function mainHtml() { if (query.trim()) return searchHtml(); if (route === 'overview') return overviewHtml(); return categoryHtml(route); }
  function render(animate) {
    var focusQ = document.activeElement && document.activeElement.id === 'mb-q';
    var pos = focusQ ? document.activeElement.selectionStart : 0;
    var y = window.pageYOffset;
    root.innerHTML = '<div class="mb-main">' + topHtml() + '<div class="mb-main-in' + (animate ? ' mb-enter' : '') + '">' + mainHtml() + '</div></div>' + sideHtml();
    root.appendChild(layer);
    tipbox.hidden = true;
    applyTheme();
    if (!animate) window.scrollTo(0, y);
    if (focusQ) { var q = document.getElementById('mb-q'); q.focus(); q.setSelectionRange(pos, pos); }
  }
  function refreshChrome() {
    document.querySelectorAll('[data-cnt]').forEach(function (n) { n.textContent = fa(activeIn(n.getAttribute('data-cnt'))); });
    if (route === 'overview' && !query.trim()) render();
  }
  function updateRow(f) {
    if (!f) return;
    var el = root.querySelector('[data-row="' + f.id + '"]');
    if (!el) return;
    var tmp = document.createElement('div');
    tmp.innerHTML = rowHtml(f, !!query.trim(), isWide(f));
    el.replaceWith(tmp.firstChild);
  }
  function refreshRow(id) { updateRow(featureOf(id)); }
  function go(r) {
    route = r; query = '';
    history.replaceState(null, '', '#' + r);
    var cur = root.querySelector('.mb-main-in');
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function swap() { render(true); window.scrollTo(0, 0); }
    if (cur && !reduce) { cur.classList.add('mb-leave'); setTimeout(swap, 130); } else swap();
  }
  function commitChange(f, newVal) {
    var prev = values[f.id];
    values[f.id] = newVal;
    if (newVal === 1 && f.id === 'fonts_remove' && String(values.fonts_local) === '1') { values.fonts_local = 0; enqueueSave('fonts_local', 0, 1); refreshRow('fonts_local'); toast(T('«میزبانی محلی فونت گوگل» خاموش شد.')); }
    if (newVal === 1 && f.id === 'fonts_local' && String(values.fonts_remove) === '1') { values.fonts_remove = 0; enqueueSave('fonts_remove', 0, 1); refreshRow('fonts_remove'); toast(T('«حذف فونت‌های گوگل» خاموش شد.')); }
    refreshRow(f.id);
    feats.forEach(function (o) { if (o.disabled_when === f.id) refreshRow(o.id); });
    refreshChrome();
    enqueueSave(f.id, newVal, prev);
  }
  function flipFeature(f) {
    if (isDisabled(f)) return;
    var newVal = isOn(f) ? 0 : 1;
    var msgs = newVal === 1 ? warnings(f) : [];
    if (msgs.length) confirmBox(T('قبل از فعال‌سازی'), msgs, T('متوجه شدم، فعال شود'), function () { commitChange(f, newVal); });
    else commitChange(f, newVal);
  }
  function setChecks(id, arr) {
    var prev = values[id];
    values[id] = arr;
    refreshChrome();
    enqueueSave(id, arr, prev);
  }
  function relabelChecks(id) {
    var row = root.querySelector('[data-row="' + (featureOf(id) || {}).id + '"]');
    if (!row) return;
    var keys = allKeys(id), cur = values[id] || [];
    var allSel = keys.length > 0 && keys.every(function (k) { return cur.indexOf(k) > -1; });
    var ta = row.querySelector('[data-toggle-all="' + id + '"]');
    if (ta) ta.textContent = allSel ? T('لغو همه') : T('انتخاب همه');
    var dd = row.querySelector('[data-dd="' + id + '"] span');
    if (dd) dd.textContent = cur.length ? fa(cur.length) + ' ' + T('مورد انتخاب شده') : T('هیچ موردی انتخاب نشده');
  }

  /* ───── رویدادها ───── */
  root.addEventListener('click', function (e) {
    var t = e.target.closest('button');
    if (!t) return;
    if (t.hasAttribute('data-go')) return go(t.getAttribute('data-go'));
    if (t.hasAttribute('data-support')) return supportModal();
    if (t.id === 'mb-downgrade') return releasesModal();
    if (t.hasAttribute('data-emergency')) return emergencyToggle();
    if (t.id === 'mb-theme') { localStorage.setItem('mbTheme', theme() === 'dark' ? 'light' : 'dark'); root.classList.add('mb-theming'); applyTheme(); return setTimeout(function () { root.classList.remove('mb-theming'); }, 450); }
    if (t.hasAttribute('data-sw')) return flipFeature(byId[t.getAttribute('data-sw')]);
    if (t.hasAttribute('data-fsw')) { var fid = t.getAttribute('data-fsw'); var pv = values[fid]; values[fid] = String(pv) === '1' ? 0 : 1; refreshRow(fid); refreshChrome(); return enqueueSave(fid, values[fid], pv); }
    if (t.hasAttribute('data-btnsel')) { var bid = t.getAttribute('data-btnsel'), bv = t.getAttribute('data-val'); var bf = featureOf(bid); if (bf && bf.type === 'select' && bv !== bf['default'] && warnings(bf).length) { return confirmBox(T('قبل از فعال‌سازی'), warnings(bf), T('متوجه شدم، فعال شود'), function () { commitChange(bf, bv); }); } if (bf) return commitChange(bf, bv); var bp = values[bid]; values[bid] = bv; refreshRow(bid); return enqueueSave(bid, bv, bp); }
    if (t.hasAttribute('data-toggle-all')) { var aid = t.getAttribute('data-toggle-all'); var keys = allKeys(aid), cur = values[aid] || []; var allSel = keys.length > 0 && keys.every(function (k) { return cur.indexOf(k) > -1; }); setChecks(aid, allSel ? [] : keys); refreshRow(aid); return; }
    if (t.hasAttribute('data-order-reset')) { var op = values.menus_order; values.menus_order = { seq: [], move: {} }; enqueueSave('menus_order', values.menus_order, op); return render(); }
    if (t.hasAttribute('data-pal-add')) { var pl = (values.palettes_list || []).slice(); pl.push({ name: T('پالت جدید'), c1: '#17212B', c2: '#124A53', c3: '#AB0104', c4: '#FFB926' }); var pp = values.palettes_list; values.palettes_list = pl; enqueueSave('palettes_list', pl, pp); return render(); }
    if (t.hasAttribute('data-pal-del')) { var pd = (values.palettes_list || []).slice(); var pprev = values.palettes_list; pd.splice(+t.getAttribute('data-pal-del'), 1); values.palettes_list = pd; enqueueSave('palettes_list', pd, pprev); return render(); }
    if (t.hasAttribute('data-pick')) {
      var pk = t.getAttribute('data-pick');
      if (!window.wp || !window.wp.media) return toast(T('کتابخانه‌ی رسانه در دسترس نیست.'), true);
      var frame = window.wp.media({ title: T('انتخاب تصویر'), multiple: false, library: { type: 'image' }, button: { text: T('استفاده از این تصویر') } });
      frame.on('select', function () { var att = frame.state().get('selection').first().toJSON(); var pv = values[pk]; values[pk] = att.url; enqueueSave(pk, att.url, pv); render(); });
      return frame.open();
    }
    if (t.hasAttribute('data-unpick')) { var uk = t.getAttribute('data-unpick'); var up = values[uk]; values[uk] = ''; enqueueSave(uk, '', up); return render(); }
    if (t.hasAttribute('data-step')) {
      var sid = t.getAttribute('data-for'), sdef = findDef(sid), inp = root.querySelector('[data-num="' + sid + '"]');
      var cur0 = parseInt(inp.value, 10); if (isNaN(cur0)) cur0 = sdef['default'];
      var nv = Math.max(sdef.min, Math.min(sdef.max, cur0 + (+t.getAttribute('data-step')) * (sdef.step || 1)));
      inp.value = nv; clearTimeout(stepTimers[sid]);
      stepTimers[sid] = setTimeout(function () { var pv = values[sid]; values[sid] = nv; enqueueSave(sid, nv, pv); refreshChrome(); }, 450);
      return;
    }
    if (t.hasAttribute('data-clear')) { var clid = t.getAttribute('data-clear'); return confirmBox(T('پاک‌کردن فهرست'), [T('همه‌ی دامنه‌های این فهرست پاک می‌شوند.')], T('پاک شود'), function () { var pv = values[clid]; values[clid] = ''; enqueueSave(clid, '', pv); render(); }, true); }
    if (t.hasAttribute('data-unhide')) return post('mb_notice_show', { hash: t.getAttribute('data-unhide') }).then(function (d) { D.hiddenNotices = d.hidden || []; toast(T('اعلان دوباره نمایش داده می‌شود')); render(); }).catch(function () { toast(T('انجام نشد.'), true); });
    if (t.id === 'mb-export') {
      var blob = new Blob([JSON.stringify({ mb_plugin: 'disable-bloat-manager', schema: 1, mb_version: D.version, plugin_version: D.version, exported: new Date().toISOString(), mb_settings: values }, null, 2)], { type: 'application/json' });
      var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'mb-settings-' + new Date().toISOString().slice(0, 10) + '.json';
      document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
      return toast(T('فایل برون‌بری تنظیمات دریافت شد'));
    }
    if (t.id === 'mb-import') { var fi = document.getElementById('mb-file'); if (fi) fi.click(); return; }
    if (t.hasAttribute('data-dd')) { var did = t.getAttribute('data-dd'); ddOpen[did] = !ddOpen[did]; return refreshRow(did); }
    if (t.hasAttribute('data-bulk')) {
      var cid = t.getAttribute('data-bulk'), list = bulkables(cid), allOn = list.every(isOn);
      var go1 = function () { post('mb_bulk', { cat: cid, value: allOn ? 0 : 1 }).then(function (d) { values = d.values; toast(allOn ? T('همه خاموش شدند') : T('همه روشن شدند')); if (!allOn && d.skipped && d.skipped.length) toast(T('گزینه‌های حساس روشن نشدند: ') + d.skipped.join('، ')); render(); }).catch(function () { toast(T('اعمال نشد.'), true); }); };
      if (allOn) return go1();
      var off = list.filter(function (x) { return !isOn(x); });
      var caution = off.filter(function (x) { return x.badge === 'caution'; }).length;
      return confirmBox(T('فعال‌سازی همه'), [fa(off.length) + ' ' + T('امکان در این بخش روشن می‌شود.'), caution ? fa(caution) + ' ' + T('مورد «نیازمند بررسی» هستند؛ بعد از اعمال سایت را ببینید.') : '', T('گزینه‌های «حساسیت بالا» هرگز گروهی روشن نمی‌شوند.')], T('روشن شود'), go1);
    }
    if (t.hasAttribute('data-preset')) { var pid = t.getAttribute('data-preset'), pf = findDef(pid); var cur = String(values[pid] || '').split('\n').filter(Boolean); pf.presets[+t.getAttribute('data-pi')].items.forEach(function (h) { if (cur.indexOf(h) < 0) cur.push(h); }); var pv = values[pid]; values[pid] = cur.join('\n'); enqueueSave(pid, values[pid], pv); return render(); }
    if (t.hasAttribute('data-add')) {
      var to = t.getAttribute('data-to'), hh = t.getAttribute('data-add');
      var lst = String(values[to] || '').split('\n').filter(Boolean); if (lst.indexOf(hh) < 0) lst.push(hh);
      var pv2 = values[to]; values[to] = lst.join('\n'); enqueueSave(to, values[to], pv2);
      D.learned = (D.learned || []).filter(function (x) { return x.host !== hh; });
      post('mb_learned', { op: 'remove', host: hh }).catch(function () {});
      return render();
    }
    if (t.hasAttribute('data-learn-clear')) return confirmBox(T('پاک‌کردن پیشنهادها'), [T('فهرست پیشنهادها خالی می‌شود و دوباره یاد گرفته می‌شود.')], T('پاک شود'), function () { post('mb_learned', { op: 'clear' }).then(function (d) { D.learned = d.learned || []; render(); }).catch(function () { toast(T('انجام نشد.'), true); }); });
    if (t.id === 'mb-rec') return confirmBox(T('تنظیمات پیشنهادی'), [T('امکان‌های کم‌خطر و پیشنهادی روشن می‌شوند.'), T('گزینه‌هایی که الان روشن کرده‌اید خاموش نمی‌شوند.')], T('اعمال شود'), function () { post('mb_recommended').then(function (d) { values = d.values; toast(T('تنظیمات پیشنهادی اعمال شد')); render(); }).catch(function () { toast(T('اعمال نشد.'), true); }); });
    if (t.id === 'mb-reset') return confirmBox(T('بازنشانی تنظیمات'), [T('همه‌ی گزینه‌ها به حالت اولیه برمی‌گردند.'), T('این کار قابل بازگشت نیست.')], T('بازنشانی شود'), function () { post('mb_reset').then(function (d) { values = d.values; toast(T('تنظیمات بازنشانی شد')); render(); }).catch(function () { toast(T('بازنشانی نشد.'), true); }); }, true);
  });

  root.addEventListener('change', function (e) {
    var el = e.target;
    if (el.id === 'mb-file') {
      var file = el.files && el.files[0]; if (!file) return;
      var rd = new FileReader();
      rd.onload = function () {
        var obj = null; try { obj = JSON.parse(rd.result); } catch (x) { obj = null; }
        el.value = '';
        if (!obj || !obj.mb_settings || typeof obj.mb_settings !== 'object') return toast(T('این فایل تنظیمات معتبر نیست.'), true);
        confirmBox(T('درون‌ریزی تنظیمات'), [fa(Object.keys(obj.mb_settings).length) + ' ' + T('گزینه از فایل خوانده شد.'), T('تنظیمات فعلی جایگزین می‌شوند.')], T('درون‌ریزی شود'), function () {
          post('mb_import', { data: rd.result }).then(function (d) { values = d.values; toast(T('تنظیمات درون‌ریزی شد')); render(); }).catch(function (err) { toast(err.message || T('درون‌ریزی انجام نشد.'), true); });
        });
      };
      rd.readAsText(file); return;
    }
    if (el.hasAttribute('data-chk')) {
      var cid = el.getAttribute('data-chk');
      var arr = [].slice.call(root.querySelectorAll('[data-chk="' + cid + '"]:checked')).map(function (x) { return x.value; });
      var cf = byId[cid], was = (values[cid] || []).length > 0;
      if (cf && !was && arr.length && warnings(cf).length) { el.checked = false; return confirmBox(T('قبل از فعال‌سازی'), warnings(cf), T('متوجه شدم، فعال شود'), function () { setChecks(cid, arr); relabelChecks(cid); }); }
      setChecks(cid, arr); relabelChecks(cid); return;
    }
    if (el.hasAttribute('data-tchk')) {
      var tid = el.getAttribute('data-tchk');
      var tl = [].slice.call(root.querySelectorAll('[data-tchk="' + tid + '"]:checked')).map(function (x) { return x.value; });
      setChecks(tid, tl); relabelChecks(tid); return;
    }
    if (el.hasAttribute('data-txt')) { var tk = el.getAttribute('data-txt'), tp = values[tk]; values[tk] = el.value; enqueueSave(tk, el.value, tp); return refreshChrome(); }
    if (el.hasAttribute('data-color')) { var ck = el.getAttribute('data-color'), cp = values[ck]; values[ck] = el.value; return enqueueSave(ck, el.value, cp); }
    if (el.hasAttribute('data-ta')) { var ak = el.getAttribute('data-ta'), ap = values[ak]; values[ak] = el.value; enqueueSave(ak, el.value, ap); return refreshChrome(); }
    if (el.hasAttribute('data-pal-name')) { var pn = (values.palettes_list || []).slice(), pi = +el.getAttribute('data-pal-name'), pprev = values.palettes_list; if (pn[pi]) { pn[pi] = Object.assign({}, pn[pi], { name: el.value }); values.palettes_list = pn; enqueueSave('palettes_list', pn, pprev); } return; }
    if (el.hasAttribute('data-pal-color')) { var pc = (values.palettes_list || []).slice(), parts = el.getAttribute('data-pal-color').split(':'), pj = +parts[0], pcprev = values.palettes_list; if (pc[pj]) { var row = Object.assign({}, pc[pj]); row[parts[1]] = el.value; pc[pj] = row; values.palettes_list = pc; enqueueSave('palettes_list', pc, pcprev); } return; }
    if (el.hasAttribute('data-sel')) {
      var sf = byId[el.getAttribute('data-sel')], val = el.value;
      if (val !== sf['default'] && warnings(sf).length) { el.value = values[sf.id]; return confirmBox(T('قبل از فعال‌سازی'), warnings(sf), T('متوجه شدم، فعال شود'), function () { commitChange(sf, val); }); }
      return commitChange(sf, val);
    }
    if (el.hasAttribute('data-num')) { var id = el.getAttribute('data-num'), def = findDef(id), n = parseInt(el.value, 10); if (isNaN(n)) n = def['default']; n = Math.max(def.min, Math.min(def.max, n)); el.value = n; var np = values[id]; values[id] = n; enqueueSave(id, n, np); refreshChrome(); }
  });

  root.addEventListener('input', function (e) { if (e.target.id === 'mb-q') { query = e.target.value; render(); } });

  /* ───── درگ‌دراپ منوها ───── */
  var dragKey = null;
  root.addEventListener('dragstart', function (e) { var el = e.target.closest && e.target.closest('[data-drag]'); if (!el) return; dragKey = el.getAttribute('data-drag'); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', dragKey); } catch (x) {} el.classList.add('dragging'); });
  root.addEventListener('dragend', function () { dragKey = null; root.querySelectorAll('.dragging,.drop-hint').forEach(function (n) { n.classList.remove('dragging', 'drop-hint'); }); });
  root.addEventListener('dragover', function (e) { var el = e.target.closest && e.target.closest('[data-drop]'); if (!el || !dragKey) return; e.preventDefault(); e.dataTransfer.dropEffect = 'move'; root.querySelectorAll('.drop-hint').forEach(function (n) { n.classList.remove('drop-hint'); }); el.classList.add('drop-hint'); });
  root.addEventListener('drop', function (e) {
    var el = e.target.closest && e.target.closest('[data-drop]'); if (!el || !dragKey) return;
    e.preventDefault();
    var target = el.getAttribute('data-drop'), key = dragKey; dragKey = null;
    if (key === target) return;
    var ord = JSON.parse(JSON.stringify(values.menus_order || { seq: [], move: {} })); ord.seq = ord.seq || []; ord.move = ord.move || {};
    var isChild = key.indexOf('s:') === 0;
    if (target === 'root') { if (isChild) ord.move[key] = 'root'; else return; }
    else if (isChild) { if (target.indexOf('m:') !== 0) return; ord.move[key] = target; }
    else { var display = menuDisplayList().map(function (m) { return m.key; }); var from = display.indexOf(key), to = display.indexOf(target); if (from < 0 || to < 0) return; display.splice(from, 1); display.splice(to, 0, key); ord.seq = display; }
    var prev = values.menus_order; values.menus_order = ord; enqueueSave('menus_order', ord, prev); render();
  });

  /* ───── راهنما ───── */
  function showTip(el) {
    tipbox.textContent = el.getAttribute('data-tip'); tipbox.hidden = false;
    var r = el.getBoundingClientRect(), w = tipbox.offsetWidth, h = tipbox.offsetHeight;
    var left = Math.max(8, Math.min(r.right - w + 10, window.innerWidth - w - 8));
    var top = r.top - h - 9; if (top < 90) top = r.bottom + 9;
    tipbox.style.left = left + 'px'; tipbox.style.top = top + 'px';
  }
  root.addEventListener('mouseover', function (e) { var tip = e.target.closest && e.target.closest('[data-tip]'); if (tip) showTip(tip); });
  root.addEventListener('mouseout', function (e) { if (e.target.closest && e.target.closest('[data-tip]')) tipbox.hidden = true; });
  root.addEventListener('focusin', function (e) { var tip = e.target.closest && e.target.closest('[data-tip]'); if (tip) showTip(tip); });
  root.addEventListener('focusout', function () { tipbox.hidden = true; });
  window.addEventListener('scroll', function () { tipbox.hidden = true; }, true);
  document.addEventListener('keydown', function (e) { var tag = (document.activeElement && document.activeElement.tagName) || ''; if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(tag)) { e.preventDefault(); var q = document.getElementById('mb-q'); if (q) q.focus(); } });

  if (D.update && D.update.stale) {
    post('mb_update_check').then(function (d) { if (d && d.update) { D.update = d.update; var r = root.querySelector('.mb-top-r'); if (r) { var old = r.querySelector('.mb-upd'); if (old) old.remove(); var th = r.querySelector('#mb-theme'); if (th) th.insertAdjacentHTML('beforebegin', updateBtn()); } } }).catch(function () {});
  }
  var h = (location.hash || '').replace('#', '');
  if (h && catOf(h)) route = h;
  render();
})();