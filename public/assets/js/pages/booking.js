/* =====================================================================
   Booking flow — booking.html  (#guests → #review → confirmation.html)
   Doc 4: one form per traveller, DOB must match the age band, primary
          guest adds email + mobile with country code.
   Doc 5: review page with detailed price and terms checkbox.
          "Confirm booking" creates the booking reference; then the guest
          pays on EasyKash when online payment is on (step 63), otherwise
          goes straight to the confirmation page (payment arranged offline).
   Step 63: on sailings more than 90 days away (Cairo time), a payment plan
          card: a 15% deposit now (balance 60 days before departure) or the
          full amount (SC_DATA.deposit, App\Services\DepositPlan).
   Laravel: all words come from lang/{en,ar}/site.php → booking (SC.t / SC.tc),
   so the page follows the language of the header's عربي button.
   ===================================================================== */
document.addEventListener('sc:ready', () => {
  const D = window.SC_DATA, { $, $$ } = SC;
  const t = (key, r) => SC.t(`booking.${key}`, r);
  const err = (key, r) => SC.t(`booking.errors.${key}`, r);
  const comma = SC.lang() === 'ar' ? '، ' : ', ';
  let b = SC.booking.get();

  /* ---------- Guard: nothing in the session ---------- */
  const demoBooking = () => {
    const c = D.cruises[0]; const s = c.sailings.find((x) => SC.bookingOpen(x.departure)) || c.sailings[0]; const v = SC.sailingView(c, s);
    // Laravel: the first cabin type on sale on that date (cabin ids come from the admin, e.g. "balcony" or "BC")
    const rooms = [{ cabinId: v.availableCabins[0], guests: { adult: 2, child: 1, infant: 0 } }];
    return { cruiseId: c.id, sailingId: s.id, cruiseName: c.name, ship: v.ship, departure: v.departure, returnDate: v.returnDate, nights: c.nights,
      departurePort: c.departurePort, arrivalPort: c.arrivalPort, currency: D.currency, fromPrice: v.fromPrice, rooms, cabinId: rooms[0].cabinId, guests: rooms[0].guests };
  };
  /* Laravel (step 15): b.rooms = [{ cabinId, guests }, …] — one entry per cabin. A session saved before (one cabin,
     travellers keyed "adult-1") becomes one room with travellers keyed "r1-adult-1". */
  if (b && !b.rooms && b.cabinId) {
    b.rooms = [{ cabinId: b.cabinId, guests: b.guests }];
    b.travellers = Object.fromEntries(Object.entries(b.travellers || {}).map(([k, v]) => [/^r\d+-/.test(k) ? k : `r1-${k}`, v]));
  }
  if (!b || !b.rooms || !b.rooms.length || !SC.findSailing(b.sailingId) || b.rooms.some((r) => !SC.getCabin(r.cabinId))) {
    $('#no-booking').classList.remove('hidden');
    $('#stepper').classList.add('invisible');
    $('#back-to-details').href = SC.route('catalog');
    $('#load-demo').addEventListener('click', () => { SC.booking.set(demoBooking()); location.hash = 'guests'; location.reload(); });
    // Step 59: the saved sailing closed for booking (00:00 Cairo time the day before departure): say why
    if (b && b.departure && !SC.bookingOpen(b.departure)) SC.toast(err('sailing_closed'), 'error');
    return;
  }
  /* Bookings paused for this cruise (Admin → Cruises; the server refuses anyway): the notice instead of the form. The
     session is kept, so the guest can carry on once it opens again. */
  if (SC.findSailing(b.sailingId).cruise.bookingPaused) {
    $('#cruise-paused').classList.remove('hidden');
    $('#stepper').classList.add('invisible');
    const back = SC.detailsUrl({ cruiseId: b.cruiseId, sailingId: b.sailingId });
    $('#back-to-details').href = back;
    $('[data-cruise-paused-back]').href = back;
    return;
  }
  // Laravel: the session booking is cleared once the server confirms it, so it can't be confirmed twice.
  $('#flow').classList.remove('hidden');

  const { cruise, sailing } = SC.findSailing(b.sailingId);
  const rooms = b.rooms.map((r, i) => ({ ...r, i, cabin: SC.getCabin(r.cabinId), label: SC.t('ui.details.cabin_n', { n: i + 1 }) }));
  const several = rooms.length > 1;
  const cabin = rooms[0].cabin;
  const guestsTotal = rooms.reduce((t, r) => ({ adult: t.adult + r.guests.adult, child: t.child + r.guests.child, infant: t.infant + r.guests.infant }), { adult: 0, child: 0, infant: 0 });
  const detailsUrl = SC.detailsUrl({ cruiseId: cruise.id, sailingId: sailing.id }) + '#cabins';
  $('#back-to-details').href = detailsUrl;
  $$('[data-back-details]').forEach((a) => (a.href = detailsUrl));
  // Names in the page language (the session keeps what was saved in the language of the details page)
  const cruiseName = cruise.name;
  const shipName = SC.getShip(cruise.shipId).name;

  b.travellers = b.travellers || {};
  b.contact = b.contact || { email: '', dial: (D.phone || {}).defaultDial || '+20', phone: '' };
  // Example number in the mobile field for the chosen code (the countries with their own rule in phoneError())
  const phonePlaceholder = (dial) => ({ '+20': '1X XXXX XXXX', '+966': '5X XXX XXXX' })[dial] || '';
  const save = () => SC.booking.set(b);
  D.promos = D.promos || {};
  // Each cabin with its travellers ("r2-adult-1" → "adult-1" of cabin 2), so offers by age see the dates of birth
  const roomTravellers = (i) => Object.fromEntries(Object.entries(b.travellers || {})
    .filter(([k]) => k.startsWith(`r${i + 1}-`)).map(([k, v]) => [k.slice(`r${i + 1}-`.length), v]));
  const quote = (code = b.promoCode) => SC.quoteRooms({
    cruise, sailing, rooms: b.rooms.map((r, i) => ({ ...r, travellers: roomTravellers(i) })), promoCode: D.promos[code] ? code : null
  });
  // Offers (Admin → Offers, step 26): "Offer: Summer deal" and what it takes off
  const offerLabel = (o) => t('offer', { name: o.name });
  // How the offer's amount was worked out, under its name (SC.offerHint), e.g. "Child's price as 3rd guest $603 · pays only $110"
  // wrap: the narrow sidebar lets the equation break before "−", "×", "=" (amounts themselves still never break),
  // otherwise its unbreakable width stretches the summary and pushes every amount off the card
  const offerHint = (o, wrap = false) => {
    let h = SC.offerHint(o);
    if (!h) return '';
    if (wrap) h = h.replace(/ ([−×=·]) /g, ' $1 ');
    return `<span class="block text-xs font-normal text-muted mt-0.5 leading-relaxed" data-offer-hint>${SC.esc(h)}</span>`;
  };
  // r.data.message: why a code is refused (unknown, flash offer over, used up, for other cruises, …), kept for the
  // promo form; r.data.reason: its key (e.g. promo_not_for_sailing)
  let promoRefusal = '';
  let promoReason = '';
  const checkPromo = async (code) => {
    // Step 58: with the cabins too, so a code for other cruises / dates / cabin types is refused saying where it works
    const r = await SC.api('POST', SC.route('bookingPromo'), { code, sailing: b.sailingId, cabins: b.rooms.map((room) => room.cabinId) });
    if (r.ok) D.promos[r.data.code] = r.data;
    promoRefusal = r.ok ? '' : (r.data && r.data.message) || '';
    promoReason = r.ok ? '' : (r.data && r.data.reason) || '';
    return r.ok;
  };
  // Step 58: "This promo code is not valid for the selected cruise or sailing date. It works on: 7 nights · from Jeddah."
  const notApplicableError = (code, reason) => {
    const where = ((D.promos[code] || {}).scope || {}).summary;
    return err(reason) + (where ? ` ${err('promo_valid_on', { where })}` : '');
  };
  // "This code needs a booking of at least EGP 5,000 …" (the code's own currency is in the server's message; here USD
  // shown in the visitor's currency)
  const minimumError = (code) => err('promo_minimum', { amount: SC.money((D.promos[code] || {}).minAmount || 0) });

  /* ---------- Step 48: flash offer codes ----------
     The code claimed in the pop-up (SC.flashClaim) is applied on its own when no other code is in, once the server
     says it still works for this visitor. A code with a flash window is dropped when the window ends (the price is
     shown again without it, and the server would refuse it anyway). */
  let expiryTimer = null;
  const dropPromo = (message) => {
    if (!b.promoCode) return;
    delete b.promoCode; save(); renderSummary(); if (location.hash === '#review') renderReview();
    if (message) SC.toast(message, 'error');
  };
  const watchExpiry = () => {
    clearTimeout(expiryTimer);
    const ends = b.promoCode && (D.promos[b.promoCode] || {}).endsAt;
    if (!ends) return;
    const ms = Date.parse(ends) - Date.now() + 1000;
    expiryTimer = setTimeout(() => dropPromo(err('promo_expired')), Math.min(Math.max(ms, 0), 2147483647));
  };
  const applyFlash = async (announce) => {
    const c = SC.flashClaim.get();
    if (!c || b.promoCode) return;
    if (!(await checkPromo(c.code))) {
      // Step 58: a flash code for other cruises / dates / cabins stays claimed (for another booking); the guest is told why
      if (promoReason.startsWith('promo_not_for_')) { if (promoRefusal) SC.toast(promoRefusal, 'error'); return; }
      SC.flashClaim.clear(); if (announce && promoRefusal) SC.toast(promoRefusal, 'error'); return;
    }
    const q = quote(c.code);
    if (q.promoNotApplicable) { SC.toast(notApplicableError(c.code, q.promoNotApplicable), 'error'); return; }
    if (q.promoBlocked || q.promoBelowMinimum) {
      if (announce) SC.toast(q.promoBlocked ? err('promo_not_combinable') : minimumError(c.code), 'error');
      return;
    }
    b.promoCode = c.code; save(); renderSummary(); if (location.hash === '#review') renderReview();
    SC.toast(SC.t('flash.applied', { code: c.code }));
    watchExpiry();
  };
  document.addEventListener('sc:flash-claimed', () => applyFlash(true));
  document.addEventListener('sc:flash-ended', (e) => { if (b.promoCode === e.detail.code) dropPromo(err('promo_expired')); });

  /* ---------- Traveller slots per cabin: Adult 1, Adult 2, Child 1, Infant 1 ... ---------- */
  // key "r2-adult-1" = cabin 2, adult 1 (the server receives "adult-1" inside cabin 2). The primary guest is
  // cabin 1's first adult, who also gives the contact details.
  const slots = [];
  rooms.forEach((r) => ['adult', 'child', 'infant'].forEach((band) => {
    for (let n = 1; n <= r.guests[band]; n++) slots.push({ room: r.i, band, n, key: `r${r.i + 1}-${band}-${n}`, primary: r.i === 0 && band === 'adult' && n === 1 });
  }));

  // Date-picker bounds per band, relative to the departure date
  const shift = (iso, { y = 0, m = 0, d = 0 }) => { const t = SC.parseDate(iso); t.setFullYear(t.getFullYear() + y, t.getMonth() + m, t.getDate() + d); return SC.toISO(t); };
  const today = SC.toISO(new Date());
  const minIso = (a, c) => (a < c ? a : c);
  // Laravel: from Admin → Age bands (SC_DATA.ageBands), e.g. adults 18+, children 2–17, infants 6 months–under 2
  const AB = D.ageBands;
  const dobBounds = {
    adult: { min: '1920-01-01', max: minIso(shift(b.departure, { y: -AB.adult.minYears }), today) },
    child: { min: shift(b.departure, { y: -(AB.child.maxYears + 1), d: 1 }), max: minIso(shift(b.departure, { y: -AB.child.minYears }), today) },
    infant: { min: shift(b.departure, { m: -AB.infant.maxMonthsExclusive, d: 1 }), max: minIso(shift(b.departure, { m: -AB.infant.minMonths }), today) }
  };

  /* ---------- Step 1: render traveller forms ---------- */
  const field = (id, label, control, errText = '', span = '') => `<div class="${span}"><label class="label" for="${id}">${label}</label>${control}<p class="err" id="${id}-err">${errText}</p></div>`;
  const val = (key, f) => SC.esc(b.travellers[key]?.[f] || '');
  // Each cabin has its own heading, its own row of tabs (one per traveller) and shows one form at a time.
  // A cabin with a single traveller gets no tabs.
  const roomSlots = rooms.map((r) => slots.filter((s) => s.room === r.i));
  slots.forEach((s, i) => { s.idx = i; s.pos = roomSlots[s.room].indexOf(s); });
  const tabbed = (s) => roomSlots[s.room].length > 1;
  const tabHtml = (s) => `
    <button type="button" role="tab" id="tab-${s.key}" aria-controls="panel-${s.key}" data-tab="${s.idx}" class="shrink-0 snap-start scroll-mx-1 scroll-mt-4 inline-flex items-center gap-2 rounded-xl border px-3 py-2 text-sm font-semibold transition">
      <span data-tab-mark class="grid place-items-center w-6 h-6 rounded-full text-xs tabular"></span>
      <span class="whitespace-nowrap">${D.ageBands[s.band].label} ${s.n}</span>
      <span class="sr-only" data-tab-state></span>
    </button>`;
  const panelHtml = (s) => {
    const B = D.ageBands[s.band]; const k = s.key; const tr = b.travellers[k] || {};
    const count = roomSlots[s.room].length;
    const nav = tabbed(s) ? `
      <div class="mt-6 pt-5 border-t border-line flex items-center justify-between gap-3">
        ${s.pos ? `<button type="button" class="btn btn-outline btn-sm" data-tab-step="-1">${SC.icon('arrow-left', 'w-4 h-4 rtl:rotate-180')} ${t('prev_guest')}</button>` : '<span></span>'}
        <span class="text-xs font-semibold text-muted tabular">${s.pos + 1} / ${count}</span>
        ${s.pos < count - 1 ? `<button type="button" class="btn btn-primary btn-sm" data-tab-step="1">${t('next_guest')} ${SC.icon('arrow-right', 'w-4 h-4 rtl:rotate-180')}</button>` : '<span></span>'}
      </div>` : '';
    return `<fieldset class="card p-5 sm:p-6 scroll-mt-4" data-traveller="${k}" data-idx="${s.idx}" id="panel-${k}" ${tabbed(s) ? `role="tabpanel" aria-labelledby="tab-${k}"` : ''}>
      <legend class="sr-only">${B.label} ${s.n}</legend>
      <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div class="flex items-center gap-3">
          <span class="grid place-items-center w-11 h-11 rounded-xl ${s.band === 'adult' ? 'bg-ocean-50 text-ocean-600' : s.band === 'child' ? 'bg-lagoon-50 text-lagoon-600' : 'bg-sun-50 text-sun-600'}">${SC.icon(s.band === 'adult' ? 'user' : 'smile', 'w-5 h-5')}</span>
          <div><h2 class="font-display font-semibold text-lg leading-tight">${B.label} ${s.n}</h2><p class="text-xs text-muted">${t('band_hint_on', { hint: B.hint, date: SC.fmtDate(b.departure) })}</p></div>
        </div>
        ${s.primary ? `<span class="tag tag-lagoon">${t('primary_guest')}</span>` : ''}
      </div>
      <div class="grid gap-4 sm:grid-cols-2">
        ${field(`${k}-first`, t('first_name'), `<input id="${k}-first" class="field" dir="ltr" lang="en" autocapitalize="words" spellcheck="false" data-key="${k}" data-f="first" data-rule="name" autocomplete="${s.primary ? 'given-name' : 'off'}" value="${val(k, 'first')}">`)}
        ${field(`${k}-last`, t('last_name'), `<input id="${k}-last" class="field" dir="ltr" lang="en" autocapitalize="words" spellcheck="false" data-key="${k}" data-f="last" data-rule="name" autocomplete="${s.primary ? 'family-name' : 'off'}" value="${val(k, 'last')}">`)}
        ${field(`${k}-dob`, t('dob'), `<input id="${k}-dob" type="text" class="field" data-key="${k}" data-f="dob" data-rule="dob" data-band="${s.band}" value="${val(k, 'dob')}">`)}
        ${field(`${k}-gender`, t('gender'), `<select id="${k}-gender" class="field" data-key="${k}" data-f="gender" data-rule="required"><option value="">${t('select')}</option>${['Male', 'Female'].map((g) => `<option value="${g}" ${tr.gender === g ? 'selected' : ''}>${SC.genderLabel(g)}</option>`).join('')}</select>`, err('gender'))}
        ${field(`${k}-nat`, t('nationality'), `<select id="${k}-nat" class="field" data-key="${k}" data-f="nationality" data-rule="required"><option value="">${t('select_nationality')}</option>${D.nationalities.map((n) => `<option value="${SC.esc(n)}" ${tr.nationality === n ? 'selected' : ''}>${SC.esc(SC.natLabel(n))}</option>`).join('')}</select>`, err('nationality'), 'sm:col-span-2')}
      </div>
      ${s.primary ? `
      <div class="mt-6 pt-5 border-t border-line">
        <h3 class="font-bold">${t('contact')}</h3>
        <p class="text-sm text-muted mt-0.5 mb-4">${t('contact_intro')}</p>
        <div class="grid gap-4 sm:grid-cols-2">
          ${field('c-email', t('email'), `<input id="c-email" type="email" class="field" dir="ltr" data-contact="email" data-rule="email" autocomplete="email" placeholder="name@example.com" value="${SC.esc(b.contact.email)}">`)}
          ${field('c-phone', t('mobile'), `<div dir="ltr">
              <input type="hidden" id="c-dial" value="${SC.esc(b.contact.dial)}">
              <input id="c-phone" type="tel" inputmode="tel" class="field tabular" data-contact="phone" data-rule="phone" autocomplete="tel-national" placeholder="${phonePlaceholder(b.contact.dial)}" value="${SC.esc(b.contact.phone)}">
            </div>`)}
        </div>
      </div>` : ''}
      ${nav}
    </fieldset>`;
  };
  $('#traveller-forms').innerHTML = rooms.map((r) => `
    <section class="grid gap-3 ${r.i ? 'mt-4' : ''}" data-room="${r.i}">
      ${several ? `<h2 class="font-display font-semibold text-xl">${r.label} · ${SC.esc(r.cabin.nameEn)} <span class="text-sm font-normal text-muted">(${SC.guestText(r.guests)})</span></h2>` : ''}
      ${roomSlots[r.i].length > 1 ? `<div role="tablist" aria-label="${several ? r.label : t('guest_tabs')}" class="-mx-1 px-1 pb-1 flex gap-2 overflow-x-auto snap-x [scrollbar-width:thin]">${roomSlots[r.i].map(tabHtml).join('')}</div>` : ''}
      ${roomSlots[r.i].map(panelHtml).join('')}
    </section>`).join('');

  /* ---------- Validation (same rules and words as App\Http\Requests\ConfirmBookingRequest) ---------- */
  // English letters only, as in the passport (ConfirmBookingRequest::TRAVELLER_NAME_PATTERN)
  const NAME = /^[A-Za-z][A-Za-z '’\-]{0,48}$/;
  const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
  const phoneError = (dial, raw) => {
    const n = raw.replace(/[\s\-()]/g, '').replace(/^0+/, '');
    if (!n) return err('phone_required');
    if (!/^\d+$/.test(n)) return err('phone_digits');
    if (dial === '+966' && !/^5\d{8}$/.test(n)) return err('phone_sa');
    if (dial === '+20' && !/^1\d{9}$/.test(n)) return err('phone_eg');
    if (n.length < 7 || n.length > 12) return err('phone_length');
    return null;
  };
  const errorFor = (el) => {
    const v = el.value.trim();
    switch (el.dataset.rule) {
      case 'name': return !v ? err('name_required') : NAME.test(v) ? null : err('name_letters');
      case 'dob': return SC.checkBand(el.dataset.band, v, b.departure);
      case 'required': return v ? null : (el.nextElementSibling?.textContent || err('required'));
      case 'email': return !v ? err('email_required') : EMAIL.test(v) ? null : err('email_invalid');
      case 'phone': return phoneError($('#c-dial').value, v);
      default: return null;
    }
  };
  // A date of birth is typed / picked in the picker's own visible box; the original field keeps the ISO date
  const shownField = SC.shownField;
  /* Step 49: a field focused by the page (a wrong field on "Review booking" / "Next guest") is scrolled to by hand,
     so the traveller's heading ("Adult 1", "Primary guest") ends up below the sticky header instead of under it.
     Far down a traveller (the mobile number), the field and its label are brought there instead. */
  const headerBottom = () => Math.max(0, (document.querySelector('body > header') || { getBoundingClientRect: () => ({ bottom: 0 }) }).getBoundingClientRect().bottom);
  const reveal = (f) => {
    const view = (window.visualViewport && visualViewport.height) || innerHeight;
    const room = headerBottom() + 16;
    const panel = f.closest('[data-traveller]');
    const r = f.getBoundingClientRect();
    const head = panel ? panel.getBoundingClientRect().top : r.top;
    let box = f; // the field with its label
    while (box.parentElement && box !== panel && !box.querySelector(':scope > label')) box = box.parentElement;
    const anchor = r.bottom - head < view * 0.55 ? head : box.getBoundingClientRect().top;
    if (anchor >= room && r.bottom <= view - 16) return; // heading and field already on the screen
    window.scrollTo({ top: Math.max(0, scrollY + anchor - room), behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  };
  const focusField = (el, opts) => {
    const f = shownField(el);
    if (opts && opts.preventScroll) return f.focus(opts);
    f.focus({ preventScroll: true });
    reveal(f);
  };
  const showError = (el, msg) => {
    [el, shownField(el)].forEach((f) => { f.classList.toggle('is-invalid', !!msg); f.setAttribute('aria-invalid', !!msg); });
    const box = $(`#${el.id}-err`);
    if (box) { if (msg) box.textContent = msg; box.classList.toggle('show', !!msg); shownField(el).setAttribute('aria-describedby', box.id); }
  };
  /* Date of birth (step 56, SC.datePicker in core.js): "12 / 12 / 1990" in both languages, placeholder
     "يوم / شهر / سنة" or "dd / mm / yyyy", month and year as dropdowns (the years this traveller can be born in).
     The field still holds yyyy-mm-dd, which the rules and the server read; a pick reaches #guests-form's 'input'
     listener (flatpickr sends the event) and is saved like any typed field. Checked once the calendar closes. */
  $$('#traveller-forms [data-rule=dob]').forEach((el) => SC.datePicker(el, {
    min: dobBounds[el.dataset.band].min, max: dobBounds[el.dataset.band].max,
    onClose: () => { if (el.value) { showError(el, errorFor(el)); paintTabs(); } }
  }));
  // Laravel (step 25): flag + country-code picker on the mobile number, like safer.travel; keeps #c-dial and the
  // booking's contact.dial up to date, and re-checks a typed number for the new country (Saudi / Egyptian rules)
  SC.phoneWidget($('#c-phone'), b.contact.dial, (dial) => {
    $('#c-dial').value = dial; b.contact.dial = dial; save();
    $('#c-phone').placeholder = phonePlaceholder(dial);
    if ($('#c-phone').value && $('#c-phone').classList.contains('is-invalid')) showError($('#c-phone'), errorFor($('#c-phone')));
  });

  /* ---------- Traveller tabs: done (✓) once every field passes, red once a field is flagged ---------- */
  // The open traveller of each cabin, by position within that cabin
  const current = rooms.map(() => 0);
  const panelInputs = (i) => $$(`#panel-${slots[i].key} [data-rule]`);
  const slotState = (i) => {
    const inputs = panelInputs(i);
    if (inputs.some((el) => el.classList.contains('is-invalid'))) return 'error';
    return inputs.every((el) => !errorFor(el)) ? 'done' : 'todo';
  };
  const paintTabs = () => {
    $$('#traveller-forms [role=tab]').forEach((tab) => {
      const s = slots[+tab.dataset.tab], i = s.pos;
      const on = current[s.room] === s.pos, state = slotState(s.idx);
      tab.setAttribute('aria-selected', on);
      tab.tabIndex = on ? 0 : -1;
      tab.classList.toggle('bg-ocean-600', on); tab.classList.toggle('border-ocean-600', on); tab.classList.toggle('text-white', on);
      tab.classList.toggle('bg-white', !on); tab.classList.toggle('border-line', !on); tab.classList.toggle('hover:border-ocean-300', !on);
      const mark = $('[data-tab-mark]', tab);
      mark.className = `grid place-items-center w-6 h-6 rounded-full text-xs tabular ${state === 'done' ? 'bg-[#12805C] text-white' : state === 'error' ? 'bg-[#C42F2F] text-white' : on ? 'bg-white/20' : 'bg-page text-muted'}`;
      mark.innerHTML = state === 'done' ? SC.icon('check', 'w-3.5 h-3.5') : state === 'error' ? '!' : i + 1;
      $('[data-tab-state]', tab).textContent = state === 'done' ? `(${t('guest_done')})` : state === 'error' ? `(${t('guest_errors')})` : '';
    });
  };
  // Opens traveller i (index in slots) inside its own cabin; the other cabins keep their open traveller
  const openTab = (i, focus, scroll = true) => {
    const s = slots[i];
    if (!tabbed(s)) return;
    current[s.room] = s.pos;
    roomSlots[s.room].forEach((o) => ($(`#panel-${o.key}`).hidden = o !== s));
    paintTabs();
    const tab = $(`#tab-${s.key}`);
    if (scroll) tab.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
    if (focus === 'tab') tab.focus({ preventScroll: true });
    else if (focus) focusField(focus, { preventScroll: true });
  };
  // Arrow keys move along a cabin's tabs (reversed in Arabic, where the row runs right to left)
  $('#traveller-forms').addEventListener('keydown', (e) => {
    const tab = e.target.closest('[role=tab]'); if (!tab) return;
    const s = slots[+tab.dataset.tab], list = roomSlots[s.room];
    const rtl = getComputedStyle(tab).direction === 'rtl';
    const step = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[e.key];
    const pos = step ? s.pos + step : e.key === 'Home' ? 0 : e.key === 'End' ? list.length - 1 : null;
    if (pos === null || !list[pos]) return;
    e.preventDefault(); openTab(list[pos].idx, 'tab');
  });
  // Tabs open their traveller; "Next guest" checks this traveller first; "Previous" always goes back
  $('#traveller-forms').addEventListener('click', (e) => {
    const tab = e.target.closest('[data-tab]'); if (tab) { openTab(+tab.dataset.tab); return; }
    const btn = e.target.closest('[data-tab-step]'); if (!btn) return;
    const i = +btn.closest('[data-idx]').dataset.idx, step = +btn.dataset.tabStep;
    if (step > 0) {
      let firstBad = null;
      panelInputs(i).forEach((el) => { const m = errorFor(el); showError(el, m); if (m) firstBad ||= el; });
      if (firstBad) { paintTabs(); focusField(firstBad); return; }
    }
    openTab(i + step, panelInputs(i + step)[0]);
  });

  // Guest mix from the details page, cabin by cabin: an adult in every cabin (with any infant), everyone (infants
  // included) within that cabin's limit, and no more cabins than allowed
  const guestErr = () => {
    if (rooms.length > SC.maxRooms()) return err('too_many_cabins', { max: SC.maxRooms() });
    for (const r of rooms) {
      const e = SC.guestError(r.guests, r.cabin.maxGuests);
      if (e) return several ? err('in_cabin', { n: r.i + 1, error: e }) : e;
    }
    return null;
  };
  const validateAll = (ui = true) => {
    const inputs = $$('#guests-form [data-rule]');
    let firstBad = null, bad = 0;
    inputs.forEach((el) => { const m = errorFor(el); if (m) { bad++; firstBad ||= el; } if (ui) showError(el, m); });
    const mix = guestErr();
    if (ui) {
      const box = $('#form-error');
      box.classList.toggle('hidden', !bad && !mix);
      box.innerHTML = mix ? `${SC.esc(mix)} <a href="${detailsUrl}" class="underline">${t('change')}</a>` : bad ? SC.esc(SC.tc('booking.errors.fields', bad)) : '';
      // The first wrong field may sit in another traveller's tab
      paintTabs();
      const badSlot = firstBad && slots[+firstBad.closest('[data-idx]').dataset.idx];
      if (badSlot && tabbed(badSlot)) openTab(badSlot.idx, firstBad);
      else if (firstBad) focusField(firstBad);
    }
    return !bad && !mix;
  };
  // Shown straight away (without flagging the empty traveller fields) so the guest can go back and fix it
  if (guestErr()) { $('#form-error').innerHTML = `${SC.esc(guestErr())} <a href="${detailsUrl}" class="underline">${t('change')}</a>`; $('#form-error').classList.remove('hidden'); }

  // Persist as the user types; validate on blur (and live once a field has been flagged)
  $('#guests-form').addEventListener('input', (e) => {
    const el = e.target;
    if (el.dataset.key) { (b.travellers[el.dataset.key] ||= {})[el.dataset.f] = el.value.trim(); }
    if (el.dataset.contact) b.contact[el.dataset.contact] = el.value.trim();
    save();
    // A date of birth can bring an offer by age (step 26): the price summary follows
    if (el.dataset.f === 'dob' && SC.ageOffers(sailing).length) renderSummary();
    // A name typed in Arabic (or any non-English letter) is flagged straight away, not only on blur
    if (el.classList.contains('is-invalid') || (el.dataset.rule === 'name' && /[^A-Za-z '’\-]/.test(el.value))) showError(el, errorFor(el));
    paintTabs();
  });
  // <select> changes don't always fire "input"
  $('#guests-form').addEventListener('change', (e) => {
    const el = e.target;
    if (el.tagName === 'SELECT' && el.dataset.key) { (b.travellers[el.dataset.key] ||= {})[el.dataset.f] = el.value; save(); }
    paintTabs();
  });
  // Pressing "Review booking" (or "Next guest" / a tab) blurs the field first; showing its error then would push the
  // button down before the mouse is released and the click would be lost. Those buttons check the fields themselves.
  let pressingSubmit = false;
  $('#guests-form').addEventListener('pointerdown', (e) => { if (e.target.closest('button')) { pressingSubmit = true; setTimeout(() => (pressingSubmit = false), 1000); } });
  $('#guests-form').addEventListener('focusout', (e) => { if (!pressingSubmit && e.target.dataset.rule && e.target.value) { showError(e.target, errorFor(e.target)); paintTabs(); } });
  $('#guests-form').addEventListener('submit', (e) => { e.preventDefault(); if (validateAll(true)) go('review'); });
  // Each cabin starts on its first traveller still missing details
  roomSlots.forEach((list) => { const todo = list.find((s) => slotState(s.idx) !== 'done') || list[0]; if (todo) openTab(todo.idx, null, false); });

  /* ---------- Step 2: review ---------- */
  /* Step 63, payment plan. Days are counted from today's date in Cairo (as the server does), on dates only. */
  const cairoToday = () => {
    let today = null;
    try { today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Cairo', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date()); } catch (e) { today = null; }
    return /^\d{4}-\d{2}-\d{2}$/.test(today || '') ? today : (D.deposit && D.deposit.today) || SC.toISO(new Date());
  };
  const pctText = (n) => String(Math.round(n * 100) / 100);
  // A deposit or balance as it is charged (Booking::chargeLabel()): USD to the cent ("$420.75") when it has cents,
  // otherwise as every price on the page ("$2,805", "EGP 21,038")
  const exactMoney = (n) => (D.displayCurrency === 'USD' && Math.round(n * 100) % 100
    ? `${D.displaySymbol}${n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
    : SC.money(n));
  // null when the deposit can't be chosen (off, or departing in 90 days or less): the full amount only, no card
  const depositInfo = () => {
    const dep = D.deposit;
    if (!dep || !dep.enabled) return null;
    const days = Math.round((SC.parseDate(b.departure) - SC.parseDate(cairoToday())) / 864e5);
    if (!(days > dep.minDays)) return null;
    const total = quote().total;
    const deposit = Math.round(total * dep.percentage) / 100;
    return { days, pct: dep.percentage, total, deposit, remaining: Math.round((total - deposit) * 100) / 100, due: SC.addDays(b.departure, -dep.balanceDays), balanceDays: dep.balanceDays };
  };
  const chosenPlan = () => (b.paymentPlan === 'deposit' && depositInfo() ? 'deposit' : 'full');
  const dueNow = () => { const d = depositInfo(); return chosenPlan() === 'deposit' ? d.deposit : quote().total; };
  // "Confirm booking", or "Confirm and pay EGP 19,435" when the guest goes on to EasyKash
  const confirmLabel = () => (D.onlinePayment ? t('confirm_pay', { amount: exactMoney(dueNow()) }) : t('confirm'));
  const planHtml = () => {
    const d = depositInfo();
    if (!d) return '';
    const plan = chosenPlan();
    const policy = (D.deposit.policy && D.deposit.policy.rows) || [];
    const card = (value, body) => `
      <label class="relative flex flex-col gap-3 rounded-2xl border-2 p-4 sm:p-5 cursor-pointer transition ${plan === value ? 'border-ocean-600 bg-ocean-50' : 'border-line bg-white hover:border-ocean-300'}" data-plan-card="${value}">
        <span class="flex items-start gap-3">
          <input type="radio" name="payment-plan" value="${value}" class="mt-1 w-4 h-4 accent-[#155C9E] shrink-0" ${plan === value ? 'checked' : ''}>
          ${body}
        </span>
      </label>`;
    const line = (label, value) => `<div class="flex flex-wrap justify-between gap-x-3 gap-y-0.5"><dt class="text-muted">${label}</dt><dd class="font-bold tabular text-end">${value}</dd></div>`;
    return `
      <section class="card p-5 sm:p-6" id="payment-plan">
        <h2 class="font-display font-semibold text-lg">${t('plan_title')}</h2>
        <p class="text-sm text-muted mt-1">${t('plan_intro', { days: d.days })}</p>
        <div class="mt-4 grid gap-3 md:grid-cols-2" role="radiogroup" aria-label="${SC.esc(t('plan_title'))}">
          ${card('deposit', `<span class="min-w-0 flex-1">
            <span class="block font-bold">${t('plan_deposit_title', { percent: pctText(d.pct) })}</span>
            <dl class="mt-3 grid gap-1.5 text-sm">
              ${line(t('plan_deposit_now', { percent: pctText(d.pct) }), `<span class="text-ocean-800 text-base">${SC.esc(exactMoney(d.deposit))}</span>`)}
              ${line(t('plan_deposit_remaining', { percent: pctText(100 - d.pct) }), SC.esc(exactMoney(d.remaining)))}
              ${line(t('plan_deposit_due'), `${SC.fmtDate(d.due)}<span class="block text-xs font-semibold text-muted">${t('plan_deposit_due_note', { days: d.balanceDays })}</span>`)}
            </dl>
            <span class="mt-3 flex gap-2 items-start text-xs font-semibold text-lagoon-600">${SC.icon('check', 'w-4 h-4 shrink-0')}<span>${t('plan_deposit_locked')}</span></span>
          </span>`)}
          ${card('full', `<span class="min-w-0 flex-1">
            <span class="block font-bold">${t('plan_full_title')}</span>
            <span class="block text-sm text-muted mt-1">${t('plan_full_text')}</span>
            <dl class="mt-3 grid gap-1.5 text-sm">${line(t('plan_due_now'), `<span class="text-ocean-800 text-base">${SC.moneyHtml(d.total)}</span>`)}</dl>
          </span>`)}
        </div>
        ${plan === 'deposit' ? `
        <p class="mt-4 flex gap-2 items-start rounded-xl bg-sun-50 text-sun-600 px-4 py-3 text-sm font-semibold" role="note" data-deposit-warning>${SC.icon('alert', 'w-4 h-4 mt-0.5 shrink-0')}<span>${t('plan_deposit_warning', { days: d.balanceDays })}</span></p>
        ${policy.length ? `<div class="mt-4" data-deposit-policy>
          <h3 class="font-bold text-sm mb-2">${t('plan_policy_title')}</h3>
          <div class="overflow-x-auto rounded-xl border border-line">
            <table class="w-full text-sm">
              <thead class="bg-page text-xs text-muted"><tr><th class="text-start font-semibold px-3 py-2">${t('plan_policy_when')}</th><th class="text-start font-semibold px-3 py-2">${t('plan_policy_penalty')}</th></tr></thead>
              <tbody>${policy.map(([when, fee]) => `<tr class="border-t border-line"><td class="px-3 py-2 text-muted">${SC.esc(when)}</td><td class="px-3 py-2 font-bold">${SC.esc(fee)}</td></tr>`).join('')}</tbody>
            </table>
          </div>
        </div>` : ''}` : ''}
        ${D.onlinePayment ? `<p class="mt-4 flex gap-2 items-center text-xs text-muted">${SC.icon('check', 'w-4 h-4 shrink-0')}<span>${t('pay_secure')}</span></p>` : ''}
      </section>`;
  };
  const paintConfirm = () => { const btn = $('#confirm-btn'); if (btn && !btn.disabled) $('span', btn).textContent = confirmLabel(); };

  const CAT_CODE = { interior: 'IN', balcony: 'BC', suite: 'SK' };
  const renderReview = () => {
    const q = quote();
    // Every discount, in the summary's order: agent commission (SC.agentDiscount), offers, promo code
    const reviewDiscounts = [
      ...SC.agentDiscount(q.agent).map((a) => ({ label: `${SC.esc(a.name)}<span class="block text-xs font-normal text-muted mt-0.5">${SC.esc(a.detail)}</span>`, amount: a.amount, agent: true })),
      ...q.offers.map((o) => ({ id: o.id, label: `${SC.esc(offerLabel(o))}${offerHint(o)}`, amount: o.discount })),
      ...(q.discount ? [{ label: t('discount', { code: q.promo.code }), amount: q.discount }] : [])
    ];
    const row = (l, v) => `<div><dt class="text-xs font-semibold text-muted">${l}</dt><dd class="font-bold mt-0.5">${v}</dd></div>`;
    const sectionHead = (title, step) => `<div class="flex items-center justify-between mb-4"><h2 class="font-display font-semibold text-lg">${title}</h2>${step ? `<button class="btn btn-ghost btn-sm" data-goto="${step}">${SC.icon('edit', 'w-4 h-4')} ${t('edit')}</button>` : `<a class="btn btn-ghost btn-sm" href="${detailsUrl}">${SC.icon('edit', 'w-4 h-4')} ${t('change')}</a>`}</div>`;
    const bandTag = { adult: 'tag-ocean', child: 'tag-lagoon', infant: 'tag-sun' };
    const longDate = (iso) => SC.fmtDate(iso, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });

    $('#review').innerHTML = `
      <section class="card p-5 sm:p-6">
        ${sectionHead(t('trip_details'))}
        <dl class="grid grid-cols-2 sm:grid-cols-3 gap-5">
          ${row(t('cruise'), SC.esc(cruiseName))}${row(t('ship'), SC.esc(shipName))}${row(t('duration'), `${SC.tc('nights', b.nights)}${comma}${SC.tc('ui.details.days', b.nights + 1)}`)}
          ${row(t('departs'), longDate(b.departure))}
          ${row(t('returns'), longDate(b.returnDate))}
          ${row(t('ports'), t('route', { from: SC.port(b.departurePort), to: SC.port(b.arrivalPort) }))}
        </dl>
      </section>

      <section class="card p-5 sm:p-6">
        ${sectionHead(several ? `${t('cabins')} (${rooms.length})` : t('cabin'))}
        <div class="grid gap-5">
          ${rooms.map((r) => { const c = r.cabin; return `
          <div class="flex flex-col sm:flex-row gap-5 ${r.i ? 'pt-5 border-t border-line' : ''}">
            <img src="${c.images[0]}" alt="${c.nameEn}" class="w-full sm:w-44 aspect-[4/3] object-cover rounded-xl">
            <dl class="flex-1 grid grid-cols-2 gap-4">
              ${several ? `<p class="col-span-2 font-display font-semibold">${r.label}</p>` : ''}
              ${row(t('cabin_type'), c.nameEn)}${row(t('category'), CAT_CODE[c.id] || c.id)}
              ${row(t('guests_in_cabin'), t('guests_of', { count: SC.guestTotal(r.guests), max: c.maxGuests }))}${row(t('size'), c.size + (c.balcony ? ` + ${SC.t('ui.balcony_size', { size: c.balcony })}` : ''))}
              <div class="col-span-2"><button class="text-sm font-bold text-ocean-600 hover:underline" data-cabin-info="${c.id}">${t('cabin_info')}</button></div>
            </dl>
          </div>`; }).join('')}
        </div>
      </section>

      <section class="card p-5 sm:p-6">
        ${sectionHead(t('travellers'), 'guests')}
        <ul class="divide-y divide-line">
          ${slots.map((s, idx) => { const tr = b.travellers[s.key] || {}; return `
            ${several && slots[idx - 1]?.room !== s.room ? `<li class="pt-4 first:pt-0 pb-1 text-xs font-bold text-muted">${rooms[s.room].label} · ${SC.esc(rooms[s.room].cabin.nameEn)}</li>` : ''}
            <li class="py-4 first:pt-0 last:pb-0 flex flex-wrap items-start justify-between gap-3">
              <div>
                <p class="font-bold">${SC.esc(tr.first)} ${SC.esc(tr.last)} ${s.primary ? `<span class="text-xs font-semibold text-lagoon-600 ms-1">${t('primary_guest')}</span>` : ''}</p>
                <p class="text-sm text-muted mt-0.5">${[t('born', { date: tr.dob ? SC.fmtDate(tr.dob) : '—' }), tr.gender ? SC.genderLabel(tr.gender) : '', SC.esc(SC.natLabel(tr.nationality || ''))].filter(Boolean).join(comma)}</p>
                ${s.primary ? `<p class="text-sm text-muted mt-1 flex flex-wrap gap-x-4 gap-y-1"><span class="inline-flex items-center gap-1.5" dir="ltr">${SC.icon('mail', 'w-4 h-4')}${SC.esc(b.contact.email)}</span><span class="inline-flex items-center gap-1.5 tabular" dir="ltr">${SC.icon('phone', 'w-4 h-4')}${SC.esc(b.contact.dial)} ${SC.esc(b.contact.phone)}</span></p>` : ''}
              </div>
              <span class="tag ${bandTag[s.band]}">${D.ageBands[s.band].label}</span>
            </li>`; }).join('')}
        </ul>
      </section>

      <section class="card p-5 sm:p-6">
        <h2 class="font-display font-semibold text-lg mb-4">${t('price_breakdown')}</h2>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead><tr class="text-muted text-xs"><th class="text-start font-semibold pb-2">${t('item')}</th><th class="text-end font-semibold pb-2">${t('price')}</th><th class="text-end font-semibold pb-2">${t('qty')}</th><th class="text-end font-semibold pb-2">${t('total')}</th></tr></thead>
            <tbody class="tabular">
              ${/* As the summary (SC.ui.priceSummary): the public prices and taxes, their subtotal, then every discount */ q.rooms.map((p) => `
                ${several ? `<tr class="border-t border-line bg-page"><td class="py-2 font-bold" colspan="4">${rooms[p.position - 1].label} · ${SC.esc(rooms[p.position - 1].cabin.nameEn)} <span class="font-normal text-muted">(${SC.guestText(p.guests)})</span></td></tr>` : ''}
                ${SC.publicLines(p).map((l) => `<tr class="border-t border-line"><td class="py-2.5">${l.label}</td><td class="text-end">${SC.moneyHtml(l.unit)}</td><td class="text-end">× ${l.qty}</td><td class="text-end font-bold">${SC.moneyHtml(l.total)}</td></tr>`).join('')}
                <tr class="border-t border-line"><td class="py-2.5">${t('cabin_line', { cabin: rooms[p.position - 1].cabin.nameEn })}</td><td class="text-end text-muted" colspan="2">${t('included')}</td><td class="text-end font-bold">${SC.moneyHtml(0)}</td></tr>`).join('')}
              ${q.fees > 0 ? `<tr class="border-t border-line" data-port-tax><td class="py-2.5">${t('port_tax')}</td><td class="text-end">${SC.moneyHtml(q.portTax)}</td><td class="text-end">× ${Math.round(q.fees / q.portTax)}</td><td class="text-end font-bold">${SC.moneyHtml(q.fees)}</td></tr>` : ''}
              ${reviewDiscounts.length ? `<tr class="border-t-2 border-line font-bold" data-subtotal><td class="py-2.5" colspan="3">${SC.t('ui.details.charges_subtotal')}</td><td class="text-end">${SC.moneyHtml(SC.publicSubtotal(q))}</td></tr>` : ''}
              ${reviewDiscounts.map((d) => `<tr class="border-t border-line text-discount"${d.id ? ` data-offer-row="${d.id}"` : ''}${d.agent ? ' data-agent-commission' : ''}><td class="py-2.5" colspan="3">${d.label}</td><td class="text-end font-bold whitespace-nowrap">${SC.moneyHtml(-d.amount)}</td></tr>`).join('')}
              ${reviewDiscounts.length ? `<tr class="border-t border-line text-discount font-bold" data-offers-total><td class="py-2.5" colspan="3">${SC.t('ui.details.offers_saving')}</td><td class="text-end whitespace-nowrap">${SC.moneyHtml(-reviewDiscounts.reduce((s, d) => s + d.amount, 0))}</td></tr>` : ''}
            </tbody>
          </table>
        </div>

        <form id="promo-form" class="mt-5 flex gap-2 max-w-md" novalidate>
          <label for="promo" class="sr-only">${t('promo_label')}</label>
          <input id="promo" class="field uppercase" placeholder="${t('promo_placeholder')}" value="${SC.esc(b.promoCode || '')}">
          ${b.promoCode ? `<button type="button" class="btn btn-outline shrink-0" id="promo-remove">${t('remove')}</button>` : `<button class="btn btn-outline shrink-0">${t('apply')}</button>`}
        </form>
        <p class="err ${q.promoNotApplicable || q.promoBlocked || q.promoBelowMinimum ? 'show' : ''}" id="promo-err">${q.promoNotApplicable ? SC.esc(notApplicableError(b.promoCode, q.promoNotApplicable)) : q.promoBlocked ? err('promo_not_combinable') : q.promoBelowMinimum ? minimumError(b.promoCode) : t('promo_error')}</p>
        ${q.promo && q.promo.endsAt ? `<p class="mt-2 inline-flex items-center gap-1.5 text-xs font-bold text-sun-600" data-flash-note>${SC.icon('clock', 'w-4 h-4')}${SC.esc(SC.t('flash.code_until', { time: new Date(q.promo.endsAt).toLocaleTimeString(SC.t('date_locale'), { hour: '2-digit', minute: '2-digit' }) }))}</p>` : ''}

        <div class="mt-6 rounded-2xl bg-ocean-50 p-5 flex flex-wrap items-end justify-between gap-3">
          <div><p class="font-bold">${t('net_total')} <span class="tag tag-lagoon ms-1 align-middle">${t('tax_included')}</span></p><p class="text-xs text-muted mt-1">${t(D.displayCurrency === 'EGP' ? 'total_note_egp' : 'total_note', { guests: several ? `${SC.tc('ui.details.cabins_count', rooms.length)}${comma}${SC.guestText(guestsTotal)}` : SC.guestText(guestsTotal) })}</p></div>
          <p class="font-display font-bold text-3xl sm:text-4xl text-ocean-800 tabular">${SC.moneyHtml(q.total)}</p>
        </div>
      </section>
      ${planHtml()}`;

    // Step 63: the plan cards (kept in the booking session, so going back to edit keeps the choice)
    $$('input[name="payment-plan"]', $('#review')).forEach((radio) => radio.addEventListener('change', () => {
      b.paymentPlan = radio.value; save(); renderReview();
    }));
    paintConfirm();

    $('#promo-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const code = $('#promo').value.trim().toUpperCase();
      // Laravel: codes are checked on the server (they are not published in SC_DATA)
      const ok = code && await checkPromo(code);
      const refuse = (message) => { $('#promo-err').textContent = message; $('#promo').classList.add('is-invalid'); $('#promo-err').classList.add('show'); };
      // Unknown, or (step 48) a flash offer that is over / not for this visitor / used up: the server says which
      if (!ok) { refuse(promoRefusal && code ? promoRefusal : t('promo_error')); return; }
      // An offer of this booking can't be combined with a promo code (the server refuses it too)
      const check = quote(code);
      // Step 58: for other cruises / sailing dates / cabin types (the server refuses it too)
      if (check.promoNotApplicable) { refuse(notApplicableError(code, check.promoNotApplicable)); return; }
      if (check.promoBlocked) { refuse(err('promo_not_combinable')); return; }
      if (check.promoBelowMinimum) { refuse(minimumError(code)); return; }
      b.promoCode = code; save(); renderReview(); renderSummary(); SC.toast(t('promo_applied', { code, label: D.promos[code].label }));
      watchExpiry();
    });
    $('#promo-remove')?.addEventListener('click', () => { delete b.promoCode; clearTimeout(expiryTimer); save(); renderReview(); renderSummary(); SC.toast(t('promo_removed')); });
    $$('[data-cabin-info]', $('#review')).forEach((btn) => btn.addEventListener('click', () => SC.ui.openCabin(btn.dataset.cabinInfo)));
  };

  // The [data-terms] links open the terms pop-up (core.js), so nothing typed is lost
  $('#agree').checked = !!b.agreed;
  $('#agree').addEventListener('change', (e) => { b.agreed = e.target.checked; save(); $('#agree-err').classList.toggle('show', !e.target.checked && $('#agree-err').classList.contains('show')); });

  $('#confirm-btn').addEventListener('click', async (e) => {
    if (!$('#agree').checked) { $('#agree-err').classList.add('show'); $('#agree').focus(); return; }
    const btn = e.currentTarget; const plan = chosenPlan(); btn.disabled = true; $('span', btn).textContent = t('confirming');
    // Laravel: the server re-checks prices, ages and availability, creates the booking and returns its page
    // Step 15: one entry per cabin, each with its guests and its travellers keyed "adult-1", "child-1", …
    const cabins = rooms.map((r) => ({
      cabin: r.cabinId, guests: r.guests,
      travellers: Object.fromEntries(slots.filter((s) => s.room === r.i).map((s) => [`${s.band}-${s.n}`, b.travellers[s.key] || {}]))
    }));
    const r = await SC.api('POST', SC.route('bookingConfirm'), {
      sailing: b.sailingId, cabins, contact: b.contact, promoCode: b.promoCode || null, agreed: true, paymentPlan: plan
    });
    if (!r.ok) {
      btn.disabled = false; $('span', btn).textContent = confirmLabel();
      // Step 63: the sailing is no longer more than 90 days away (midnight passed in Cairo): the full amount instead
      const planError = r.status === 422 && r.data && r.data.errors && r.data.errors.paymentPlan;
      if (planError) { b.paymentPlan = 'full'; save(); renderReview(); SC.toast(planError[0], 'error'); return; }
      // Step 48: the code was refused at the last moment (a flash offer ended, its last use was taken, …): it is
      // dropped and the price shown again without it, for the guest to confirm the new total
      const promoError = r.status === 422 && r.data && r.data.errors && r.data.errors.promoCode;
      if (promoError && b.promoCode) {
        delete b.promoCode; clearTimeout(expiryTimer); save(); renderReview(); renderSummary();
        SC.toast(`${promoError[0]} ${t('price_updated')}`, 'error');
        return;
      }
      SC.toast(SC.apiError(r, t('confirm_failed')), 'error');
      return;
    }
    SC.booking.clear();
    SC.session.remove('sc_details_draft'); // the cruise page's unsent choices (details.js, step 42c)
    location.href = r.data.redirect;
  });

  /* ---------- Summary (sidebar + mobile collapsible) ---------- */
  /* The summary as everywhere (SC.ui.priceSummary): what is paid (cabins at the public price, port taxes) and its
     subtotal; then every discount as its own green line (agent commission, offers, promo code; their explanation cards fold away); then the net total,
     with the green discounts total above it; the middle scrolls with a fade and a "Scroll down" pill (.summary-card in theme.css). */
  const renderSummary = () => {
    const q = quote();
    // Several cabins: one row each, at the public price
    const charges = several
      ? q.rooms.map((p) => ({ label: `${rooms[p.position - 1].label} · ${SC.esc(rooms[p.position - 1].cabin.nameEn)}`, note: p.lines.map((l) => l.label).join(' + '), amount: p.agent ? p.agent.publicFare : p.fare }))
      : SC.chargeLines(SC.publicLines(q.rooms[0]));
    const extras = q.discount ? [{ name: t('discount', { code: q.promo.code }), amount: q.discount }] : [];
    // Offers by age / nationality are listed as waiting only while a paying traveller still misses those details
    const waiting = slots.some((s) => s.band !== 'infant' && !((b.travellers[s.key] || {}).dob && (b.travellers[s.key] || {}).nationality));
    // Built once per copy (sidebar, mobile) so each discounts panel gets its own id
    const html = () => `
      <div class="p-4 sm:p-5 flex gap-4">
        <img src="${cabin.images[0]}" alt="" class="w-16 h-16 sm:w-20 sm:h-20 rounded-xl object-cover shrink-0">
        <div class="min-w-0">
          <p class="font-display font-semibold leading-snug break-words">${SC.esc(cruiseName)}</p>
          <p class="text-sm text-muted mt-1">${SC.fmtDate(b.departure, { day: 'numeric', month: 'short' })} – ${SC.fmtDate(b.returnDate)}</p>
          <p class="text-sm text-muted">${several ? SC.tc('ui.details.cabins_count', rooms.length) : cabin.nameEn}</p>
        </div>
      </div>
      <div class="sum-body">
        <div class="px-4 sm:px-5 pb-4 text-sm flex flex-wrap justify-between gap-x-3 gap-y-1"><span class="text-muted">${t('guests')}</span><span class="font-bold text-end">${SC.guestText(guestsTotal)}</span></div>
        <div class="perf-x"></div>
        <div class="p-4 sm:p-5">
          ${SC.ui.priceSummary(q, sailing, { charges, rooms, extras, pending: waiting })}
        </div>
      </div>
      <div class="sum-foot">${SC.ui.netTotal(q.total, { saving: SC.quoteSaving(q), agent: !!q.agent })}</div>`;
    $('#summary').innerHTML = html();
    $('#summary-mobile').innerHTML = html();
    $('#m-total').textContent = SC.money(q.total);
  };

  /* ---------- Step routing via URL hash (browser back works) ---------- */
  const ORDER = ['guests', 'review'];
  function go(step) { if (location.hash !== '#' + step) location.hash = step; else show(step); }
  function show(step) {
    if (!ORDER.includes(step)) step = 'guests';
    if (step !== 'guests' && !validateAll(false)) step = 'guests';
    if (location.hash !== '#' + step) history.replaceState(null, '', '#' + step);

    $$('[data-view]').forEach((v) => (v.hidden = v.dataset.view !== step));
    const idx = ORDER.indexOf(step);
    $$('#stepper .step').forEach((s) => {
      const i = ORDER.indexOf(s.dataset.step);
      s.classList.toggle('is-current', i === idx); s.classList.toggle('is-done', i < idx);
      s.querySelector('.step-dot').innerHTML = i < idx ? SC.icon('check', 'w-4 h-4') : i + 1;
      if (i === idx) s.setAttribute('aria-current', 'step'); else s.removeAttribute('aria-current');
    });
    if (step === 'review') renderReview();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  window.addEventListener('hashchange', () => show(location.hash.slice(1)));
  document.addEventListener('click', (e) => { const g = e.target.closest('[data-goto]'); if (g) { e.preventDefault(); go(g.dataset.goto); } });

  renderSummary();
  show(location.hash.slice(1) || 'guests');
  // A code applied in an earlier visit is re-checked, since codes are not published in SC_DATA
  if (b.promoCode && !D.promos[b.promoCode]) checkPromo(b.promoCode).then((ok) => {
    if (!ok) { delete b.promoCode; save(); if (promoRefusal) SC.toast(promoRefusal, 'error'); }
    renderSummary(); if (location.hash === '#review') renderReview();
    if (ok) watchExpiry(); else applyFlash(false);
  });
  else applyFlash(false);
});
