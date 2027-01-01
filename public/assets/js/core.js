/* =====================================================================
   Safer Cruise — core.js (load on every page, after data.js)
   ---------------------------------------------------------------------
   1. Icons            6. Booking session + favourites
   2. Helpers          7. Layout: header, footer, drawer, WhatsApp
   3. Data access      8. Behaviours: dropdown, modal, accordion, tabs, toast
   4. Pricing engine   9. Shared components: sailing card, stars, counter, terms
   5. Storage         10. Boot
   ===================================================================== */
(function () {
  'use strict';
  const D = window.SC_DATA;
  const SC = (window.SC = {});

  /* ------------------------------------------------------------------
     1. ICONS — inline SVG (Lucide-style). Use in HTML as:
        <i data-icon="ship" class="w-5 h-5"></i>   or   SC.icon('ship')
     ------------------------------------------------------------------ */
  const P = {
    menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
    x: '<path d="M18 6 6 18M6 6l12 12"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
    calendar: '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    moon: '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
    users: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    pin: '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>',
    anchor: '<circle cx="12" cy="5" r="3"/><path d="M12 22V8M5 12H2a10 10 0 0 0 20 0h-3"/>',
    ship: '<path d="M2 21c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1s1.2 1 2.5 1c2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M19.4 20A11.6 11.6 0 0 0 21 14l-9-4-9 4c0 2.9.9 5.3 2.8 7.8"/><path d="M19 13V7a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v6M12 10v4M12 2v3"/>',
    'chevron-down': '<path d="m6 9 6 6 6-6"/>',
    'chevron-left': '<path d="m15 18-6-6 6-6"/>',
    'chevron-right': '<path d="m9 18 6-6-6-6"/>',
    star: '<path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/>',
    heart: '<path d="M19 14c1.5-1.5 3-3.2 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.8 0-3 .5-4.5 2-1.5-1.5-2.7-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4 3 5.5l7 7z"/>',
    check: '<path d="M20 6 9 17l-5-5"/>',
    shield: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
    lock: '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
    headset: '<path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3"/>',
    award: '<circle cx="12" cy="8" r="6"/><path d="M15.5 13 17 22l-5-3-5 3 1.5-9"/>',
    filter: '<path d="M22 3H2l8 9.5V19l4 2v-8.5z"/>',
    grid: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
    list: '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    bed: '<path d="M2 4v16M2 8h18a2 2 0 0 1 2 2v10M2 17h20M6 8v9"/>',
    size: '<path d="M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3"/>',
    sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
    info: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
    phone: '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
    mail: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    chat: '<path d="M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 21l2.1-5.6A8.4 8.4 0 1 1 21 11.5z"/>',
    utensils: '<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2M7 2v20M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/>',
    coffee: '<path d="M17 8h1a4 4 0 1 1 0 8h-1M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4zM6 2v2M10 2v2M14 2v2"/>',
    music: '<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>',
    smile: '<circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2M9 9h.01M15 9h.01"/>',
    droplet: '<path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5S5 13 5 15a7 7 0 0 0 7 7z"/>',
    waves: '<path d="M2 6c.6.5 1.2 1 2.5 1C7 7 7 5 9.5 5s2.4 2 5 2 2.5-2 5-2c1.3 0 1.9.5 2.5 1M2 12c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2s2.4 2 5 2 2.5-2 5-2c1.3 0 1.9.5 2.5 1M2 18c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2s2.4 2 5 2 2.5-2 5-2c1.3 0 1.9.5 2.5 1"/>',
    flower: '<path d="M12 22c4-2 7-5.5 7-10-3 0-5.5 1.5-7 4-1.5-2.5-4-4-7-4 0 4.5 3 8 7 10zM12 16V9"/><circle cx="12" cy="6" r="3"/>',
    bag: '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4zM3 6h18M16 10a4 4 0 0 1-8 0"/>',
    crown: '<path d="m2 4 3 12h14l3-12-6 7-4-7-4 7-6-7zM5 20h14"/>',
    globe: '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
    'arrow-left': '<path d="M19 12H5M12 19l-7-7 7-7"/>',
    'arrow-right': '<path d="M5 12h14M12 5l7 7-7 7"/>',
    card: '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
    download: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
    chart: '<path d="M3 3v18h18M8 17v-5M13 17V8M18 17v-9"/>',
    printer: '<path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
    home: '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
    ticket: '<path d="M3 7v2a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2zM13 5v2M13 17v2M13 11v2"/>',
    sliders: '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
    logout: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    minus: '<path d="M5 12h14"/>',
    alert: '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01"/>',
    external: '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14 21 3"/>',
    clock: '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
    tag: '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8z"/><path d="M7 7h.01"/>',
    eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    pulse: '<path d="M19 14c1.5-1.5 3-3.2 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.8 0-3 .5-4.5 2-1.5-1.5-2.7-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4 3 5.5l7 7z"/><path d="M3.2 12h4.3l1.5-3 3 6 1.5-3h7.3"/>',
    buoy: '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/><path d="m4.9 4.9 4.3 4.3M14.8 14.8l4.3 4.3M14.8 9.2l4.3-4.3M4.9 19.1l4.3-4.3"/>',
    edit: '<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
    bell: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.9 1.9 0 0 0 3.4 0"/>',
    route: '<circle cx="6" cy="19" r="3"/><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/>',
    image: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/>',
    file: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
    upload: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
    sort: '<path d="m3 16 4 4 4-4M7 20V4M21 8l-4-4-4 4M17 4v16"/>'
  };
  SC.icon = (name, cls = 'w-5 h-5', filled = false) =>
    `<svg class="${cls}" viewBox="0 0 24 24" fill="${filled ? 'currentColor' : 'none'}" stroke="currentColor" stroke-width="${filled ? 0 : 1.8}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${P[name] || ''}</svg>`;
  SC.hydrateIcons = (root = document) => {
    root.querySelectorAll('i[data-icon]').forEach((el) => {
      el.outerHTML = SC.icon(el.dataset.icon, el.getAttribute('class') || 'w-5 h-5', el.hasAttribute('data-filled'));
    });
  };

  /* ------------------------------------------------------------------
     2. HELPERS
     ------------------------------------------------------------------ */
  SC.$ = (s, r = document) => r.querySelector(s);
  SC.$$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  SC.esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // Amounts are USD; shown in the visitor's currency (header USD / EGP switch), e.g. $2,310 or EGP 115,500.
  // Laravel: SC_DATA.exchangeRate / displaySymbol from App\Services\CurrencyService (1 and $ for USD)
  // An Arabic currency word ("جنيه مصري ") comes after the number, as Arabic reads: "93,134 جنيه مصري", the whole
  // isolated right to left (U+2067 … U+2069) and the signed number left to right, so the parts never swap places
  // in a sentence or an equation. html: the currency word smaller than the number (.money-cur).
  SC.moneyAt = (n, rate, symbol, html = false) => {
    const v = Math.round(n * (rate || 1));
    const sym = symbol ?? D.currencySymbol;
    const num = Math.abs(v).toLocaleString('en-US');
    // "$" sticks to the number; a currency word ("EGP ", "جنيه مصري ") has a space, and in HTML may be set smaller.
    // The words never split ("جنيه" / "مصري"); in HTML a narrow card may still put the word under the number.
    const word = sym.trim().replace(/ /g, '\u00a0');
    const spaced = word !== sym;
    const cur = html && spaced ? `<span class="money-cur">${SC.esc(word)}</span>` : word;
    if (/[\u0600-\u06FF]/.test(sym)) return `\u2067${v < 0 ? `\u2066−${num}\u2069` : num}${html ? ' ' : '\u00a0'}${cur}\u2069`;
    return `${v < 0 ? '−' : ''}${cur}${spaced ? (html ? '\u00a0' : ' ') : ''}${num}`;
  };
  SC.money = (n) => SC.moneyAt(n, D.exchangeRate, D.displaySymbol);
  // For HTML: the currency word ("EGP", "جنيه مصري") a size smaller than the number
  SC.moneyHtml = (n) => SC.moneyAt(n, D.exchangeRate, D.displaySymbol, true);
  SC.parseDate = (iso) => { const [y, m, d] = iso.split('-').map(Number); return new Date(y, m - 1, d); };
  SC.toISO = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  SC.addDays = (iso, n) => { const d = SC.parseDate(iso); d.setDate(d.getDate() + n); return SC.toISO(d); };
  // Laravel: dates in the page language (lang/*/site.php date_locale: en-GB, or Arabic months with Western digits)
  SC.fmtDate = (iso, opts = { day: 'numeric', month: 'short', year: 'numeric' }) => SC.parseDate(iso).toLocaleDateString(SC.t('date_locale'), opts);
  SC.fmtMonth = (key) => SC.parseDate(key + '-01').toLocaleDateString(SC.t('date_locale'), { month: 'long', year: 'numeric' });
  SC.params = () => new URLSearchParams(location.search);
  SC.plural = (n, one, many) => `${n} ${n === 1 ? one : many || one + 's'}`;
  SC.daysUntil = (iso) => Math.ceil((SC.parseDate(iso) - new Date().setHours(0, 0, 0, 0)) / 864e5);
  /* Step 59, booking cutoff (App\Models\Sailing::bookingCutoffDate()): bookings on a sailing close at 00:00 Cairo time
     on the day before it departs, whatever the visitor's own timezone. bookingCutoff() = the last closed departure
     date (tomorrow in Cairo); bookingOpen(iso) = the sailing can still be booked. The server sends only open sailings;
     this drops one when the page stays open past midnight in Cairo (the server refuses it anyway). */
  SC.bookingCutoff = () => {
    let today;
    try { today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Cairo', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date()); } catch (e) { today = null; }
    return SC.addDays(/^\d{4}-\d{2}-\d{2}$/.test(today || '') ? today : SC.toISO(new Date()), 1);
  };
  SC.bookingOpen = (iso) => !!iso && iso > SC.bookingCutoff();
  /* Step 63, deposit (App\Services\DepositPlan::isEligible()): a sailing can be booked with a deposit while it departs
     more than SC_DATA.deposit.minDays (90) days after today's date in Cairo, on dates only. Worked out in the page,
     so the cards' "Deposit available" badge goes away by itself once the sailing is 90 days away or less. */
  SC.cairoToday = () => {
    let today = null;
    try { today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Cairo', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date()); } catch (e) { today = null; }
    return /^\d{4}-\d{2}-\d{2}$/.test(today || '') ? today : (D.deposit && D.deposit.today) || SC.toISO(new Date());
  };
  SC.depositAvailable = (iso) => {
    const dep = D.deposit;
    if (!dep || !dep.enabled || !/^\d{4}-\d{2}-\d{2}$/.test(iso || '')) return false;
    return Math.round((SC.parseDate(iso) - SC.parseDate(SC.cairoToday())) / 864e5) > dep.minDays;
  };

  /* ---------- Date fields (step 56) ----------
     Every date field of the website (the catalog's "Departing on or after", the date of birth on the booking page and
     in the account) is a flatpickr calendar, loaded by partials/date-picker.blade.php, instead of the browser's own
     <input type="date">. That one shows the browser's order, placeholder and icon (mm/dd/yyyy in English under the
     Arabic words, the icon over "يوم"), and iPhones fill it in their own way (2026/13/12). Here:
     - the field (`el`) keeps yyyy-mm-dd (flatpickr dateFormat Y-m-d): what the page scripts and the server read;
     - the box the visitor sees (flatpickr's altInput, id "<id>-shown") shows "12 / 12 / 2026" (altFormat d / m / Y),
       placeholder "dd / mm / yyyy" or "يوم / شهر / سنة" (site.date_picker.placeholder). It is dir="ltr" in both
       languages, so day, month and year never swap places, and right-aligned in Arabic (theme.css .date-box);
     - the calendar icon sits on the right, with the field's padding kept clear for it (theme.css), never over text;
     - phones get this calendar too (disableMobile), never iOS's own picker; month and year are dropdowns. On a touch
       screen the box takes no typing (no keyboard over the calendar, no zoom); elsewhere "12/12/1990" can be typed.
     Options: min / max (yyyy-mm-dd), onClose(). Changes reach the field as 'change' + 'input' events (flatpickr).
     Returns the flatpickr instance, or null when flatpickr didn't load (the field then stays a plain text box). */
  SC.datePicker = (el, { min, max, onClose } = {}) => {
    if (!el || !window.flatpickr) return null;
    if (!el.parentElement.classList.contains('date-box')) {
      const box = document.createElement('div');
      box.className = 'date-box';
      el.before(box); box.append(el);
    }
    el.type = 'text';
    el.insertAdjacentHTML('afterend', SC.icon('calendar', 'date-icon'));
    // Typed dates: 12/12/1990, 12-12-1990, 12 / 12 / 1990, 12121990, also in Arabic-Indic digits (١٢/١٢/١٩٩٠);
    // yyyy-mm-dd from the field and the options. A day that doesn't exist (31/02) is refused, not moved on.
    const parse = (s) => {
      const txt = String(s).trim().replace(/[٠-٩۰-۹]/g, (c) => c.charCodeAt(0) % 16);
      const iso = txt.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
      const dmy = txt.match(/^(\d{1,2})\D+(\d{1,2})\D+(\d{4})$/) || txt.match(/^(\d{2})(\d{2})(\d{4})$/);
      if (!iso && !dmy) return undefined;
      const [y, m, d] = iso ? [iso[1], iso[2], iso[3]].map(Number) : [dmy[3], dmy[2], dmy[1]].map(Number);
      const date = new Date(y, m - 1, d);
      return date.getFullYear() === y && date.getMonth() === m - 1 && date.getDate() === d ? date : undefined;
    };
    const ar = SC.lang() === 'ar';
    let yearSel = null; // the year dropdown, made below
    const fp = window.flatpickr(el, {
      dateFormat: 'Y-m-d', altInput: true, altFormat: 'd / m / Y', altInputClass: el.className,
      parseDate: parse, errorHandler: () => {}, // a mistyped date just leaves the field empty
      allowInput: !matchMedia('(pointer: coarse)').matches, disableMobile: true,
      minDate: min || null, maxDate: max || null, monthSelectorType: 'dropdown',
      locale: ar && window.flatpickr.l10ns.ar ? 'ar' : 'default', position: ar ? 'auto right' : 'auto left',
      onYearChange: (_, __, f) => syncYear(f), onMonthChange: (_, __, f) => syncYear(f), onOpen: (_, __, f) => syncYear(f),
      onClose: () => onClose && onClose()
    });
    const shown = fp.altInput;
    Object.assign(shown, { id: `${el.id}-shown`, dir: 'ltr', autocomplete: 'off', placeholder: el.placeholder || SC.t('date_picker.placeholder') });
    const label = el.id && document.querySelector(`label[for="${el.id}"]`);
    if (label) label.htmlFor = shown.id;
    /* The year: a dropdown (like the month) instead of flatpickr's small number box, whose arrows phones don't show and
       which only takes a typed year. Past dates (birth) newest year first, future dates (departures) soonest first. */
    const yearBox = fp.yearElements[0]?.closest('.numInputWrapper');
    if (yearBox) {
      const now = new Date().getFullYear();
      const hi = fp.config.maxDate ? fp.config.maxDate.getFullYear() : now + 5;
      const lo = fp.config.minDate ? fp.config.minDate.getFullYear() : now - 120;
      yearSel = document.createElement('select');
      yearSel.className = 'flatpickr-yearSelect';
      yearSel.setAttribute('aria-label', SC.t('date_picker.year'));
      const years = Array.from({ length: hi - lo + 1 }, (_, i) => lo + i);
      (hi <= now ? years.reverse() : years).forEach((y) => yearSel.add(new Option(String(y), String(y))));
      yearSel.addEventListener('change', () => { fp.changeYear(Number(yearSel.value)); syncYear(fp); });
      yearBox.style.display = 'none';
      yearBox.after(yearSel);
    }
    function syncYear(f) { if (yearSel) yearSel.value = String(f.currentYear); }
    syncYear(fp);
    return fp;
  };
  // The box a date field shows (flatpickr's altInput) or the field itself: where focus and error marks go
  SC.shownField = (el) => el?._flatpickr?.altInput || el;

  /* Laravel: fixed website words from lang/{en,ar}/site.php (SC_DATA.i18n). The language is <html lang>,
     switched by the header's عربي button; listen for 'sc:lang' to redraw script-built text. */
  SC.lang = () => (document.documentElement.lang === 'ar' ? 'ar' : 'en');
  /* Port / country for display: "Safaga, Egypt" → "سفاجا، مصر" in Arabic (SC_DATA.portNames). Routes,
     filters and URLs keep the English names, which are the keys. */
  SC.port = (p) => String(p ?? '').split(', ').map((x) => (D.portNames || {})[x] || x).join(SC.lang() === 'ar' ? '، ' : ', ');
  SC.t = (key, replace = {}) => {
    const get = (lang) => key.split('.').reduce((o, k) => (o == null ? undefined : o[k]), (D.i18n || {})[lang]);
    const s = get(SC.lang()) ?? get('en') ?? key;
    return typeof s === 'string' ? Object.entries(replace).reduce((t, [k, v]) => t.replaceAll(`:${k}`, v), s) : s;
  };
  /* Plural form in Laravel's trans_choice format: "{1} one|[2,10] few|[11,*] many" or "one|many" */
  SC.tc = (key, n, replace = {}) => {
    const parts = String(SC.t(key)).split('|');
    let text = parts.length === 2 && !/^\s*[[{]/.test(parts[0]) ? parts[n === 1 ? 0 : 1] : parts[parts.length - 1];
    for (const p of parts) {
      const m = p.match(/^\s*(?:\{(\d+)\}|\[(\d+),(\d+|\*)\])\s*([\s\S]*)$/);
      if (m && (m[1] !== undefined ? n === +m[1] : n >= +m[2] && (m[3] === '*' || n <= +m[3]))) { text = m[4]; break; }
    }
    return Object.entries({ count: n, ...replace }).reduce((t, [k, v]) => t.replaceAll(`:${k}`, v), text.trim());
  };

  /* Laravel: named routes injected by the layout (SC_DATA.routes), e.g. SC.route('details', { cruise: 'red-sea-discovery' }) */
  SC.route = (name, params = {}) => Object.entries(params).reduce(
    (url, [k, v]) => url.replace(`__${k}__`, encodeURIComponent(v)), (D.routes || {})[name] || '#');
  /* JSON request with the CSRF token. Resolves to { ok, status, data }.
     PUT/PATCH/DELETE go out as POST + X-HTTP-Method-Override (Laravel routes them as the real method):
     IIS on the live server answers real PUT/DELETE with 405. */
  SC.api = async (method, url, body) => {
    const override = method !== 'GET' && method !== 'POST';
    const res = await fetch(url, {
      method: override ? 'POST' : method,
      headers: {
        'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        ...(override ? { 'X-HTTP-Method-Override': method } : {})
      },
      body: body === undefined ? undefined : JSON.stringify(body),
      credentials: 'same-origin'
    });
    let data = null; try { data = await res.json(); } catch (e) { /* empty body */ }
    return { ok: res.ok, status: res.status, data };
  };
  /* First validation message from a Laravel 422 response */
  SC.apiError = (r, fallback = SC.t('ui.error')) =>
    (r.data && r.data.errors && Object.values(r.data.errors)[0]?.[0]) || (r.data && r.data.message) || fallback;

  /* Age at a reference date (the departure date), in whole years and months. */
  SC.ageAt = (dobISO, refISO) => {
    const b = SC.parseDate(dobISO), r = SC.parseDate(refISO);
    let months = (r.getFullYear() - b.getFullYear()) * 12 + (r.getMonth() - b.getMonth());
    if (r.getDate() < b.getDate()) months -= 1;
    return { years: Math.floor(months / 12), months };
  };
  /* Returns null when the DOB fits the band, else a message explaining the fix.
     Laravel: words from lang/{en,ar}/site.php → booking.errors (App\Services\AgeBandValidator uses the same keys). */
  SC.checkBand = (band, dobISO, refISO) => {
    const e = (key, r) => SC.t(`booking.errors.${key}`, r);
    if (!dobISO) return e('dob_required');
    if (SC.parseDate(dobISO) > new Date()) return e('dob_future');
    const { years, months } = SC.ageAt(dobISO, refISO);
    const B = D.ageBands[band];
    if (band === 'adult' && years < B.minYears) return e('dob_adult', { min: B.minYears });
    if (band === 'child' && (years < B.minYears || years > B.maxYears)) return e('dob_child', { min: B.minYears, max: B.maxYears });
    // Infants: at least minMonths (6) and under maxMonthsExclusive (24) whole months on the departure date
    if (band === 'infant' && (months < B.minMonths || months >= B.maxMonthsExclusive)) {
      const maxYears = Math.floor(B.maxMonthsExclusive / 12);
      return SC.tc('booking.errors.dob_infant', maxYears, { min: B.minMonths, max: maxYears });
    }
    return null;
  };
  /* Laravel (step 25): mobile number with a flag + country-code picker, like safer.travel (intl-tel-input 17.0.19,
     loaded by partials/phone-widget.blade.php; every country). input = the number field; dial = the saved code
     ("+966"); onCountry(dial, iso2) runs when the guest picks a country. Countries sharing a code (+1) open on the
     main one. Returns { setDial(dial) }, or null if the library didn't load (the field still works for the number). */
  SC.phoneWidget = (input, dial, onCountry) => {
    if (!input || !window.intlTelInput) return null;
    const cfg = D.phone || {};
    const all = window.intlTelInputGlobals.getCountryData();
    const isoFor = (d) => all.filter((c) => '+' + c.dialCode === d).sort((a, b) => (a.priority || 0) - (b.priority || 0))[0]?.iso2;
    const iti = window.intlTelInput(input, {
      initialCountry: isoFor(dial) || cfg.initialCountry || 'eg',
      preferredCountries: cfg.preferredCountries || [],
      separateDialCode: true,
      autoPlaceholder: 'off',
      // Short entries ("SA +966") instead of full country names, so the list stays narrow, one line per country
      localizedCountries: Object.fromEntries(all.map((c) => [c.iso2, c.iso2.toUpperCase()])),
    });
    input.addEventListener('countrychange', () => {
      const c = iti.getSelectedCountryData();
      if (c && c.dialCode) onCountry('+' + c.dialCode, c.iso2);
    });
    const c = iti.getSelectedCountryData();
    if (c && c.dialCode) onCountry('+' + c.dialCode, c.iso2);
    return { setDial: (d) => { const iso = isoFor(d); if (iso) iti.setCountry(iso); } };
  };

  /* Traveller-form values are stored in English (the server checks them); shown in the page language */
  SC.genderLabel = (g) => SC.t(`genders.${g}`);
  SC.natLabel = (n) => ((SC.t('nationalities') || {})[n]) || n;

  /* ------------------------------------------------------------------
     3. DATA ACCESS
     ------------------------------------------------------------------ */
  SC.getCruise = (id) => D.cruises.find((c) => c.id === id);
  SC.getCabin = (id) => D.cabins.find((c) => c.id === id);
  SC.getShip = (id) => D.ships.find((s) => s.id === id);
  SC.cabinsSorted = () => [...D.cabins].sort((a, b) => a.order - b.order);
  SC.findSailing = (sid) => {
    for (const c of D.cruises) { const s = c.sailings.find((x) => x.id === sid); if (s) return { cruise: c, sailing: s }; }
    return null;
  };
  /* Flattened "view model" for one departure — what cards and filters use. */
  SC.sailingView = (c, s) => {
    const priced = SC.cabinsSorted().filter((cab) => (s.prices || {})[cab.id]);
    const available = priced.filter((cab) => !(s.soldOut || []).includes(cab.id));
    // Every cabin sold out: the card still shows the price (from all its cabins), marked sold out
    const allSoldOut = priced.length > 0 && !available.length;
    const fromIds = (allSoldOut ? priced : available).map((cab) => cab.id);
    const fromPrice = SC.fromPrice(c, s, fromIds);
    // Before the offers (step 26): shown struck through when an offer lowers the price
    const fromBefore = SC.fromPrice(c, s, fromIds, false);
    return {
      fromBefore, offers: s.offers || [],
      key: s.id, cruiseId: c.id, sailingId: s.id, name: c.name, ship: SC.getShip(c.shipId).name,
      nights: c.nights, days: c.nights + 1, departure: s.departure, returnDate: SC.addDays(s.departure, c.nights),
      departurePort: c.departurePort, arrivalPort: c.arrivalPort, route: c.route, tags: c.tags,
      rating: c.rating, reviews: c.reviews, popularity: c.popularity, image: c.image,
      soldOut: s.soldOut || [], availableCabins: available.map((x) => x.id), allSoldOut, fromPrice, cruise: c, sailing: s
    };
  };
  SC.allSailings = () => D.cruises.flatMap((c) => c.sailings.map((s) => SC.sailingView(c, s)))
    .filter((v) => SC.bookingOpen(v.departure))
    // Closest departure first; sailings on the same day keep the cruise order sent by the server (as in the admin)
    .sort((a, b) => a.departure.localeCompare(b.departure));
  SC.allPorts = () => [...new Set(D.cruises.flatMap((c) => c.route.map((p) => p.split(',')[0])))].filter((p) => p !== 'At sea');

  /* ------------------------------------------------------------------
     4. PRICING ENGINE — tiered occupancy (same rules as App\Services\PricingService)
     Each Sailing × Cabin has three cabin prices for the whole cruise, set in Admin → Sailings:
       single = 1 paying guest · double = 2 paying guests · extra = the 3rd guest (adult or child)
     Infants are free, but they count towards the cabin limit (see SC.guestLimits below).
     Total = fare lines + fees − discount. Cabin prices include VAT; fees = port & departure taxes, SC_DATA.portTax
     (USD, Admin → Port taxes) × paying guests (adults + children, infants pay none), never discounted.
     The server recalculates it when the booking is confirmed.
     ------------------------------------------------------------------ */
  const r5 = (n) => Math.round(n / 5) * 5;
  SC.prices = (cruise, sailing, cabinId) => {
    const p = (sailing.prices || {})[cabinId] || { single: 0, double: 0, extra: 0 };
    // Signed-in agents: "prices" are agent prices; the public ones and the percent come with them (App\Services\AgentPricing)
    const pub = (sailing.publicPrices || {})[cabinId];
    const agent = pub ? { public: { ...pub, infant: 0 }, agentPercent: (sailing.agentPercent || {})[cabinId] || 0 } : {};
    // perPerson: the "From, per person" figure on cards, for two guests sharing
    return { single: p.single, double: p.double, extra: p.extra, infant: 0, perPerson: p.double / 2, ...agent };
  };
  // Same shape as PricingService::agentSaving(): percent is null when the cabins of a booking had different rates
  SC.agentSaving = (percent, publicFare, fare) => ({ percent, publicFare, saving: Math.round((publicFare - fare) * 100) / 100 });
  /* "From, per person" (step 17): the lowest Double price ÷ 2 among the given cabin types. Cabins without a Double
     price (0) are skipped unless no cabin has one, so a card never says "From $0". Same as Sailing::fromPrice(). */
  // Laravel (step 26): with a fare offer on the sailing, the figure is after the offer (two adults sharing ÷ 2,
  // through SC.quoteRooms); withOffers = false gives the price before it (struck through on cards)
  SC.fromPrice = (cruise, sailing, cabinIds, withOffers = true) => {
    const all = cabinIds.map((id) => ({ id, raw: SC.prices(cruise, sailing, id).perPerson }));
    const priced = all.filter((x) => x.raw > 0);
    const pick = priced.length ? priced : all;
    if (!pick.length) return Infinity;
    // Offers that change two adults sharing a cabin
    const fareOffer = withOffers && (sailing.offers || []).some((o) => ['fare', 'free_nights', 'upgrade', 'second_guest'].includes(o.target));
    const value = (x) => (fareOffer && x.raw > 0
      ? ((q) => (q.total - q.fees) / 2)(SC.quoteRooms({ cruise, sailing, rooms: [{ cabinId: x.id, guests: { adult: 2, child: 0, infant: 0 } }] })) // fare only, no port taxes
      : x.raw);
    return Math.min(...pick.map(value));
  };
  /* 1 paying guest → single; 2 → double; 3 → double + extra; infants free */
  SC.fareLines = (prices, guests) => {
    const paying = (guests.adult || 0) + (guests.child || 0);
    const line = (band, unit, qty) => ({ band, label: SC.t(`pricing.${band}`), unit, qty, total: unit * qty });
    return [
      paying === 1 && line('single', prices.single, 1),
      paying >= 2 && line('double', prices.double, 1),
      paying > 2 && line('extra', prices.extra, paying - 2),
      guests.infant > 0 && line('infant', 0, guests.infant)
    ].filter(Boolean);
  };
  // publicOnly: an offer replaces the agent commission (SC.selectOffers), so the cabin is priced at the public prices
  SC.quote = ({ cruise, sailing, cabinId, guests, promoCode, publicOnly }) => {
    let prices = SC.prices(cruise, sailing, cabinId);
    if (publicOnly && prices.public) prices = { ...prices.public, perPerson: prices.public.double / 2 };
    const bands = ['adult', 'child', 'infant'];
    const lines = SC.fareLines(prices, guests);
    const fare = lines.reduce((s, l) => s + l.total, 0);
    const portTax = D.portTax || 0;
    const fees = cents(portTax * ((guests.adult || 0) + (guests.child || 0))); // port & departure taxes
    const found = promoCode && D.promos[promoCode.toUpperCase()];
    // A code below its minimum booking amount takes nothing off (step 48)
    const promo = found && fare + 0.005 >= (found.minAmount || 0) ? found : null;
    const discount = SC.promoDiscount(promo, fare);
    const agent = prices.agentPercent ? SC.agentSaving(prices.agentPercent, SC.fareLines(prices.public, guests).reduce((s, l) => s + l.total, 0), fare) : null;
    return { prices, lines, fare, fees, portTax, discount, promo: promo ? { code: promoCode.toUpperCase(), ...promo } : null, agent, total: fare + fees - discount, count: bands.reduce((s, b) => s + (guests[b] || 0), 0) };
  };
  // Laravel: percent codes are rounded to $5; fixed codes take at most the fare (PricingService::discount). value is
  // always USD: an EGP code comes already converted at today's rate (POST /booking/promo, PromoCode::toScript)
  /* Step 58: where a promo code works (its "scope" from POST /booking/promo, PromoCode::conditionsForScript(); null =
     everywhere), checked as PromoCode::conditionsRefusal(): its cruises (slugs) or sailings (codes), sailing window,
     lengths, departure ports, and every cabin one of its types. Null when it works here, else the reason
     ('promo_not_for_sailing' / 'promo_not_for_cabin', keys of booking.errors). */
  SC.promoConditionsRefusal = (promo, cruise, sailing, rooms = []) => {
    const s = promo && promo.scope;
    if (!s || !cruise || !sailing) return null;
    if ((s.cruises || s.sailings) && !((s.cruises || []).includes(cruise.id) || (s.sailings || []).includes(sailing.id))) return 'promo_not_for_sailing';
    if ((s.from && sailing.departure < s.from) || (s.until && sailing.departure > s.until)) return 'promo_not_for_sailing';
    if (s.nights && !s.nights.includes(Number(cruise.nights))) return 'promo_not_for_sailing';
    if (s.ports && !s.ports.includes(cruise.departurePort)) return 'promo_not_for_sailing';
    const cabins = rooms.map((r) => r.cabinId).filter(Boolean);
    if (s.cabins && cabins.length && !cabins.every((c) => s.cabins.includes(c))) return 'promo_not_for_cabin';
    return null;
  };
  SC.promoDiscount = (promo, fare) => (!promo ? 0 : promo.type === 'fixed' ? Math.min(promo.value, fare) : r5(fare * promo.value / 100));
  /* Laravel (step 26): time-limited offers, Admin → Pricing & offers → Offers. sailing.offers holds the live offers of
     this sailing for this visitor (customer or agent, ScDataPresenter); the rest is PricingService::selectOffers() /
     quoteBooking():
       choice     per cabin, among offers fitting its cabin type and the nationalities of its travellers, in this
                  order: the most specific (sailing → cruise → every cruise), then the newest
                  — offers of one kind add up, one after the other on what is left: every fare, 3rd guest (3 paying
                  guests), single (1 paying guest) and 2nd guest (2+ paying guests) offer, and per paying guest with a
                  date of birth every age offer (their age on the departure date, their nationality); one upgrade
                  (its cabin priced on the sailing) and one free-nights offer
       amounts    upgrade: F − the same guests' fare in the cheaper cabin; fare: of what is left; free nights: what is
                  left × free nights ÷ nights → fraction left k; 3rd guest: the extra line × k; single:
                  (single − double ÷ 2) × k; 2nd guest: double ÷ 2 × k; age: the guest's own price
                  (SC.guestPrice) × k, less what the offers before took from that guest. Fixed: per cabin or per
                  guest; free: all of it; fixed price: what is above the value.
       per offer  summed, rounded to the cent, capped at maxDiscount
       promo      on fare − offers, only if every offer used is combinable
     An offer with replaceAgent prices an agent's booking at the public prices (no commission). */
  const cents = (n) => Math.floor(n * 100 + 0.5) / 100;
  // Most specific first, then the newest (PricingService::selectOffers); bestOffer: the first of them
  const orderOffers = (list) => [...list].sort((a, b) => b.level - a.level || b.id - a.id);
  const bestOffer = (list) => orderOffers(list)[0] || null;
  SC.offerAmount = (o, base, units = 1) => (base <= 0 ? 0
    : o.type === 'free' ? base
    : o.type === 'fixed' ? Math.min(o.value * units, base)
    : o.type === 'fixed_price' ? Math.max(0, base - o.value * units)
    : base * o.value / 100);
  const fitsNationalities = (o, list) => {
    if (!o.nationalities) return true;
    const given = list.filter(Boolean);
    return given.length > 0 && given.every((n) => o.nationalities.includes(n));
  };
  // rooms[].travellers: { 'adult-1': { dob, nationality }, … } of that cabin (optional: until the travellers are
  // entered, offers by age or nationality wait)
  SC.selectOffers = (sailing, rooms) => {
    const offers = sailing.offers || [];
    const cabins = rooms.map((r) => {
      const travellers = r.travellers || {};
      const here = offers.filter((o) => !o.cabins || o.cabins.includes(r.cabinId));
      const whole = here.filter((o) => fitsNationalities(o, Object.values(travellers).map((t) => t.nationality)));
      const paying = (r.guests.adult || 0) + (r.guests.child || 0);
      const ageOffers = here.filter((o) => o.target === 'age');
      // Each age offer with the guest's place among the paying guests (adults first, then children), see guestPrice
      const age = [], agePositions = [];
      let position = 0;
      if (ageOffers.length) for (const band of ['adult', 'child']) for (let n = 1; n <= (r.guests[band] || 0); n++) {
        position++;
        const t = travellers[`${band}-${n}`] || {};
        if (!t.dob || !/^\d{4}-\d{2}-\d{2}$/.test(t.dob)) continue;
        const years = SC.ageAt(t.dob, sailing.departure).years;
        // Every age offer the guest fits (the same position repeated); minPosition 3 = only the 3rd guest and later
        // A children's offer never goes to an adult (step 45), whatever date of birth was typed
        orderOffers(ageOffers.filter((x) => (x.minAge == null || years >= x.minAge) && (x.maxAge == null || years <= x.maxAge)
          && (x.minPosition == null || position >= x.minPosition) && !(band === 'adult' && SC.childOffer(x)) && fitsNationalities(x, [t.nationality])))
          .forEach((o) => { age.push(o); agePositions.push(position); });
      }
      const of = (target) => orderOffers(whole.filter((o) => o.target === target));
      return {
        fare: of('fare'),
        nights: bestOffer(whole.filter((o) => o.target === 'free_nights')),
        upgrade: bestOffer(whole.filter((o) => o.target === 'upgrade' && o.upgradeFrom !== r.cabinId && (sailing.prices || {})[o.upgradeFrom])),
        third: paying > 2 ? of('third_guest') : [],
        single: paying === 1 ? of('single') : [],
        second: paying >= 2 ? of('second_guest') : [],
        age, agePositions
      };
    });
    // Whether the commission is dropped and a promo code allowed is decided in SC.quoteRooms, on the offers that
    // actually take something off
    const applied = cabins.flatMap((c) => [c.upgrade, ...c.fare, c.nights, ...c.third, ...c.single, ...c.second, ...c.age]).filter(Boolean);
    return { cabins, applied };
  };
  // One paying guest's own price (PricingService::guestPrice): alone → single; 1st / 2nd → double ÷ 2; 3rd+ → extra
  SC.guestPrice = (prices, paying, position) => (paying === 1 ? prices.single : position <= 2 ? prices.double / 2 : prices.extra);
  // context[i]: { nights: the cruise's nights, upgradeFare: the same guests' fare in the upgrade offer's cabin }
  const offerLines = (parts, chosen, context) => {
    const totals = new Map();
    // info: what the offer was worked out on, for the line under it in the price (SC.offerHint): base = the price
    // it came off; guests = for age offers, each guest's own price and place (who / role)
    const add = (o, amount, info = {}) => {
      const e = totals.get(o.id) || { offer: o, amount: 0, base: 0, guests: [], units: 0 };
      e.amount += amount; e.base += info.base || 0; e.units += info.units || 0; if (info.guest) e.guests.push(info.guest);
      totals.set(o.id, e);
    };
    parts.forEach((p, i) => {
      const c = chosen.cabins[i];
      const paying = (p.guests.adult || 0) + (p.guests.child || 0);
      let taken = 0;
      const take = (o, amount, base) => { add(o, amount, { base, units: 1 }); taken += amount; };
      // Whole-cabin offers, one after the other on what is left
      if (c.upgrade) take(c.upgrade, SC.offerAmount(c.upgrade, Math.max(0, p.fare - context[i].upgradeFare)));
      c.fare.forEach((o) => take(o, SC.offerAmount(o, p.fare - taken), p.fare - taken));
      if (c.nights && context[i].nights > 0) take(c.nights, (p.fare - taken) * Math.min(c.nights.freeNights, context[i].nights) / context[i].nights);
      const left = p.fare > 0 ? (p.fare - taken) / p.fare : 0;
      // Parts of the cabin price, at what is left of it; several offers on one part, one after the other
      const stack = (list, base, units = 1) => list.reduce((off, o) => {
        const amount = SC.offerAmount(o, base - off, units);
        add(o, amount, { base: base - off, units });
        return off + amount;
      }, 0);
      const thirdOff = stack(c.third, p.lines.filter((l) => l.band === 'extra').reduce((s, l) => s + l.total, 0) * left, Math.max(0, paying - 2));
      const singleOff = stack(c.single, Math.max(0, p.prices.single - p.prices.double / 2) * left);
      // 2nd guest: their own share of the double (double ÷ 2), whatever the single price is
      const secondOff = stack(c.second, p.prices.double / 2 * left);
      // Age offers: on the guest's own price, less what the offers above (and the guest's age offers before this
      // one) took from that guest
      const ageTaken = {};
      c.age.forEach((o, k) => {
        const pos = (c.agePositions || [])[k] || 1;
        const price = SC.guestPrice(p.prices, paying, pos) * left
          - (pos > 2 ? thirdOff / Math.max(1, paying - 2) : 0)
          - (paying === 1 ? singleOff : 0)
          - (paying >= 2 && pos === 2 ? secondOff : 0)
          - (ageTaken[pos] || 0);
        const guest = { price: Math.max(0, price), who: pos > (p.guests.adult || 0) ? 'child' : 'adult', role: paying === 1 ? 'single' : pos <= 2 ? 'double' : 'third' };
        const amount = SC.offerAmount(o, guest.price);
        add(o, amount, { base: guest.price, guest, units: 1 });
        ageTaken[pos] = (ageTaken[pos] || 0) + amount;
      });
    });
    return [...totals.values()].map(({ offer, amount, base, guests, units }) => {
      let a = cents(amount);
      const capped = offer.maxDiscount != null && offer.maxDiscount < a;
      if (capped) a = offer.maxDiscount;
      return { id: offer.id, name: offer.name, target: offer.target, discount: a, offer,
        hint: { type: offer.type, value: offer.value, base: cents(base), guests, units, raw: cents(amount), capped } };
    }).filter((l) => l.discount > 0);
  };
  /* The line under an offer in the price: what the offer gives, then how the discount was worked out (display
     only; words in lang/{en,ar}/ui.php → offer_hint), e.g.
       final price   "الطفل يدفع $110 بدل $603 · الخصم $603 − $110 = $493"
       percent       "خصم 20% من سعر البالغ: $755 × 20% = $151"
       fixed         "خصم ثابت $380 من سعر الطفل $603"  /  "خصم ثابت $380 لكلٍّ من 2 ضيوف: 2 × $380 = $760"
       free          "الطفل مجانًا بدل $603"
       cabin         "الكابينة بـ $1,500 بدل $2,113 · الخصم $2,113 − $1,500 = $613"
       capped        "… · بحد أقصى $800"
     Empty for upgrade, free nights, single and 2nd guest offers. */
  SC.offerHint = (line) => {
    const h = line && line.hint;
    if (!h) return '';
    const T = (k, r) => SC.t(`ui.offer_hint.${k}`, r);
    // Amounts never break across lines ("EGP 93,134" / "93,134 جنيه مصري")
    const money = (v) => SC.money(v).replace(/ /g, '\u00a0');
    // An equation is isolated in the page's direction (U+2067 / U+2066 … U+2069): on Arabic pages it reads right to
    // left like the sentence around it, "33,006 جنيه مصري − 2 × 5,522 جنيه مصري = 21,962 جنيه مصري"
    const iso = (x) => `${SC.lang() === 'ar' ? '\u2067' : '\u2066'}${x.replace(/ /g, '\u00a0')}\u2069`; // never breaks in the middle
    const n = h.units || 1;
    const cabin = line.target === 'fare';
    let who;
    if (line.target === 'age' && h.guests.length) who = h.guests.length > 1 ? T('who_many', { count: h.guests.length }) : T(`who_${h.guests[0].who}`);
    else if (line.target === 'third_guest') who = n > 1 ? T('who_many', { count: n }) : T('who_third');
    else if (cabin) who = T('who_cabin');
    else return '';
    const price = iso(money(h.base));
    const value = iso(money(h.value));
    const times = (v) => (n > 1 ? `${n} × ${money(v)}` : money(v));
    let text;
    if (h.type === 'fixed_price') {
      const deal = cabin ? T('cabin_pays', { value, price }) : n > 1 ? T('pays_many', { who, value }) : T('pays', { who, value, price });
      text = `${deal} · ${T('discount')} ${iso(`${money(h.base)} − ${times(h.value)} = ${money(h.raw)}`)}`;
    } else if (h.type === 'free') {
      text = cabin ? T('cabin_free', { price }) : T('free', { who, price });
    } else if (h.type === 'fixed') {
      text = n > 1 ? `${T('fixed_many', { value, who })}: ${iso(`${times(h.value)} = ${money(h.raw)}`)}` : T('fixed', { value, who, price });
    } else {
      text = `${T('percent', { value: h.value, who })}: ${iso(`${money(h.base)} × ${h.value}% = ${money(h.raw)}`)}`;
    }
    return h.capped ? `${text} · ${T('capped', { value: iso(money(line.discount)) })}` : text;
  };
  // Offers of a sailing that wait for the travellers (age or nationality): shown as a note until they are entered
  SC.ageOffers = (sailing) => (sailing.offers || []).filter((o) => o.target === 'age' || o.nationalities);
  /* Step 45: a children's offer = an age offer whose ages are all under the adult age (SC_DATA.ageBands.adult.minYears,
     18), e.g. "children under 12 free" (2–11). Only a child can get it (Offer::isForChildren()): never an adult, and
     it is not listed as waiting for a cabin without children. */
  SC.childOffer = (o) => o.target === 'age' && o.maxAge != null && o.maxAge < (((D.ageBands || {}).adult || {}).minYears || 18);
  /* The ones these cabins still wait for: rooms = [{ cabinId, guests }], used = the offers that already take something
     off (SC.quoteRooms().offers). An offer from the 3rd guest on only waits for a cabin with that many paying guests; a
     children's offer (SC.childOffer, step 45) only for a cabin with at least one child: 3 adults never show "children
     under 12 free". Children come after the adults, so the last child is at place `paying`. A room without its guests
     counts as big enough, with children. */
  SC.waitingOffers = (sailing, rooms, used = []) => {
    const usedIds = new Set(used.map((o) => o.id));
    const paying = (r) => (r.guests ? (r.guests.adult || 0) + (r.guests.child || 0) : Infinity);
    const children = (r) => (r.guests ? r.guests.child || 0 : Infinity);
    return SC.ageOffers(sailing).filter((o) => {
      if (usedIds.has(o.id)) return false;
      const kids = SC.childOffer(o);
      if (!o.cabins && o.minPosition == null && !kids) return true;
      return rooms.some((r) => (!o.cabins || o.cabins.includes(r.cabinId))
        && (o.minPosition == null || paying(r) >= o.minPosition) && (!kids || children(r) > 0));
    });
  };
  /* Several cabins in one booking (step 15; PricingService::quoteBooking): every cabin priced on its own
     (tiers, tax included), then the offers, then the promo once on what is left. rooms = [{ cabinId, guests, travellers? }, …] */
  SC.quoteRooms = ({ cruise, sailing, rooms, promoCode }) => {
    const chosen = SC.selectOffers(sailing, rooms);
    // Each cabin at the agent rates, or (publicOnly) the public prices; the upgrade cabin priced as published (its
    // agent price for agents), or public when the commission is dropped
    const price = (publicOnly) => {
      const parts = rooms.map((r, i) => ({ position: i + 1, cabinId: r.cabinId, guests: r.guests, ...SC.quote({ cruise, sailing, cabinId: r.cabinId, guests: r.guests, publicOnly }) }));
      const context = parts.map((p, i) => {
        const up = chosen.cabins[i].upgrade;
        const tiers = up && ((publicOnly && sailing.publicPrices) || sailing.prices)[up.upgradeFrom];
        return { nights: cruise.nights, upgradeFare: tiers ? SC.fareLines(tiers, p.guests).reduce((s, l) => s + l.total, 0) : 0 };
      });
      return { parts, used: offerLines(parts, chosen, context) };
    };
    // At the agent rates, unless an offer "instead of the commission" really takes something off at the public prices
    let { parts, used } = price(false);
    if (parts.some((p) => p.prices.agentPercent > 0) && chosen.applied.some((o) => o.replaceAgent)) {
      const pub = price(true);
      if (pub.used.some((l) => l.offer.replaceAgent)) ({ parts, used } = pub);
    }
    const fare = parts.reduce((s, p) => s + p.fare, 0);
    const fees = parts.reduce((s, p) => s + p.fees, 0);
    const offers = used.map(({ offer, ...line }) => line);
    const offerDiscount = cents(offers.reduce((s, o) => s + o.discount, 0));
    const promoFound = promoCode && D.promos[promoCode.toUpperCase()];
    // Step 58: a code limited to some cruises / sailings / lengths / ports / cabin types only on those
    const promoNotApplicable = (promoFound && SC.promoConditionsRefusal(promoFound, cruise, sailing, rooms)) || null;
    // A promo code only with offers that allow it (among the ones that took something off), and a code that doesn't
    // stack with offers only when none took anything off; then fare − offers must reach its minimum (step 48)
    const promoBlocked = !!promoFound && !promoNotApplicable && used.some((l) => !l.offer.combinable || promoFound.stackable === false);
    const promoBelowMinimum = !!promoFound && !promoNotApplicable && !promoBlocked && fare - offerDiscount + 0.005 < (promoFound.minAmount || 0);
    const promo = promoNotApplicable || promoBlocked || promoBelowMinimum ? null : promoFound;
    const discount = SC.promoDiscount(promo, fare - offerDiscount);
    // Agent saving over every cabin; one percent only if all cabins had the same rate (as PricingService::quoteBooking)
    const percents = [...new Set(parts.map((p) => (p.agent ? p.agent.percent : 0)))];
    const agent = parts.some((p) => p.agent)
      ? SC.agentSaving(percents.length === 1 ? percents[0] : null, parts.reduce((s, p) => s + (p.agent ? p.agent.publicFare : p.fare), 0), fare)
      : null;
    return {
      rooms: parts, lines: parts.flatMap((p) => p.lines.map((l) => ({ ...l, cabin: p.position }))), fare, fees, portTax: D.portTax || 0, offers, offerDiscount, discount,
      promo: promo ? { code: promoCode.toUpperCase(), ...promo } : null, promoNotApplicable, promoBlocked, promoBelowMinimum, agent,
      total: fare + fees - offerDiscount - discount, count: parts.reduce((s, p) => s + p.count, 0)
    };
  };
  /* Every offer the price summary can list on a sailing: taking something off (SC.quoteRooms) or waiting for the
     travellers (SC.waitingOffers), for at least one cabin still on sale and one mix of guests it takes. An offer nobody
     can get on that date (its cabins sold out, nothing to take off, …) is left out. Badges above the cruise title. */
  SC.sailingOffers = (cruise, sailing) => {
    const ids = new Set();
    SC.sailingView(cruise, sailing).availableCabins.forEach((cabinId) => {
      const max = SC.getCabin(cabinId).maxGuests;
      for (let adult = 1; adult <= max; adult++) for (let child = 0; adult + child <= max; child++) {
        const rooms = [{ cabinId, guests: { adult, child, infant: 0 } }];
        const used = SC.quoteRooms({ cruise, sailing, rooms }).offers;
        [...used, ...SC.waitingOffers(sailing, rooms, used)].forEach((o) => ids.add(o.id));
      }
    });
    return orderOffers((sailing.offers || []).filter((o) => ids.has(o.id)));
  };
  SC.maxRooms = () => D.maxCabinsPerBooking || 5;
  /* Guest rules (same as App\Http\Requests\ConfirmBookingRequest):
     - adults + children + infants together ≤ cap (the cabin's maxGuests, at most SC_DATA.maxCabinGuests = 3)
     - at least one adult; every infant travels with an adult
     guestLimits(band, guests, cap) → { min, max } for a +/- counter; guestError(guests, cap) → message or null. */
  SC.maxCabinGuests = () => D.maxCabinGuests || 3;
  SC.guestTotal = (g) => (g.adult || 0) + (g.child || 0) + (g.infant || 0);
  SC.guestLimits = (band, g, cap = SC.maxCabinGuests()) => {
    const room = Math.max(0, cap - (SC.guestTotal(g) - (g[band] || 0)));
    if (band === 'adult') return { min: 1, max: Math.max(1, room) };
    if (band === 'infant') return { min: 0, max: g.adult >= 1 ? room : 0 };
    return { min: 0, max: room };
  };
  // Counts saved under older rules are trimmed to fit: infants first, then children, then adults (never below 1)
  SC.fitGuests = (g, cap = SC.maxCabinGuests()) => {
    g.adult = Math.max(1, g.adult || 0); g.child = g.child || 0; g.infant = g.infant || 0;
    for (const band of ['infant', 'child', 'adult']) while (SC.guestTotal(g) > cap && g[band] > (band === 'adult' ? 1 : 0)) g[band]--;
    return g;
  };
  SC.guestError = (g, cap = SC.maxCabinGuests()) => {
    if ((g.infant || 0) > 0 && (g.adult || 0) < 1) return SC.t('booking.errors.infant_needs_adult');
    if ((g.adult || 0) < 1) return SC.t('booking.errors.adult_required');
    if (SC.guestTotal(g) > cap) return SC.t('booking.errors.cabin_too_small', { cabin: '', max: cap, count: SC.guestTotal(g) }).trim();
    return null;
  };
  // Laravel: wording from lang/{en,ar}/site.php (English output unchanged)
  SC.guestText =(g) => ['adult', 'child', 'infant'].filter((b) => g[b]).map((b) => SC.tc(`guests.${b}`, g[b])).join(SC.t('guests.join'));

  /* ------------------------------------------------------------------
     5. STORAGE (wrapped: private mode or blocked storage must not break pages)
     ------------------------------------------------------------------ */
  const store = (type) => ({
    get(k, fb) { try { const v = window[type].getItem(k); return v ? JSON.parse(v) : fb; } catch (e) { return fb; } },
    set(k, v) { try { window[type].setItem(k, JSON.stringify(v)); } catch (e) { /* ignore */ } },
    remove(k) { try { window[type].removeItem(k); } catch (e) { /* ignore */ } }
  });
  SC.session = store('sessionStorage');
  SC.local = store('localStorage');

  /* ------------------------------------------------------------------
     6. BOOKING SESSION + FAVOURITES
     The booking object travels details → booking → confirmation.
     ------------------------------------------------------------------ */
  SC.booking = {
    get: () => SC.session.get('sc_booking', null),
    set: (b) => SC.session.set('sc_booking', b),
    patch(p) { const b = { ...(this.get() || {}), ...p }; this.set(b); return b; },
    clear: () => SC.session.remove('sc_booking')
  };
  SC.guestsPref = {
    get: () => SC.session.get('sc_guests', { adult: 2, child: 0, infant: 0 }),
    set: (g) => SC.session.set('sc_guests', g)
  };
  // Laravel: signed-in guests keep favourites on their account (SC_DATA.favorites); others in this browser
  SC.favs = {
    all: () => (D.user ? D.favorites || [] : SC.local.get('sc_favs', [])),
    has(id) { return this.all().includes(id); },
    toggle(id) {
      const list = this.all(); const i = list.indexOf(id);
      i >= 0 ? list.splice(i, 1) : list.push(id);
      if (D.user) {
        D.favorites = list;
        SC.api(i < 0 ? 'POST' : 'DELETE', SC.route('favorite', { cruise: id }))
          .then((r) => { if (!r.ok) SC.toast(SC.t('ui.favorites.error'), 'error'); });
      } else SC.local.set('sc_favs', list);
      return i < 0;
    }
  };
  SC.trips = { all: () => SC.local.get('sc_trips', []), add(t) { const l = this.all(); l.unshift(t); SC.local.set('sc_trips', l); } };
  /* Laravel (step 48): the flash offer code claimed in the pop-up (assets/js/flash-offer.js), as POST /booking/promo
     gives it ({ code, type, value, minAmount, stackable, endsAt, … }): SC_DATA.flashPromo (the session, checked by the
     server) or this browser's copy, while its window runs. The cruise and booking pages apply it on their own. */
  SC.flashClaim = {
    KEY: 'sc_flash_claim',
    get() {
      const c = D.flashPromo || SC.local.get(this.KEY, null);
      if (!c || !c.code) return null;
      if (c.endsAt && Date.parse(c.endsAt) <= Date.now()) { this.clear(); return null; }
      return c;
    },
    set(c) { SC.local.set(this.KEY, c); },
    clear() { SC.local.remove(this.KEY); D.flashPromo = null; }
  };

  /* ------------------------------------------------------------------
     7. LAYOUT — header, footer, mobile drawer, WhatsApp button
     Pages include <div id="site-header" data-active="home"></div>
     and <div id="site-footer"></div>; core.js fills them.
     ------------------------------------------------------------------ */
  const WA_NUMBER = D.whatsappNumber || '905016451111';
  SC.whatsapp = (msg) => `https://wa.me/${WA_NUMBER}?text=` + encodeURIComponent(msg || 'Hello, I would like to ask about AROYA cruises on Safer Cruise.');

  /* Laravel: header, mobile drawer, footer and WhatsApp button are rendered by Blade
     (resources/views/partials/header.blade.php and footer.blade.php), so routes and
     the signed-in state come from the server. These stay as no-ops for the boot sequence. */
  SC.renderHeader = () => {};
  SC.renderFooter = () => {};

  /* ------------------------------------------------------------------
     8. BEHAVIOURS (event delegation so dynamically rendered markup works)
     ------------------------------------------------------------------ */
  // --- Dropdowns: [data-dropdown] > [data-dropdown-trigger] + .dropdown-panel
  SC.closeDropdowns = (except) => SC.$$('[data-dropdown]').forEach((dd) => {
    if (dd === except) return;
    dd.querySelector('.dropdown-panel')?.classList.remove('open');
    dd.querySelector('[data-dropdown-trigger]')?.setAttribute('aria-expanded', 'false');
  });

  // --- Laravel: forms marked [data-submit-once] send once: a second click while the page loads is ignored
  // (the server also refuses a duplicate, e.g. AgentController::store)
  document.addEventListener('submit', (e) => {
    const form = e.target.closest('form[data-submit-once]');
    if (!form) return;
    if (form.dataset.sending) { e.preventDefault(); return; }
    form.dataset.sending = '1';
    form.querySelectorAll('button[type=submit], button:not([type])').forEach((b) => { b.disabled = true; b.setAttribute('aria-busy', 'true'); });
  });

  // --- Modal: SC.modal.open('id') or [data-modal-open="id"] / [data-modal-close]
  let lastFocus = null;
  SC.modal = {
    open(id) {
      const m = document.getElementById(id); if (!m) return;
      lastFocus = document.activeElement;
      m.classList.add('open'); m.setAttribute('aria-hidden', 'false'); document.body.classList.add('no-scroll');
      setTimeout(() => m.querySelector('[autofocus], button, a, input, select')?.focus(), 30);
    },
    close(id) {
      const m = id ? document.getElementById(id) : SC.$$('.modal.open').pop(); if (!m) return;
      m.classList.remove('open'); m.setAttribute('aria-hidden', 'true');
      if (!SC.$('.modal.open') && !SC.$('.drawer.open')) document.body.classList.remove('no-scroll');
      lastFocus?.focus?.();
    }
  };
  // Builds a modal shell once; returns the body element to fill.
  SC.ensureModal = (id, { title = '', width = '760px' } = {}) => {
    let m = document.getElementById(id);
    if (!m) {
      m = document.createElement('div');
      m.className = 'modal'; m.id = id; m.setAttribute('aria-hidden', 'true');
      m.innerHTML = `<div class="modal-backdrop" data-modal-close></div>
        <div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="${id}-title" style="--modal-w:${width}">
          <div class="sticky top-0 z-10 bg-white/95 backdrop-blur flex items-center justify-between gap-4 px-5 sm:px-7 py-4 border-b border-line">
            <h2 id="${id}-title" class="font-display font-semibold text-lg"></h2>
            <button class="icon-btn" data-modal-close aria-label="${SC.t('ui.close')}">${SC.icon('x')}</button>
          </div>
          <div class="modal-body p-5 sm:p-7"></div>
        </div>`;
      document.body.appendChild(m);
    }
    m.querySelector(`#${id}-title`).textContent = title;
    return m.querySelector('.modal-body');
  };

  // --- Drawer
  SC.drawer = {
    open(id) { const d = document.getElementById(id); if (!d) return; d.classList.add('open'); d.setAttribute('aria-hidden', 'false'); document.body.classList.add('no-scroll'); },
    close(d) { d = d || SC.$('.drawer.open'); if (d) { d.classList.remove('open'); d.setAttribute('aria-hidden', 'true'); } if (!SC.$('.modal.open')) document.body.classList.remove('no-scroll'); }
  };

  // --- Toast
  SC.toast = (msg, type = 'ok') => {
    let root = SC.$('#toast-root');
    if (!root) { root = document.createElement('div'); root.id = 'toast-root'; root.setAttribute('aria-live', 'polite'); document.body.appendChild(root); }
    const t = document.createElement('div');
    t.className = 'toast' + (type === 'error' ? ' error' : '');
    t.innerHTML = SC.icon(type === 'error' ? 'alert' : 'check', 'w-5 h-5') + `<span>${SC.esc(msg)}</span>`;
    root.appendChild(t);
    setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(() => t.remove(), 300); }, 2800);
  };

  // --- Tabs: [data-tabs] containing [data-tab="x"] buttons and [data-panel="x"] panels
  SC.activateTab = (container, key) => {
    SC.$$('[data-tab]', container).forEach((t) => { const on = t.dataset.tab === key; t.setAttribute('aria-selected', on); t.classList.toggle('is-active', on); });
    SC.$$('[data-panel]', container).forEach((p) => { p.hidden = p.dataset.panel !== key; });
  };

  // Global click delegation
  document.addEventListener('click', (e) => {
    const t = e.target;
    // dropdown
    const trig = t.closest('[data-dropdown-trigger]');
    if (trig) {
      const dd = trig.closest('[data-dropdown]'); const panel = dd.querySelector('.dropdown-panel');
      const willOpen = !panel.classList.contains('open');
      SC.closeDropdowns(dd); panel.classList.toggle('open', willOpen); trig.setAttribute('aria-expanded', willOpen);
      return;
    }
    if (!t.closest('.dropdown-panel')) SC.closeDropdowns();
    if (t.closest('[data-dropdown-close]')) SC.closeDropdowns();

    // modal
    const mo = t.closest('[data-modal-open]'); if (mo) { e.preventDefault(); SC.modal.open(mo.dataset.modalOpen); return; }
    if (t.closest('[data-modal-close]')) { SC.modal.close(t.closest('.modal')?.id); return; }

    // drawer
    const dO = t.closest('[data-drawer-open]'); if (dO) { SC.drawer.open(dO.dataset.drawerOpen); return; }
    if (t.closest('[data-drawer-close]')) { SC.drawer.close(t.closest('.drawer')); return; }

    // accordion
    const accT = t.closest('.acc-trigger');
    if (accT) {
      const item = accT.closest('.acc-item'); const group = accT.closest('[data-accordion]');
      const open = !item.classList.contains('open');
      if (group?.dataset.accordion === 'single') SC.$$('.acc-item', group).forEach((i) => { i.classList.remove('open'); i.querySelector('.acc-trigger')?.setAttribute('aria-expanded', 'false'); });
      item.classList.toggle('open', open); accT.setAttribute('aria-expanded', open);
      return;
    }

    // tabs
    const tab = t.closest('[data-tab]');
    if (tab && tab.closest('[data-tabs]')) { SC.activateTab(tab.closest('[data-tabs]'), tab.dataset.tab); return; }

    // favourite heart
    const fav = t.closest('[data-fav]');
    if (fav) {
      e.preventDefault();
      const on = SC.favs.toggle(fav.dataset.fav);
      SC.$$(`[data-fav="${fav.dataset.fav}"]`).forEach((b) => SC.paintFav(b, on));
      SC.toast(SC.t(on ? 'ui.favorites.saved' : 'ui.favorites.removed'));
      document.dispatchEvent(new CustomEvent('sc:favs'));
      return;
    }

    // Laravel: language switch. The server renders the page and SC_DATA in the language of the sc_lang
    // cookie (App\Http\Middleware\SetLocale), so set it and reload.
    if (t.closest('[data-dir-toggle]')) {
      const next = SC.lang() === 'ar' ? 'en' : 'ar';
      document.cookie = `sc_lang=${next}; path=/; max-age=31536000; samesite=lax`;
      location.reload();
      return;
    }

    // Policy links (footer, booking review): data-terms="terms|cancellation", or an old #terms / #cancellation link.
    // They open the pop-up, so a booking in progress is kept. A new-tab click, or a link on the /terms page itself,
    // goes to the page instead.
    const a = t.closest('[data-terms], a[href="#terms"], a[href="#cancellation"]');
    if (a && !(e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1)) {
      const onTermsPage = a.href && D.terms?.url && location.pathname === new URL(D.terms.url, location.href).pathname;
      if (!onTermsPage) {
        e.preventDefault();
        SC.ui.openTerms(a.dataset.terms || a.getAttribute('href').slice(1));
      }
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    if (SC.$('.modal.open')) SC.modal.close();
    else if (SC.$('.drawer.open')) SC.drawer.close();
    SC.closeDropdowns();
  });

  // Broken image → branded placeholder (keeps layouts intact while real media is pending)
  const PLACEHOLDER = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 500"><defs><linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7FB8E4"/><stop offset="1" stop-color="#155C9E"/></linearGradient></defs><rect width="800" height="500" fill="url(#g)"/><path d="M0 380 Q100 350 200 380 T400 380 T600 380 T800 380 V500 H0Z" fill="#124A80" opacity=".7"/><path d="M0 420 Q100 395 200 420 T400 420 T600 420 T800 420 V500 H0Z" fill="#0C2D4E" opacity=".8"/><path d="M250 330 h300 l-30 45 h-240z M300 290 h190 v40 h-190z M350 260 h90 v30 h-90z" fill="#fff" opacity=".9"/></svg>');
  document.addEventListener('error', (e) => {
    const img = e.target;
    if (img.tagName !== 'IMG') return;
    // Walk the fallback chain: AROYA slot → stock photo → local SVG → placeholder
    const tries = Number(img.dataset.fb || 0);
    const next = D.imageFallbacks && D.imageFallbacks[img.getAttribute('src')];
    if (next && tries < 4) { img.dataset.fb = tries + 1; img.src = next; }
    else if (tries < 5) { img.dataset.fb = 5; img.src = PLACEHOLDER; }
  }, true);

  /* Step 49: below lg the floating buttons (WhatsApp #wa-fab, the assistant) step aside while they would cover a
     total, a discount, a form field or a button of the page (the booking summary's net total, the mobile number,
     "Review booking", …), and while a field has the keyboard open; they come back once the page scrolls on. Only
     their opacity changes (.fab-away in theme.css), so each is still measured where it sits. */
  (() => {
    const FABS = '#wa-fab, [data-assistant-open]';
    const AVOID = ['[data-net-total]', '[data-savings-badge]', '[data-discount-line]', '[data-offers-total]', '.field', '.iti',
      'button[type=submit]', '.btn-accent', '.btn-primary', '[data-fab-avoid]'].map((s) => `main ${s}`).join(', ');
    const TYPING = 'input:not([type=checkbox]):not([type=radio]):not([type=range]):not([type=button]):not([type=submit]), select, textarea';
    const small = matchMedia('(max-width: 1023px)');
    let queued = false;
    const check = () => {
      queued = false;
      const fabs = [...document.querySelectorAll(FABS)];
      if (!fabs.length) return;
      if (!small.matches) { fabs.forEach((f) => f.classList.remove('fab-away')); return; }
      const a = document.activeElement;
      const typing = !!(a && a !== document.body && a.matches(TYPING) && a.closest('main'));
      const boxes = typing ? [] : [...document.querySelectorAll(AVOID)].map((el) => el.getBoundingClientRect())
        .filter((r) => r.width && r.height && r.bottom > 0 && r.top < innerHeight);
      fabs.forEach((fab) => {
        const f = fab.getBoundingClientRect();
        if (!f.width) return;
        const pad = 8;
        const covers = boxes.some((r) => r.bottom > f.top - pad && r.top < f.bottom + pad && r.right > f.left - pad && r.left < f.right + pad);
        fab.classList.toggle('fab-away', typing || covers);
      });
    };
    const queue = () => { if (!queued) { queued = true; requestAnimationFrame(check); } };
    ['scroll', 'resize'].forEach((ev) => addEventListener(ev, queue, { passive: true }));
    // sc:ready: the page scripts have drawn the page (summary, cards); input: an error line shown under a field
    ['focusin', 'focusout', 'input', 'sc:ready'].forEach((ev) => document.addEventListener(ev, queue));
    // Folds that open or close (the booking page's summary, accordions, the discount details) move what is under them
    document.addEventListener('toggle', queue, true);
    document.addEventListener('click', () => { queue(); setTimeout(queue, 350); });
    if (small.addEventListener) small.addEventListener('change', queue);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', queue); else queue();
  })();

  /* ------------------------------------------------------------------
     9. SHARED COMPONENTS
     ------------------------------------------------------------------ */
  SC.ui = {};
  SC.paintFav = (btn, on) => {
    btn.setAttribute('aria-pressed', on);
    btn.setAttribute('aria-label', SC.t(on ? 'ui.favorites.remove' : 'ui.favorites.save'));
    btn.innerHTML = SC.icon('heart', 'w-5 h-5', on);
    btn.classList.toggle('text-rose-500', on); btn.classList.toggle('text-ocean-700', !on);
  };
  SC.ui.favBtn = (id, extra = '') => {
    const on = SC.favs.has(id);
    return `<button class="icon-btn ${on ? 'text-rose-500' : 'text-ocean-700'} ${extra}" data-fav="${id}" aria-pressed="${on}" aria-label="${SC.t(on ? 'ui.favorites.remove' : 'ui.favorites.save')}">${SC.icon('heart', 'w-5 h-5', on)}</button>`;
  };
  SC.ui.stars = (rating, reviews) =>
    `<span class="inline-flex items-center gap-1 text-sm font-bold">${SC.icon('star', 'w-4 h-4 text-sun-500', true)}${rating.toFixed(1)}${reviews != null ? `<span class="font-medium text-muted">(${reviews})</span>` : ''}</span>`;
  SC.ui.route = (route, cls = '') =>
    `<p class="flex flex-wrap items-center gap-x-1 gap-y-0.5 text-sm text-muted ${cls}">${route.map((p, i) => `<span>${SC.esc(SC.port(p.split(',')[0]))}</span>${i < route.length - 1 ? SC.icon('chevron-right', 'w-3.5 h-3.5 text-ocean-300 rtl:rotate-180') : ''}`).join('')}</p>`;
  /* Laravel (step 22): highlights come from Admin → Cruises → Highlights (SC_DATA.highlights); a cruise's tags are
     their keys. Card photos show the ones marked "on cards", the cruise page the ones marked "on the cruise page". */
  SC.highlights = (tags, where) => (D.highlights || []).filter((h) => h[where] && (tags || []).includes(h.key));
  // Admin → Cruises: bookings paused for this cruise, first (it can still be opened, not booked)
  // Then "Deposit available" while the sailing departs more than 90 days from today in Cairo (SC.depositAvailable)
  SC.ui.tags = (v) => (v.cruise && v.cruise.bookingPaused ? `<span class="tag tag-sun" data-cruise-paused>${SC.esc(SC.t('ui.card.bookings_paused'))}</span>` : '')
    + SC.ui.offerTag(v.offers)
    + (!(v.cruise && v.cruise.bookingPaused) && SC.depositAvailable(v.departure) ? `<span class="tag tag-lagoon" data-deposit-available>${SC.esc(SC.t('ui.card.deposit_available'))}</span>` : '')
    + SC.highlights(v.tags, 'onCards').map((h) => `<span class="tag tag-white">${SC.esc(h.label)}</span>`).join('');
  /* Laravel (step 26): the sailing's leading offer (a fare offer first, the most specific, then the newest) with its
     last day, e.g. "Summer deal · until 30 Nov". Empty without offers. */
  SC.ui.offerTag = (offers, cls = '') => {
    const list = offers || [];
    const o = bestOffer(list.filter((x) => ['fare', 'free_nights', 'upgrade'].includes(x.target))) || bestOffer(list);
    return o ? `<span class="tag tag-sun ${cls}" data-offer="${o.id}">${SC.icon('tag', 'w-3.5 h-3.5')}${SC.esc(o.name)} · ${SC.esc(SC.t('ui.card.offer_until', { date: SC.fmtDate(o.endsOn, { day: 'numeric', month: 'short' }) }))}</span>` : '';
  };
  /* Laravel (step 26): the green discounts box of a price summary (cruise page and booking page). Every offer used,
     each on its own: name, what it takes off, how (SC.offerHint), "Applied" and its last day; extra discounts
     (agent commission, promo code) after them; then what they save together. Offers by age or nationality that
     wait for the travellers are listed too, marked as such, with what they give (pending: false hides them).
       q        a SC.quoteRooms() result (q.offers)
       rooms    [{ cabinId, guests }]: only waiting offers for these cabin types (and guest counts)
       lead     [{ name, amount, detail? }] before the offers (agent commission); extras after them (promo code)
       title    the box heading key (ui.details.*) */
  SC.ui.offersBox = (q, sailing, { rooms = [], lead = [], extras = [], pending = true, title = 'offers_title' } = {}) => {
    const T = (k, r) => SC.t(`ui.details.${k}`, r);
    const used = q.offers || [];
    const byId = new Map((sailing.offers || []).map((o) => [o.id, o]));
    const waiting = pending ? SC.waitingOffers(sailing, rooms, used) : [];
    if (!used.length && !lead.length && !extras.length && !waiting.length) return '';

    // What a waiting offer gives, e.g. "خصم 50% · للأعمار 0–11"
    const gives = (o) => [
      o.type === 'free' ? T('free') : o.type === 'fixed' ? T('offer_fixed', { value: SC.money(o.value) })
        : o.type === 'fixed_price' ? T('offer_price', { value: SC.money(o.value) }) : T('offer_percent', { value: o.value }),
      o.target === 'age' && (o.maxAge == null ? T('offer_ages_from', { min: o.minAge || 0 }) : T('offer_ages', { min: o.minAge || 0, max: o.maxAge })),
      o.target === 'age' && o.minPosition && T('offer_from_position', { n: o.minPosition })
    ].filter(Boolean).join(' · ');
    const badge = (applied) => (applied
      ? `<span class="inline-flex items-center gap-1 rounded-full bg-[#DDF3E7] px-2 py-0.5 text-[#12805C]">${SC.icon('check', 'w-3 h-3')}${T('offer_applied')}</span>`
      : `<span class="inline-flex items-center gap-1 rounded-full bg-sun-50 px-2 py-0.5 text-sun-600">${SC.icon('clock', 'w-3 h-3')}${T('offer_pending')}</span>`);
    // The equation of a hint may break before "−", "×", "=" in a narrow card (amounts themselves never break)
    const hint = (h) => (h || '').replace(/ ([−×=·]) /g, ' $1 ');
    const item = ({ id, name, amount, detail, applied = true, ends }) => `<li class="py-3 first:pt-0 last:pb-0"${id ? ` data-offer-row="${id}"` : ''}${applied ? '' : ' data-offer-pending'}>
        <div class="flex items-start justify-between gap-3">
          <p class="min-w-0 break-words font-bold text-ink leading-snug">${SC.esc(name)}</p>
          ${applied ? `<span class="shrink-0 whitespace-nowrap font-bold text-discount tabular">${SC.moneyHtml(-amount)}</span>` : ''}
        </div>
        ${detail ? `<p class="mt-1 text-xs text-muted leading-relaxed break-words"${applied ? ' data-offer-hint' : ''}>${SC.esc(detail)}</p>` : ''}
        <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] font-semibold">
          ${badge(applied)}
          ${ends ? `<span class="text-muted">${SC.esc(T('offer_until', { date: SC.fmtDate(ends, { day: 'numeric', month: 'short' }) }))}</span>` : ''}
        </div>
      </li>`;
    const ends = (o) => (byId.get(o.id) || o).endsOn;
    const applied = [
      ...lead,
      ...used.map((o) => ({ id: o.id, name: o.name, amount: o.discount, detail: hint(SC.offerHint(o)), ends: ends(o) })),
      ...extras
    ];
    const saving = applied.reduce((s, x) => s + (x.amount || 0), 0);

    return `<div class="mt-4 rounded-2xl border border-[#CDEBDC] bg-[#F3FBF7] p-4 text-sm" data-offers>
        <p class="flex items-center gap-1.5 text-xs font-bold text-[#12805C] mb-3">${SC.icon('tag', 'w-4 h-4')}${T(title)}</p>
        <ul class="divide-y divide-[#DCEFE5]">
          ${applied.map(item).join('')}
          ${waiting.map((o) => item({ id: o.id, name: o.name, detail: gives(o), applied: false, ends: ends(o) })).join('')}
        </ul>
        ${applied.length ? `<div class="mt-3 pt-3 border-t border-[#CDEBDC] flex items-center justify-between gap-3 font-bold text-discount" data-offers-total><span>${T('offers_saving')}</span><span class="tabular whitespace-nowrap">${SC.moneyHtml(-saving)}</span></div>` : ''}
      </div>`;
  };

  /* The price summary, laid out the same for visitors, customers and agents (cruise page, booking page and its
     review step, the account's booking popup):
       charges    the fare lines at the public price (an agent's too: the commission is a discount, below) and the
                  port & departure taxes
       subtotal   "Subtotal before discounts": what the charges add up to (shown when something is taken off)
       discounts  the agent commission, the offers, the promo code; "You save" adds them up
       net total  subtotal − discounts = q.total (as PricingService::quoteBooking) */
  // A cabin's fare lines at the public price (agents: before their commission)
  SC.publicLines = (p) => (p.agent && p.prices && p.prices.public ? SC.fareLines(p.prices.public, p.guests) : p.lines);
  SC.publicSubtotal = (q) => (q.agent ? q.agent.publicFare : q.fare) + (q.fees || 0);
  // The agent commission as the first discount: [{ name, amount, detail }], or [] for everyone else
  SC.agentDiscount = (agent, money = SC.money) => (agent ? [{
    name: agent.percent === null ? SC.t('ui.details.agent_commission_mixed') : SC.t('ui.details.agent_commission', { percent: agent.percent }),
    amount: agent.saving,
    detail: SC.t('ui.details.agent_public_fare', { amount: money(agent.publicFare) })
  }] : []);
  // Fare lines as charges: "Double occupancy × 2  $1,200"
  SC.chargeLines = (lines) => lines.map((l) => ({ label: `${l.label}${l.qty > 1 ? ` × ${l.qty}` : ''}`, amount: l.total }));
  /* charges [{ label, note?, amount }] (SC.chargeLines, or one row per cabin); rooms / extras (promo code) / pending
     as SC.ui.offersBox */
  /* Every discount stays visible as its own green "−amount" row under the subtotal (the agent commission first, then
     the offers, then the promo code; an "i" holds how it was worked out). The green explanation cards
     (SC.ui.offersBox: how each was worked out, until when, offers still waiting for the travellers) fold away under
     "Show commission & discount details"; whether they are open is kept across re-renders (SC.ui.discountsOpen). */
  SC.ui.discountsOpen = false;
  let discountsSeq = 0;
  SC.ui.priceSummary = (q, sailing, { charges, rooms = [], extras = [], pending = true } = {}) => {
    // A row: the label takes the room left and wraps; the amount keeps its width and never breaks
    const row = 'flex items-start justify-between gap-3', label = 'min-w-0 flex-1 break-words', amount = 'shrink-0 text-end whitespace-nowrap';
    const lead = SC.agentDiscount(q.agent);
    const box = SC.ui.offersBox(q, sailing, { rooms, lead, extras, pending, title: 'discounts_title' });
    const applied = [
      ...lead,
      ...(q.offers || []).map((o) => ({ name: o.name, amount: o.discount, detail: SC.offerHint(o), id: o.id })),
      ...extras
    ].filter((d) => d.amount > 0);
    const info = (d) => (d.detail ? `<span class="inline-flex align-middle ms-1 opacity-70 cursor-help" title="${SC.esc(d.detail)}" aria-label="${SC.esc(d.detail)}" role="img">${SC.icon('info', 'w-3.5 h-3.5')}</span>` : '');
    const id = `sum-discounts-${++discountsSeq}`, open = SC.ui.discountsOpen;
    return `<dl class="grid grid-cols-[minmax(0,1fr)] gap-3 text-sm tabular" data-summary-lines>
        ${charges.map((c) => `<div class="${row}"><dt class="${label} text-muted">${c.label}${c.note ? `<span class="block text-xs">${c.note}</span>` : ''}</dt><dd class="${amount}">${SC.moneyHtml(c.amount)}</dd></div>`).join('')}
        ${q.fees > 0 ? `<div class="${row}" data-port-tax><dt class="${label} text-muted">${SC.t('ui.details.port_tax')}<span class="block text-xs">${SC.moneyHtml(q.portTax)} × ${Math.round(q.fees / q.portTax)}</span></dt><dd class="${amount}">${SC.moneyHtml(q.fees)}</dd></div>` : ''}
        ${box ? `<div class="${row} pt-3 border-t border-line font-bold" data-subtotal><dt class="${label}">${SC.t('ui.details.charges_subtotal')}</dt><dd class="${amount}">${SC.moneyHtml(SC.publicSubtotal(q))}</dd></div>` : ''}
        ${applied.map((d) => `<div class="${row} font-semibold text-discount" data-discount-line${d.id ? `="${d.id}"` : ''}><dt class="${label}">${SC.esc(d.name)}${info(d)}</dt><dd class="${amount}">${SC.moneyHtml(-d.amount)}</dd></div>`).join('')}
      </dl>
      ${box ? `<button type="button" class="mt-3 inline-flex items-center gap-1 text-xs font-bold text-[#12805C] hover:underline" data-discounts-toggle aria-expanded="${open}" aria-controls="${id}">
          <span data-discounts-label>${SC.t(`ui.details.${open ? 'discount_details_hide' : (q.agent ? 'discount_details_show_agent' : 'discount_details_show')}`)}</span>${SC.icon('chevron-down', 'w-3.5 h-3.5 transition-transform duration-300 ' + (open ? 'rotate-180' : ''))}
        </button>
        <div class="sum-fold ${open ? 'is-open' : ''}" id="${id}" data-discounts-panel data-show-key="${q.agent ? 'discount_details_show_agent' : 'discount_details_show'}"><div>${box}</div></div>` : ''}`;
  };
  // Opens / folds every discounts panel on the page (sidebar and mobile copy) without re-rendering the summary
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-discounts-toggle]');
    if (!btn) return;
    SC.ui.discountsOpen = btn.getAttribute('aria-expanded') !== 'true';
    document.querySelectorAll('[data-discounts-toggle]').forEach((b) => {
      const panel = b.nextElementSibling;
      if (!panel || !panel.matches('[data-discounts-panel]')) return;
      b.setAttribute('aria-expanded', SC.ui.discountsOpen);
      panel.classList.toggle('is-open', SC.ui.discountsOpen);
      b.querySelector('svg').classList.toggle('rotate-180', SC.ui.discountsOpen);
      b.querySelector('[data-discounts-label]').textContent = SC.t(`ui.details.${SC.ui.discountsOpen ? 'discount_details_hide' : panel.dataset.showKey}`);
    });
  });
  /* The net total row (at the bottom of a summary card, outside its scroll). saving (subtotal − net total) > 0 puts
     right above it the green "Total commission & discounts −X" line (agents; "Total discounts" for everyone else)
     and the "Scroll down to view…" pill, hidden until wireSummary sees the discount lines are scrolled out of view. */
  SC.ui.netTotal = (total, { saving = 0, agent = false } = {}) => `${Math.round(saving) > 0 ? `<button type="button" class="sum-cue" data-scroll-cue hidden><span>${SC.t(agent ? 'ui.details.scroll_cue_agent' : 'ui.details.scroll_cue')}</span>${SC.icon('chevron-down', 'w-4 h-4')}</button>
      <p class="mb-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-0.5 text-sm font-bold text-discount" data-savings-badge>
        <span class="inline-flex items-center gap-1.5">${SC.icon('tag', 'w-4 h-4')}${SC.t(agent ? 'ui.details.savings_badge_agent' : 'ui.details.savings_badge')}</span><span class="tabular whitespace-nowrap">${SC.moneyHtml(-saving)}</span>
      </p>` : ''}<div class="flex flex-wrap items-end justify-between gap-x-3 gap-y-1" data-net-total>
      <p class="min-w-0"><span class="block font-bold text-base">${SC.t('ui.details.net_total')}</span><span class="text-xs font-semibold text-lagoon-600">${SC.t('ui.details.tax_included')}</span></p>
      <p class="ms-auto font-display font-bold text-xl sm:text-2xl text-ocean-800 whitespace-nowrap tabular">${SC.moneyHtml(total)}</p>
    </div>`;
  // What a quote takes off the public subtotal (commission + offers + promo code), for the badge above
  SC.quoteSaving = (q) => Math.max(0, SC.publicSubtotal(q) - q.total);
  /* The scroll of a sidebar summary card (.summary-card in theme.css), set up again after every render (pages
     replace the card's HTML on each guest / cabin / currency change):
       - keeps the scroll position across renders
       - .is-end on .sum-body (scrollTop + clientHeight >= scrollHeight, or nothing to scroll) hides the bottom fade
       - the "Scroll down to view…" pill shows only while the first discount line (or the details link) sits below
         the visible part and the user has not scrolled yet; a click scrolls smoothly to the end. It is moved from the
         foot (SC.ui.netTotal) into the bottom edge of the scrolling part (.sum-cue-wrap), where the content is cut
       - once per page, the first time discounts are hidden below, the part "peeks": it scrolls down a little and
         back, so it is seen to move */
  let peeked = false;
  const wireSummary = (card) => {
    const body = card.querySelector(':scope > .sum-body');
    if (!body || body.dataset.wired) return;
    body.dataset.wired = '1';
    const cue = card.querySelector('[data-scroll-cue]');
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    let peeking = false;
    if (cue) { const wrap = document.createElement('div'); wrap.className = 'sum-cue-wrap'; wrap.appendChild(cue); body.appendChild(wrap); }
    const update = () => {
      const over = body.scrollHeight - body.clientHeight > 2;
      body.classList.toggle('is-end', !over || body.scrollTop + body.clientHeight >= body.scrollHeight - 2);
      if (!cue || peeking) return;
      const target = body.querySelector('[data-discount-line], [data-discounts-toggle]');
      const below = target && target.getBoundingClientRect().bottom > body.getBoundingClientRect().bottom - 8;
      cue.hidden = !(over && below && body.scrollTop < 4);
      if (!cue.hidden && !peeked && !still) {
        peeked = peeking = true;
        setTimeout(() => body.scrollTo({ top: Math.min(48, body.scrollHeight - body.clientHeight), behavior: 'smooth' }), 400);
        setTimeout(() => body.scrollTo({ top: 0, behavior: 'smooth' }), 1100);
        setTimeout(() => { peeking = false; update(); }, 1700);
      }
    };
    body.scrollTop = card.sumScrollTop || 0;
    body.addEventListener('scroll', () => { card.sumScrollTop = body.scrollTop; update(); }, { passive: true });
    if (cue) cue.addEventListener('click', () => body.scrollTo({ top: body.scrollHeight, behavior: still ? 'auto' : 'smooth' }));
    // Content growing (details opened) or the card resized changes what overflows
    if ('ResizeObserver' in window) {
      const ro = new ResizeObserver(update);
      ro.observe(body); [...body.children].forEach((c) => ro.observe(c));
    }
    update();
  };
  const watchSummaries = () => document.querySelectorAll('.summary-card').forEach((card) => {
    if (card.dataset.sumWatch) return;
    card.dataset.sumWatch = '1';
    new MutationObserver(() => wireSummary(card)).observe(card, { childList: true });
    wireSummary(card);
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watchSummaries); else watchSummaries();
  SC.detailsUrl = (v) => SC.route('details', { cruise: v.cruiseId }) + (v.sailingId ? `?sailing=${encodeURIComponent(v.sailingId)}` : '');

  /* Sailing card — one departure, shaped like a boarding pass.
     layout: 'grid' (stacked) | 'list' (horizontal from md up). perfBg = parent background.
     Step 65: the dates sit at the bottom of the body (mt-auto) and the title is at most 3 lines (.sail-title), so
     dates, prices and buttons line up across a row; the price + buttons foot (.sail-foot, a CSS container) puts the
     buttons on their own row when the card is too narrow for both (theme.css), so nothing is cut off. */
  SC.ui.sailingCard = (v, { layout = 'grid', perfBg = '#F5F8FB', alsoDates = [] } = {}) => {
    const also = alsoDates.length ? `<p class="mt-3 text-xs text-muted flex items-center gap-1.5">${SC.icon('calendar', 'w-3.5 h-3.5')} ${SC.t('ui.card.also_departs', { dates: alsoDates.slice(0, 2).map((d) => SC.fmtDate(d, { day: 'numeric', month: 'short' })).join(SC.lang() === 'ar' ? '، ' : ', ') })}${alsoDates.length > 2 ? SC.t('ui.card.and_more', { count: alsoDates.length - 2 }) : ''}</p>` : '';
    const dateCol = (label, val) => `<div><dt class="text-xs text-muted font-semibold">${label}</dt><dd class="font-bold text-[0.95rem] mt-0.5 tabular">${val}</dd></div>`;
    const dates = `<dl class="grid grid-cols-3 gap-3 mt-4">
        ${dateCol(SC.t('ui.card.departs'), SC.fmtDate(v.departure, { day: 'numeric', month: 'short' }))}
        ${dateCol(SC.t('ui.card.returns'), SC.fmtDate(v.returnDate, { day: 'numeric', month: 'short' }))}
        ${dateCol(SC.t('ui.card.length'), SC.tc('nights', v.nights))}
      </dl>`;
    // No priced cabin at all → fromPrice is Infinity: never "$∞"
    const soldOutTag = v.allSoldOut ? `<p class="text-xs font-bold text-rose-600 mt-0.5">${SC.t('ui.details.sold_out')}</p>`
      // Bookings paused for this cruise (Admin → Cruises): the price stays, with the note under it
      : v.cruise && v.cruise.bookingPaused ? `<p class="text-xs font-bold text-sun-600 mt-0.5">${SC.t('ui.card.bookings_paused')}</p>` : '';
    // An offer lowers the price: the price before it, struck through
    const before = !v.allSoldOut && Number.isFinite(v.fromBefore) && v.fromBefore - v.fromPrice >= 0.5
      ? `<p class="text-xs font-semibold text-muted line-through tabular whitespace-nowrap" data-price-before>${SC.moneyHtml(v.fromBefore)}</p>` : '';
    const priceBlock = Number.isFinite(v.fromPrice)
      ? `<div><p class="text-xs text-muted font-semibold">${SC.t('ui.from_per_person')}</p>${before}<p class="font-display font-bold text-xl tabular whitespace-nowrap ${v.allSoldOut ? 'text-muted line-through' : 'text-ocean-800'}">${SC.moneyHtml(v.fromPrice)}</p>${soldOutTag}</div>`
      : `<div><p class="font-display font-bold text-lg text-rose-600">${SC.t('ui.details.sold_out')}</p></div>`;
    const actions = `<div class="sail-actions">
        <a href="${SC.whatsapp(SC.t('ui.card.whatsapp_message', { cruise: v.name, date: SC.fmtDate(v.departure) }))}" target="_blank" rel="noopener" class="icon-btn" aria-label="${SC.t('ui.card.ask_whatsapp')}">${SC.icon('chat', 'w-5 h-5')}</a>
        <a href="${SC.detailsUrl(v)}" class="btn btn-accent btn-sm">${SC.t('ui.card.select')}</a>
      </div>`;
    // The photo opens the cruise too (a second link to the same page, so it is skipped by keyboard and screen readers)
    const media = `<div class="relative img-zoom ${layout === 'list' ? 'md:w-[38%] aspect-[16/10] md:aspect-auto' : 'aspect-[16/10]'}">
        <a href="${SC.detailsUrl(v)}" class="absolute inset-0" tabindex="-1" aria-hidden="true"><img src="${v.image}" alt="${SC.esc(SC.t('ui.card.image_alt', { cruise: v.name, ship: v.ship }))}" loading="lazy" class="absolute inset-0 w-full h-full object-cover"></a>
        <div class="absolute top-3 start-3 end-[60px] flex flex-wrap gap-1.5 pointer-events-none">${SC.ui.tags(v)}</div>
        <div class="absolute top-3 end-3">${SC.ui.favBtn(v.cruiseId, 'bg-white/95 border-transparent')}</div>
      </div>`;
    const body = `<p class="text-xs font-bold text-lagoon-600 flex items-center gap-1.5">${SC.icon('ship', 'w-4 h-4')} ${SC.t('ui.card.ship_from', { ship: v.ship, port: SC.port(v.departurePort) })}</p>
        <div class="flex items-start justify-between gap-3 mt-1.5">
          <h3 class="sail-title font-display font-semibold text-lg leading-snug" title="${SC.esc(v.name)}"><a href="${SC.detailsUrl(v)}" class="hover:text-ocean-600">${SC.esc(v.name)}</a></h3>
          ${SC.ui.stars(v.rating)}
        </div>
        ${SC.ui.route(v.route, 'mt-2')}
        ${also}
        <div class="mt-auto">${dates}</div>`;

    if (layout === 'list') {
      return `<article class="card card-hover overflow-hidden flex flex-col md:flex-row" style="--perf-bg:${perfBg}">
        ${media}
        <div class="flex-1 p-5 md:p-6 flex flex-col">${body}</div>
        <div class="perf-x md:hidden"></div>
        <div class="sail-foot md:perf-y md:w-56 shrink-0 p-5 md:p-6 flex flex-col justify-center md:border-s-2 md:border-dashed md:border-line"><div class="sail-foot-row">${priceBlock}${actions}</div></div>
      </article>`;
    }
    return `<article class="card card-hover overflow-hidden flex flex-col h-full" style="--perf-bg:${perfBg}">
      ${media}
      <div class="p-5 flex-1 flex flex-col">${body}</div>
      <div class="perf-x"></div>
      <div class="sail-foot px-5 py-4"><div class="sail-foot-row">${priceBlock}${actions}</div></div>
    </article>`;
  };

  /* Guest counter row (Adult / Child / Infant) */
  SC.ui.counterRow = (band, value, { min = 0, max = 9 } = {}) => {
    // Laravel: label and hint come from Admin → Age bands, already in the page language (SC_DATA)
    const B = D.ageBands[band] || { label: SC.t(`bands.${band}.label`), hint: SC.t(`bands.${band}.hint`) };
    const group = SC.lang() === 'ar' ? B.label : `${B.label}s`;
    return `<div class="flex items-center justify-between gap-4 py-3" data-counter="${band}">
      <div><p class="font-bold">${B.label}</p><p class="text-xs text-muted">${B.hint}</p></div>
      <div class="counter" role="group" aria-label="${group}">
        <button type="button" data-step="-1" aria-label="${SC.t('bands.fewer')} ${group.toLowerCase()}" ${value <= min ? 'disabled' : ''}>${SC.icon('minus', 'w-4 h-4')}</button>
        <output aria-live="polite">${value}</output>
        <button type="button" data-step="1" aria-label="${SC.t('bands.more')} ${group.toLowerCase()}" ${value >= max ? 'disabled' : ''}>${SC.icon('plus', 'w-4 h-4')}</button>
      </div>
    </div>`;
  };
  /* Wires counters inside root. getLimits(band, guests) → {min,max}. onChange(guests). */
  SC.ui.bindCounters = (root, guests, onChange, getLimits = () => ({ min: 0, max: 9 })) => {
    const paint = () => SC.$$('[data-counter]', root).forEach((row) => {
      const b = row.dataset.counter; const { min, max } = getLimits(b, guests);
      row.querySelector('output').textContent = guests[b];
      row.querySelector('[data-step="-1"]').disabled = guests[b] <= min;
      row.querySelector('[data-step="1"]').disabled = guests[b] >= max;
    });
    root.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-step]'); if (!btn) return;
      const b = btn.closest('[data-counter]').dataset.counter; const { min, max } = getLimits(b, guests);
      guests[b] = Math.min(max, Math.max(min, guests[b] + Number(btn.dataset.step)));
      paint(); onChange && onChange(guests);
    });
    paint();
    return paint;
  };

  /* Terms & Cancellation modal — opens without leaving the page, so booking data is kept */
  // SC_DATA.terms has the intro and the cancellation table (App\Support\Terms::summary()); the numbered sections are
  // long, so they are loaded once from /terms/data (TermsController::data()) when the pop-up first opens.
  // Lists: same markup as resources/views/pages/partials/terms-list.blade.php; ps-* keeps the bullets right in Arabic.
  const termsList = (items, nested = false) => `<ul class="${nested ? 'mt-2 grid gap-1.5 list-[circle] ps-5' : 'mt-2 grid gap-2 list-disc ps-5 marker:text-ocean-400'}">${items.map((i) => (typeof i === 'string'
    ? `<li>${SC.esc(i)}</li>`
    : `<li>${SC.esc(i.text)}${termsList(i.items, true)}</li>`)).join('')}</ul>`;
  let termsData = null;
  const loadTerms = () => {
    termsData ??= fetch(D.terms.dataUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error(r.status))))
      .catch((e) => { termsData = null; throw e; }); // tried again next time
    return termsData;
  };

  SC.ui.openTerms = (focus = 'terms') => {
    const t = D.terms;
    const body = SC.ensureModal('terms-modal', { title: SC.t('ui.terms.title'), width: '720px' });
    body.innerHTML = `
      <section id="terms-sec" class="scroll-mt-24">
        <h3 class="font-display font-semibold text-lg mb-3">${SC.t('ui.terms.terms')}</h3>
        <div class="grid gap-3 text-[0.95rem] leading-relaxed text-ink/90">${t.text.map((p) => `<p>${SC.esc(p)}</p>`).join('')}</div>
        <div id="terms-sections" class="text-[0.95rem] leading-relaxed text-ink/90" aria-live="polite">
          ${t.dataUrl ? `<p class="mt-5 text-sm text-muted">${SC.t('ui.terms.loading')}</p>` : ''}
        </div>
      </section>
      <section id="cancel-sec" class="mt-8 scroll-mt-24">
        <h3 class="font-display font-semibold text-lg mb-1">${SC.t('ui.terms.cancellation')}</h3>
        <p class="text-sm text-muted mb-4">${SC.t('ui.terms.intro')}</p>
        <div class="overflow-x-auto"><table class="w-full text-sm border border-line rounded-xl overflow-hidden">
          <thead class="bg-ocean-50 text-ocean-800"><tr><th class="text-start p-3">${SC.t('ui.terms.when')}</th><th class="text-start p-3">${SC.t('ui.terms.penalty')}</th></tr></thead>
          <tbody>${t.cancellation.map(([w, p]) => `<tr class="border-t border-line"><td class="p-3">${SC.esc(w)}</td><td class="p-3 font-bold">${SC.esc(p)}</td></tr>`).join('')}</tbody>
        </table></div>
        ${t.notes?.length ? `<div class="text-sm leading-relaxed text-ink/90 mt-2">${termsList(t.notes)}</div>` : ''}
      </section>
      <div class="mt-8 flex flex-wrap items-center justify-between gap-3">
        ${t.url ? `<a href="${SC.esc(t.url)}" target="_blank" rel="noopener" class="text-sm font-bold text-ocean-600 underline">${SC.t('ui.terms.full_page')}</a>` : '<span></span>'}
        <button class="btn btn-primary" data-modal-close>${SC.t('ui.terms.back')}</button>
      </div>`;
    SC.modal.open('terms-modal');
    const scroll = () => SC.$(focus === 'cancellation' ? '#cancel-sec' : '#terms-sec')?.scrollIntoView({ block: 'start' });
    setTimeout(scroll, 60);

    if (!t.dataUrl) return;
    loadTerms().then((data) => {
      const box = body.querySelector('#terms-sections');
      if (!box) return;
      box.innerHTML = data.sections.map((s, i) => `
        <section class="mt-6">
          <h4 class="font-display font-semibold text-base text-ink"><span class="tabular text-ocean-600">${i + 1}.</span> ${SC.esc(s.title)}</h4>
          ${termsList(s.items)}
        </section>`).join('');
      // The sections push the cancellation table down: keep it in view when that is what was asked for
      if (focus === 'cancellation') scroll();
    }).catch(() => {
      const box = body.querySelector('#terms-sections');
      if (box) box.innerHTML = `<p class="mt-5 text-sm text-muted">${SC.t('ui.terms.failed')} <a href="${SC.esc(t.url)}" class="font-bold text-ocean-600 underline">${SC.t('ui.terms.full_page')}</a></p>`;
    });
  };

  /* Cabin details modal with gallery (used on details page and booking review) */
  SC.ui.openCabin = (cabinId, onSelect) => {
    const c = SC.getCabin(cabinId);
    const body = SC.ensureModal('cabin-modal', { title: `${c.nameEn}`, width: '880px' });
    const spec = (icon, label, val) => val ? `<div class="flex gap-3"><span class="grid place-items-center w-10 h-10 rounded-xl bg-ocean-50 text-ocean-600 shrink-0">${SC.icon(icon)}</span><div><p class="text-xs font-semibold text-muted">${label}</p><p class="font-bold text-sm">${val}</p></div></div>` : '';
    body.innerHTML = `
      <div class="grid gap-3">
        <div class="relative rounded-2xl overflow-hidden min-h-[240px] h-[250px] sm:h-[380px] md:min-h-0 md:h-auto md:aspect-[16/9] bg-ocean-50"><img id="cab-main" src="${c.images[0]}" alt="${c.nameEn}" class="absolute inset-0 block w-full h-full object-cover" loading="eager" decoding="async"></div>
        <div class="flex gap-2 overflow-x-auto no-scrollbar" role="tablist" aria-label="${SC.t('ui.cabin.photos')}">
          ${c.images.map((src, i) => `<button class="shrink-0 w-24 h-16 rounded-xl overflow-hidden border-2 ${i === 0 ? 'border-ocean-500' : 'border-transparent'}" data-cab-thumb="${i}" aria-label="${SC.t('ui.photo_n', { n: i + 1 })}"><img src="${src}" alt="" class="w-full h-full object-cover"></button>`).join('')}
        </div>
      </div>
      <div class="mt-6 flex flex-wrap items-baseline justify-between gap-2">
        <div><p class="font-display font-semibold text-xl">${c.nameEn}</p></div>
        ${c.balcony ? `<span class="tag tag-lagoon">${SC.icon('sun', 'w-4 h-4')} ${SC.t('ui.cabin.private_balcony')}</span>` : `<span class="tag tag-ocean">${SC.t('ui.cabin.no_balcony')}</span>`}
      </div>
      <p class="mt-3 leading-relaxed text-ink/90 max-w-[70ch]">${c.description}</p>
      <div class="grid sm:grid-cols-2 gap-4 mt-6">
        ${spec('users', SC.t('ui.cabin.max_guests'), SC.t('ui.guests_up_to', { count: c.maxGuests }))}
        ${spec('size', SC.t('ui.cabin.cabin_size'), c.size + (c.balcony ? ` + ${SC.t('ui.balcony_size', { size: c.balcony })}` : ''))}
        ${spec('bed', SC.t('ui.cabin.beds'), c.beds)}
        ${spec('home', SC.t('ui.cabin.bedroom'), c.bedroom)}
      </div>
      <h4 class="font-display font-semibold mt-7 mb-3">${SC.t('ui.cabin.in_cabin')}</h4>
      <ul class="grid sm:grid-cols-2 gap-2.5">${c.features.map((f) => `<li class="flex items-center gap-2.5 text-sm">${SC.icon('check', 'w-4 h-4 text-lagoon-600')}${f}</li>`).join('')}</ul>
      ${onSelect ? `<div class="mt-8 flex justify-end gap-2"><button class="btn btn-outline" data-modal-close>${SC.t('ui.close')}</button><button class="btn btn-accent" id="cab-modal-select">${SC.t('ui.cabin.choose')}</button></div>` : ''}`;
    body.addEventListener('click', (e) => {
      const th = e.target.closest('[data-cab-thumb]'); if (!th) return;
      SC.$('#cab-main', body).src = c.images[th.dataset.cabThumb];
      SC.$$('[data-cab-thumb]', body).forEach((b) => b.classList.toggle('border-ocean-500', b === th));
      SC.$$('[data-cab-thumb]', body).forEach((b) => b.classList.toggle('border-transparent', b !== th));
    });
    SC.$('#cab-modal-select', body)?.addEventListener('click', () => { SC.modal.close('cabin-modal'); onSelect(cabinId); });
    SC.modal.open('cabin-modal');
  };

  /* ------------------------------------------------------------------
     10. BOOT
     ------------------------------------------------------------------ */
  // Laravel: <html lang/dir> come from the server (sc_lang cookie); the old localStorage "sc_dir" preview is gone
  document.addEventListener('DOMContentLoaded', () => {
    SC.renderHeader();
    SC.renderFooter();
    SC.hydrateIcons();
    document.dispatchEvent(new CustomEvent('sc:ready'));
  });
})();
