/* =====================================================================
   Homepage — index.html
   ===================================================================== */
document.addEventListener('sc:ready', () => {
  const D = window.SC_DATA, { $, $$ } = SC;
  const sailings = SC.allSailings();

  /* ---------- Hero + ship imagery ---------- */
  // Laravel: the ship photo is server-rendered from Admin → Homepage; only fill it if it came empty
  if (!$('#ship-img').getAttribute('src')) $('#ship-img').src = D.images.shipSea;

  /* ---------- Search widget ---------- */
  const portSel = $('#s-dest'), monthSel = $('#s-month'), nightSel = $('#s-nights');
  // Departure & arrival ports (Admin → Route ports) with an upcoming sailing leaving from them
  (D.homePorts || []).filter((p) => sailings.some((s) => s.departurePort === p)).forEach((p) => portSel.add(new Option(p, p)));
  [...new Set(sailings.map((s) => s.departure.slice(0, 7)))].forEach((m) => monthSel.add(new Option(m, m)));
  [...new Set(sailings.map((s) => s.nights))].sort((a, b) => a - b).forEach((n) => nightSel.add(new Option(n, n)));

  const guests = SC.fitGuests(SC.guestsPref.get()); // counts saved under older rules
  // Laravel: one cabin per booking — at most SC_DATA.maxCabinGuests (3) guests, infants included, infants with an adult
  const limits = (band, g) => SC.guestLimits(band, g);
  const counters = () => { $('#s-counters').innerHTML = ['adult', 'child', 'infant'].map((b) => SC.ui.counterRow(b, guests[b], limits(b, guests))).join(''); };
  counters();
  SC.ui.bindCounters($('#s-counters'), guests, (g) => {
    $('#s-guests-text').textContent = SC.guestText(g); SC.guestsPref.set(g);
  }, limits);

  // Laravel: option and guest wording in the current language (lang/{en,ar}/site.php); redrawn on the عربي toggle
  const monthFmt = () => new Intl.DateTimeFormat(SC.t('date_locale'), { month: 'long', year: 'numeric' });
  const paintSearch = () => {
    const fmt = monthFmt();
    portSel.options[0].text = SC.t('search.any_port');
    monthSel.options[0].text = SC.t('search.any_month');
    nightSel.options[0].text = SC.t('search.any_length');
    [...portSel.options].slice(1).forEach((o) => { o.text = SC.port(o.value); });
    [...monthSel.options].slice(1).forEach((o) => { o.text = fmt.format(SC.parseDate(o.value + '-01')); });
    [...nightSel.options].slice(1).forEach((o) => { o.text = SC.tc('nights', Number(o.value)); });
    $('#s-guests-text').textContent = SC.guestText(guests);
    counters();
  };
  paintSearch();
  document.addEventListener('sc:lang', paintSearch);

  // Live count of matching sailings
  const matches = () => sailings.filter((s) =>
    (!portSel.value || s.departurePort === portSel.value) &&
    (!monthSel.value || s.departure.startsWith(monthSel.value)) &&
    (!nightSel.value || s.nights === Number(nightSel.value)));
  const updateCount = () => { $('#s-count').textContent = matches().length; };
  [portSel, monthSel, nightSel].forEach((el) => el.addEventListener('change', updateCount));
  updateCount();

  $('#search-form').addEventListener('submit', (e) => {
    e.preventDefault();
    const q = new URLSearchParams();
    if (portSel.value) q.set('depart', portSel.value); // the "Departure port" filter of the cruises list
    if (monthSel.value) q.set('month', monthSel.value);
    if (nightSel.value) q.set('nights', nightSel.value);
    location.href = SC.route('catalog') + (q.toString() ? '?' + q : '');
  });

  /* ---------- Ship spec sheet ---------- */
  $('#ship-specs').innerHTML = D.ships[0].specs.map((s) => `
    <div class="p-4 sm:p-5 border-e border-b border-line">
      <dt class="text-xs font-semibold text-muted">${s.label}</dt>
      <dd class="mt-1 font-display font-bold text-2xl text-ocean-800 tabular">${s.value}<span class="text-sm font-semibold text-muted ms-1">${s.unit}</span></dd>
    </div>`).join('') +
    `<div class="p-4 sm:p-5 border-e border-b border-line bg-ocean-50 flex items-center"><a href="${SC.route('catalog')}" class="font-bold text-ocean-600 hover:underline">${SC.t('ui.browse_sailings')}</a></div>`;

  /* ---------- Featured: next departure of each cruise, most popular first ---------- */
  const byCruise = {};
  sailings.forEach((s) => { (byCruise[s.cruiseId] ||= []).push(s); });
  const featured = Object.values(byCruise).map((list) => ({ v: list[0], also: list.slice(1).map((x) => x.departure) }))
    .sort((a, b) => b.v.popularity - a.v.popularity).slice(0, 6);
  $('#featured-grid').innerHTML = featured.map(({ v, also }) => SC.ui.sailingCard(v, { alsoDates: also })).join('');

  /* ---------- Facilities ---------- */
  $('#facilities').innerHTML = D.facilities.map((f) => `
    <li class="bg-white p-6 flex gap-4">
      <span class="grid place-items-center w-12 h-12 rounded-xl bg-ocean-50 text-ocean-600 shrink-0">${SC.icon(f.icon, 'w-6 h-6')}</span>
      <div>
        <p class="font-display font-bold text-xl text-ocean-800">${f.value}</p>
        <h3 class="font-bold">${f.label}</h3>
        <p class="text-sm text-muted mt-1 leading-relaxed">${f.text}</p>
      </div>
    </li>`).join('');

  /* ---------- Cabin showcase (large photos, tabs per category) ---------- */
  const firstSailing = sailings[0];
  const cabins = SC.cabinsSorted();
  let cab = cabins[0], photo = 0;
  $('#cabin-tabs').innerHTML = cabins.map((c, i) => `<button class="shrink-0 rounded-full px-4 py-2 text-sm font-semibold text-muted transition hover:text-ocean-700 aria-selected:bg-ocean-600 aria-selected:text-white aria-selected:shadow-sm" role="tab" aria-selected="${i === 0}" data-cabin-tab="${c.id}">${c.nameEn}</button>`).join('');
  const showPhoto = () => {
    const img = $('#cs-main');
    img.style.opacity = 0;
    setTimeout(() => { img.dataset.fb = ''; img.src = cab.images[photo]; img.alt = SC.t('ui.cabin.photo_alt', { cabin: cab.nameEn, n: photo + 1 }); img.style.opacity = 1; }, 150);
    $('#cs-count').textContent = `${photo + 1} / ${cab.images.length}`;
    $$('#cs-thumbs button').forEach((b, i) => { b.classList.toggle('ring-2', i === photo); b.classList.toggle('opacity-60', i !== photo); b.setAttribute('aria-current', i === photo); });
  };
  const renderCabin = () => {
    const from = SC.prices(firstSailing.cruise, firstSailing.sailing, cab.id).perPerson;
    const badge = $('#cs-badge'); badge.textContent = cab.badge; badge.classList.toggle('hidden', !cab.badge);
    $('#cs-thumbs').innerHTML = cab.images.map((src, i) => `<button class="shrink-0 w-24 sm:w-28 aspect-[4/3] rounded-2xl overflow-hidden ring-ocean-600 ring-offset-2 transition hover:opacity-100" data-cs-thumb="${i}" aria-label="${SC.t('ui.cabin.show_photo', { n: i + 1 })}"><img src="${src}" alt="" loading="lazy" class="w-full h-full object-cover"></button>`).join('');
    // Specs as one tidy 2×2 block of equal tiles
    const spec = (icon, label, val) => `<div class="flex items-start gap-3 rounded-2xl bg-ocean-50/50 p-3"><span class="grid place-items-center w-9 h-9 rounded-xl bg-white text-ocean-600 shadow-sm shrink-0">${SC.icon(icon, 'w-[18px] h-[18px]')}</span><div class="min-w-0"><p class="text-[0.7rem] font-semibold text-muted">${label}</p><p class="font-bold text-sm leading-snug">${val}</p></div></div>`;
    $('#cs-info').innerHTML = `
      <h3 class="font-display font-bold text-2xl sm:text-[1.75rem] leading-tight mt-1">${cab.nameEn}</h3>
      <p class="mt-3 text-[0.95rem] leading-relaxed text-ink/80 line-clamp-3">${cab.description}</p>
      <div class="grid grid-cols-2 gap-2.5 mt-5">
        ${spec('users', SC.t('ui.cabin.guests'), SC.t('ui.guests_up_to', { count: cab.maxGuests }))}
        ${spec('size', SC.t('ui.cabin.size'), cab.size)}
        ${spec('sun', SC.t('ui.cabin.balcony'), cab.balcony ? cab.balcony : SC.t('ui.cabin.no_balcony'))}
        ${spec('bed', SC.t('ui.cabin.beds'), cab.beds.split(/[,،]/)[0])}
      </div>
      <ul class="mt-5 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">${cab.features.slice(0, 4).map((f) => `<li class="flex items-start gap-2 leading-snug">${SC.icon('check', 'w-4 h-4 mt-0.5 text-lagoon-600 shrink-0')}<span>${f}</span></li>`).join('')}</ul>
      <div class="flex-1 min-h-6" aria-hidden="true"></div>
      <div class="pt-5 border-t border-line flex flex-wrap items-center justify-between gap-4">
        <div><p class="text-xs text-muted font-semibold">${SC.t('ui.from_per_person')}</p><p class="font-display font-bold text-[1.75rem] leading-none mt-1 text-ocean-800 tabular">${SC.money(from)}</p></div>
        <div class="flex gap-2">
          <button class="btn btn-outline btn-sm" data-cabin-info="${cab.id}">${SC.t('ui.cabin.all_details')}</button>
          <a href="${SC.route('catalog')}?cabins=${cab.id}" class="btn btn-accent btn-sm">${SC.t('ui.cabin.find_sailings')}</a>
        </div>
      </div>`;
    photo = 0; showPhoto();
  };
  $('#cabin-tabs').addEventListener('click', (e) => {
    const b = e.target.closest('[data-cabin-tab]'); if (!b) return;
    cab = SC.getCabin(b.dataset.cabinTab);
    $$('#cabin-tabs [data-cabin-tab]').forEach((x) => { const on = x === b; x.classList.toggle('is-active', on); x.setAttribute('aria-selected', on); });
    renderCabin();
  });
  $('#cs-prev').addEventListener('click', () => { photo = (photo - 1 + cab.images.length) % cab.images.length; showPhoto(); });
  $('#cs-next').addEventListener('click', () => { photo = (photo + 1) % cab.images.length; showPhoto(); });
  $('#cs-thumbs').addEventListener('click', (e) => { const b = e.target.closest('[data-cs-thumb]'); if (b) { photo = Number(b.dataset.csThumb); showPhoto(); } });
  $('#cs-info').addEventListener('click', (e) => { const b = e.target.closest('[data-cabin-info]'); if (b) SC.ui.openCabin(b.dataset.cabinInfo); });
  renderCabin();

  /* ---------- Destinations ----------
     Laravel: the layout follows how many ports there are (Admin → Destinations). Up to 3 fill the width as a grid
     (1 = one wide banner, 2 = two large cards, the usual case); 4 or more stay a slider. The arrows only show when
     there is more to scroll to. */
  const track = $('#dest-track');
  const dests = D.destinations;
  const slider = dests.length > 3;
  const GRID = { 1: '', 2: 'sm:grid-cols-2', 3: 'sm:grid-cols-2 lg:grid-cols-3' }[dests.length] ?? '';
  // Card shape and text size per layout
  const SHAPE = slider ? 'snap-start shrink-0 w-[78%] sm:w-[46%] lg:w-[31%] xl:w-[23.5%] aspect-[3/4]'
    : { 1: 'aspect-[4/3] sm:aspect-[16/9] lg:aspect-[21/9]', 2: 'aspect-[4/3] sm:aspect-[4/5] lg:aspect-[16/11]', 3: 'aspect-[4/3] sm:aspect-[4/5] lg:aspect-[3/4]' }[dests.length] ?? '';
  const big = !slider && dests.length <= 2;
  if (!slider) track.className = `max-w-site mx-auto px-4 sm:px-6 grid gap-5 ${GRID}`;
  track.innerHTML = dests.map((d) => {
    const n = D.cruises.filter((c) => c.route.some((p) => p.startsWith(d.name))).length;
    return `<a href="${SC.route('destinations')}#${encodeURIComponent(d.slug)}" class="group relative block rounded-[22px] overflow-hidden ${SHAPE}">
      <img src="${SC.esc(d.image)}" alt="${SC.esc(SC.port(d.name))}, ${SC.esc(d.country)}" loading="lazy" class="absolute inset-0 w-full h-full object-cover transition duration-700 group-hover:scale-105">
      <div class="absolute inset-0 bg-gradient-to-t from-ocean-900/90 via-ocean-900/25 to-transparent"></div>
      <div class="absolute bottom-0 inset-x-0 ${big ? 'p-6 sm:p-8' : 'p-5'} text-white">
        <p class="text-sm font-semibold text-ocean-100">${SC.esc(d.country)}</p>
        <h3 class="font-display font-semibold ${big ? 'text-3xl sm:text-4xl' : 'text-2xl'}">${SC.esc(SC.port(d.name))}</h3>
        ${d.blurb ? `<p class="${big ? 'text-base max-w-xl' : 'text-sm'} text-ocean-100 mt-1.5 line-clamp-2">${SC.esc(d.blurb)}</p>` : ''}
        <div class="mt-4 flex items-center justify-between gap-3">
          <p class="inline-flex text-xs font-bold bg-white/20 backdrop-blur px-2.5 py-1 rounded-full">${SC.tc('ui.cruises', n)}</p>
          ${big ? `<span class="grid place-items-center w-10 h-10 rounded-full bg-white/20 backdrop-blur transition group-hover:bg-white group-hover:text-ocean-700">${SC.icon('chevron-right', 'w-5 h-5 rtl:rotate-180')}</span>` : ''}
        </div>
      </div>
    </a>`;
  }).join('');

  const arrows = $$('[data-slide]');
  const paintArrows = () => arrows.forEach((b) => { b.hidden = !slider || track.scrollWidth <= track.clientWidth + 1; });
  // Re-check when the cards get their size: the Tailwind CDN styles them a moment after they are added, and on resize
  const sized = new ResizeObserver(paintArrows);
  sized.observe(track);
  if (track.firstElementChild) sized.observe(track.firstElementChild);
  arrows.forEach((b) => b.addEventListener('click', () => {
    const dir = document.documentElement.dir === 'rtl' ? -1 : 1;
    track.scrollBy({ left: Number(b.dataset.slide) * dir * track.clientWidth * 0.8, behavior: 'smooth' });
  }));

  /* ---------- Testimonials slider ---------- */
  const reviews = $('#testimonials');
  const stars = (rating, size) => Array.from({ length: 5 }, (_, i) => SC.icon('star', `${size} ${i < Math.round(rating) ? '' : 'opacity-25'}`, true)).join('');
  reviews.innerHTML = D.testimonials.map((t) => `
    <figure class="card p-6 flex flex-col snap-start shrink-0 w-[86%] sm:w-[calc((100%-1.5rem)/2)] lg:w-[calc((100%-3rem)/3)]">
      <div class="flex gap-0.5 text-sun-500" aria-label="${SC.t('ui.stars', { rating: t.rating })}">${stars(t.rating, 'w-4 h-4')}</div>
      <blockquote class="mt-4 text-[1.02rem] leading-relaxed line-clamp-6" data-review-text>“${SC.esc(t.text)}”</blockquote>
      <button type="button" class="hidden self-start mt-2 text-sm font-bold text-ocean-600 hover:underline" data-review-more aria-expanded="false">${SC.t('ui.read_more')}</button>
      <figcaption class="mt-auto pt-6 flex items-center gap-3">
        <span class="grid place-items-center shrink-0 w-10 h-10 rounded-full bg-ocean-100 text-ocean-700 font-bold">${SC.esc(t.name[0])}</span>
        <span class="min-w-0"><span class="block font-bold">${SC.esc([t.name, t.from].filter(Boolean).join(SC.lang() === 'ar' ? '، ' : ', '))}</span>${t.cruise ? `<span class="block text-sm text-muted truncate" title="${SC.esc(t.cruise)}">${SC.esc(t.cruise)}</span>` : ''}</span>
      </figcaption>
    </figure>`).join('');
  // Summary next to the title: average stars and how many reviews
  if (D.testimonials.length) {
    const avg = D.testimonials.reduce((s, t) => s + Number(t.rating), 0) / D.testimonials.length;
    $('#testimonials-score').innerHTML = `<span class="flex gap-0.5 text-sun-500">${stars(avg, 'w-4 h-4')}</span><span class="font-bold text-ink tabular">${avg.toFixed(1)}</span><span>· ${SC.tc('ui.reviews_count', D.testimonials.length)}</span>`;
  }
  // "Read more" only on reviews longer than the 6 lines shown
  const markLongReviews = () => $$('[data-review-text].line-clamp-6', reviews).forEach((q) => q.nextElementSibling.classList.toggle('hidden', q.scrollHeight <= q.clientHeight + 1));
  reviews.addEventListener('click', (e) => {
    const b = e.target.closest('[data-review-more]'); if (!b) return;
    const open = b.previousElementSibling.classList.toggle('line-clamp-6') === false;
    b.setAttribute('aria-expanded', open); b.textContent = SC.t(open ? 'ui.read_less' : 'ui.read_more');
  });
  // Arrows move one page of cards; they and the progress bar hide when every card already fits
  const reviewArrows = $$('[data-review-slide]');
  const paintReviews = () => {
    const max = reviews.scrollWidth - reviews.clientWidth, at = Math.abs(reviews.scrollLeft); // scrollLeft is negative in RTL
    const fits = max <= 1;
    $('#testimonials-arrows').classList.toggle('hidden', fits);
    $('#testimonials-progress').classList.toggle('hidden', fits);
    reviewArrows[0].disabled = at <= 1; reviewArrows[1].disabled = at >= max - 1;
    // The bar follows the cards frame by frame (a transform, not an animated margin, so it never lags behind)
    const bar = $('#testimonials-progress > div'), shown = reviews.clientWidth / reviews.scrollWidth;
    const rtl = document.documentElement.dir === 'rtl' ? -1 : 1;
    bar.style.width = `${shown * 100}%`;
    bar.style.transform = `translateX(${fits ? 0 : rtl * (at / max) * ((1 - shown) / shown) * 100}%)`;
  };
  let reviewsFrame = 0;
  const paintReviewsSoon = () => { if (!reviewsFrame) reviewsFrame = requestAnimationFrame(() => { reviewsFrame = 0; paintReviews(); }); };
  reviewArrows.forEach((b) => b.addEventListener('click', () => {
    const dir = document.documentElement.dir === 'rtl' ? -1 : 1;
    reviews.scrollBy({ left: Number(b.dataset.reviewSlide) * dir * reviews.clientWidth, behavior: 'smooth' });
  }));
  reviews.addEventListener('scroll', paintReviewsSoon, { passive: true });
  // Re-measured whenever the row or a card changes size: the Tailwind CDN styles the new cards a moment after
  // they are added (before that they are much wider), and fonts or "Read more" change heights and widths too
  const reviewsResize = new ResizeObserver(() => { markLongReviews(); paintReviews(); });
  [reviews, ...reviews.children].forEach((el) => reviewsResize.observe(el));
  markLongReviews(); paintReviews();

  /* ---------- Newsletter ---------- */
  $('#newsletter').addEventListener('submit', (e) => {
    e.preventDefault();
    const input = $('#nl-email');
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(input.value.trim())) {
      input.classList.add('is-invalid'); SC.toast(SC.t('ui.home.email_invalid'), 'error'); input.focus(); return;
    }
    input.classList.remove('is-invalid');
    // Laravel: store the subscriber
    SC.api('POST', SC.route('newsletter'), { email: input.value.trim() }).then((r) => {
      if (!r.ok) { input.classList.add('is-invalid'); SC.toast(SC.apiError(r), 'error'); return; }
      input.value = '';
      SC.toast(SC.t('ui.home.subscribed'));
    });
  });

  // Video: the YouTube player replaces the still only when the visitor presses play (home.blade.php #video-box)
  const videoBtn = document.querySelector('#video-box [data-video-src]');
  if (videoBtn) videoBtn.addEventListener('click', () => {
    const frame = document.createElement('iframe');
    frame.src = videoBtn.dataset.videoSrc;
    frame.title = videoBtn.dataset.videoTitle;
    frame.className = 'w-full h-full';
    frame.allow = 'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; fullscreen';
    frame.referrerPolicy = 'strict-origin-when-cross-origin';
    videoBtn.replaceWith(frame);
    frame.focus();
  });
});
