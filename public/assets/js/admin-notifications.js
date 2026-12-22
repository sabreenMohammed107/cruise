/* =====================================================================
   Admin panel: notifications bell (layouts/admin.blade.php)
   ---------------------------------------------------------------------
   Polls GET /admin/notifications every 15 s (not while the tab is hidden),
   fills the dropdown and the red unread badge, and shows a small toast in
   the corner when a new unread notification arrives. Clicking an item marks
   it read (POST /admin/notifications/{id}/read) and opens its booking or
   contact message;
   "Mark all as read" posts to /admin/notifications/read-all.
   Server side: App\Http\Controllers\Admin\NotificationController.
   Needs core.js (SC.icon, SC.esc, the [data-dropdown] behaviour).
   ===================================================================== */
(() => {
  const root = document.getElementById('admin-notifications');
  if (!root || !window.fetch) return;

  const INTERVAL = 15000;
  const base = root.dataset.url;
  const storeKey = 'sc_admin_notif_seen_' + (root.dataset.user || '');
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const badge = root.querySelector('[data-notif-badge]');
  const list = root.querySelector('[data-notif-list]');
  const empty = root.querySelector('[data-notif-empty]');
  const readAll = root.querySelector('[data-notif-read-all]');
  const esc = (s) => (window.SC?.esc ? SC.esc(s) : String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`));
  const icon = (name, cls) => (window.SC?.icon ? SC.icon(name, cls) : '');

  // Look of each kind of notification (the history page does the same: admin/notifications/index.blade.php)
  const KINDS = {
    new_booking: { icon: 'ship', tone: 'bg-ocean-50 text-ocean-600', link: 'View booking' },
    booking_assigned: { icon: 'user', tone: 'bg-sun-50 text-sun-600', link: 'View booking' },
    contact_message_assigned: { icon: 'chat', tone: 'bg-lagoon-50 text-lagoon-600', link: 'Open message' },
    reconfirm_requested: { icon: 'alert', tone: 'bg-sun-50 text-sun-600', link: 'View booking' },
  };

  let timer = null;
  let stopped = false;
  let items = [];

  // --- What this person has already been shown (localStorage can be missing or blocked: then every page starts fresh)
  const loadSeen = () => {
    try { return JSON.parse(localStorage.getItem(storeKey)) || null; } catch (e) { return null; }
  };
  const saveSeen = (seen) => {
    try { localStorage.setItem(storeKey, JSON.stringify(seen)); } catch (e) { /* not stored: fine */ }
  };
  let seen = loadSeen(); // { at: newest created_at shown (ms), ids: [...] }

  const request = (url, method = 'GET') => fetch(url, {
    method,
    credentials: 'same-origin',
    keepalive: method !== 'GET',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(method !== 'GET' ? { 'X-CSRF-TOKEN': csrf } : {}) },
  }).then((r) => {
    // Signed out or session expired: stop asking until the page is reloaded
    if (r.status === 401 || r.status === 419) { stopped = true; clearTimeout(timer); }
    if (!r.ok) throw new Error('HTTP ' + r.status);
    return r.json();
  });

  // --- Badge and list
  const setCount = (n) => {
    badge.textContent = n > 99 ? '99+' : String(n);
    badge.classList.toggle('hidden', n < 1);
    readAll.disabled = n < 1;
    root.querySelector('[data-dropdown-trigger]').setAttribute('aria-label', n ? `Notifications (${n} unread)` : 'Notifications');
  };

  const row = (n) => `
    <li>
      <a href="${esc(n.url || '#')}" data-notif-id="${esc(n.id)}" data-read="${n.read ? 1 : 0}" role="menuitem"
         class="flex gap-3 px-4 py-3 hover:bg-ocean-50 ${n.read ? '' : 'bg-ocean-50/60'}">
        <span class="mt-0.5 shrink-0 grid place-items-center w-8 h-8 rounded-full ${KINDS[n.type]?.tone || KINDS.new_booking.tone}">
          ${icon(KINDS[n.type]?.icon || KINDS.new_booking.icon, 'w-4 h-4')}
        </span>
        <span class="min-w-0 flex-1">
          <span class="block text-sm ${n.read ? 'text-muted' : 'font-semibold text-ink'}">${esc(n.message)}</span>
          <span class="block text-xs text-muted mt-0.5">${esc(n.created_human || '')}</span>
        </span>
        ${n.read ? '' : '<span class="mt-2 shrink-0 w-2 h-2 rounded-full bg-red-600" aria-label="Unread"></span>'}
      </a>
    </li>`;

  const render = (data) => {
    items = data.items || [];
    setCount(data.unread_count || 0);
    list.innerHTML = items.map(row).join('');
    empty.textContent = 'No notifications yet.';
    empty.hidden = items.length > 0;
  };

  // --- Toast in the corner for what arrived since last time
  const toast = (fresh) => {
    document.getElementById('admin-notif-toast')?.remove();
    const first = fresh[0];
    const more = fresh.length > 1 ? `<span class="block text-xs text-white/70 mt-1">and ${fresh.length - 1} more</span>` : '';
    const box = document.createElement('div');
    box.id = 'admin-notif-toast';
    box.setAttribute('role', 'status');
    box.className = 'fixed z-[95] bottom-5 right-4 left-4 sm:left-auto sm:w-[22rem] rounded-2xl bg-ocean-900 text-white shadow-2xl p-4 flex gap-3 items-start';
    box.innerHTML = `
      <span class="shrink-0 grid place-items-center w-9 h-9 rounded-full bg-white/10">${icon('bell', 'w-5 h-5')}</span>
      <div class="min-w-0 flex-1">
        <p class="text-sm font-semibold leading-snug">${esc(first.message)}</p>${more}
        ${first.url ? `<a href="${esc(first.url)}" data-notif-id="${esc(first.id)}" data-read="0" class="inline-flex mt-2 text-sm font-semibold text-lagoon-400 hover:text-white underline underline-offset-2">${esc(KINDS[first.type]?.link || KINDS.new_booking.link)}</a>` : ''}
      </div>
      <button type="button" class="shrink-0 text-white/70 hover:text-white" aria-label="Dismiss" data-notif-dismiss>${icon('x', 'w-4 h-4')}</button>`;
    document.body.appendChild(box);
    box.querySelector('[data-notif-dismiss]').addEventListener('click', () => box.remove());
    setTimeout(() => box.remove(), 12000);
  };

  const remember = () => {
    const newest = Math.max(0, ...items.map((n) => Date.parse(n.created_at) || 0));
    seen = { at: Math.max(newest, seen?.at || 0), ids: items.map((n) => n.id) };
    saveSeen(seen);
  };

  const announce = () => {
    // First visit (nothing remembered): no toast for what was already there
    if (seen) {
      const known = new Set(seen.ids || []);
      const fresh = items.filter((n) => !n.read && !known.has(n.id) && (Date.parse(n.created_at) || 0) >= (seen.at || 0));
      if (fresh.length) toast(fresh);
    }
    remember();
  };

  // --- Polling (paused while the tab is hidden, resumed with an immediate check)
  const schedule = () => {
    clearTimeout(timer);
    if (!stopped && !document.hidden) timer = setTimeout(tick, INTERVAL);
  };
  const tick = () => request(base).then((data) => { render(data); announce(); }).catch(() => {}).finally(schedule);

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) clearTimeout(timer);
    else if (!stopped) tick();
  });

  // --- Clicks: an item (list or toast) marks it read, then opens it
  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[data-notif-id]');
    if (!link || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
    if (link.dataset.read === '1') return; // already read: just follow the link
    e.preventDefault();
    const go = () => { if (link.getAttribute('href') !== '#') window.location.href = link.href; };
    request(`${base}/${encodeURIComponent(link.dataset.notifId)}/read`, 'POST').catch(() => {}).finally(go);
  });

  readAll.addEventListener('click', () => {
    readAll.disabled = true;
    request(`${base}/read-all`, 'POST')
      .then(() => render({ unread_count: 0, items: items.map((n) => ({ ...n, read: true })) }))
      .catch(() => { readAll.disabled = false; });
  });

  tick();
})();
