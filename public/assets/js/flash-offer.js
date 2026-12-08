/* =====================================================================
   Safer Cruise — flash offer pop-up (step 48), after core.js
   ---------------------------------------------------------------------
   resources/views/partials/flash-offer.blade.php renders #flash-offer when App\Services\FlashOfferService finds a
   flash promo code running now (Cairo time) for this visitor (everyone / B2C / B2B).

   - Opens by itself once per tab session and per offer window (sessionStorage), never over another pop-up; closing
     it ("Later", ×, Esc, the backdrop) leaves the gift button (#flash-chip) with a small countdown to reopen it.
   - The countdown (D : HH : MM : SS, days only from 24 h) runs to the end of the window on the server's clock: the
     page knows the server's time when it was made (data-server-now) and keeps the difference with the browser's.
   - "Claim": POST /flash-offer/claim keeps the code in the session, this browser keeps it too (SC.flashClaim), it is
     copied to the clipboard, and 'sc:flash-claimed' tells the cruise / booking page to apply it now.
   - At zero: the pop-up and button go, the claimed copy is dropped, 'sc:flash-ended' tells the pages (the server
     refuses the code from then on anyway).
   ===================================================================== */
document.addEventListener('sc:ready', () => {
  const m = document.getElementById('flash-offer');
  if (!m || !window.SC) return;
  const chip = document.getElementById('flash-chip');
  const code = m.dataset.code;
  const ends = Number(m.dataset.ends) || 0;
  const skew = (Number(m.dataset.serverNow) || Date.now()) - Date.now();
  const now = () => Date.now() + skew;
  const SEEN = `sc_flash_seen_${m.dataset.id}_${ends}`;
  const claimBtn = m.querySelector('[data-flash-claim]');
  const claimText = m.querySelector('[data-flash-claim-text]');
  const timerBox = m.querySelector('[data-flash-timer]');
  const chipTime = chip && chip.querySelector('[data-flash-chip-time]');
  const pad = (n) => String(n).padStart(2, '0');
  let timer = null;

  const isClaimed = () => m.dataset.claimed === '1' || (SC.flashClaim.get() || {}).code === code;
  const paintClaimed = () => {
    if (!isClaimed()) return;
    claimBtn.classList.add('is-claimed');
    claimText.textContent = SC.t('flash.claimed_button');
  };

  const end = () => {
    clearInterval(timer);
    if (m.classList.contains('open')) SC.modal.close('flash-offer');
    m.remove(); chip?.remove();
    if ((SC.flashClaim.get() || {}).code === code) SC.flashClaim.clear();
    document.dispatchEvent(new CustomEvent('sc:flash-ended', { detail: { code } }));
  };

  const tick = () => {
    if (!ends) return;
    const left = Math.max(0, ends - now());
    if (left <= 0) { end(); return; }
    const s = Math.floor(left / 1000);
    const d = Math.floor(s / 86400);
    const h = Math.floor((s % 86400) / 3600), mi = Math.floor((s % 3600) / 60), se = s % 60;
    if (timerBox) {
      timerBox.querySelectorAll('[data-unit="d"]').forEach((el) => { el.hidden = d === 0; });
      timerBox.querySelector('[data-d]').textContent = d;
      timerBox.querySelector('[data-h]').textContent = pad(h);
      timerBox.querySelector('[data-m]').textContent = pad(mi);
      timerBox.querySelector('[data-s]').textContent = pad(se);
      timerBox.classList.toggle('is-urgent', s < 600);
    }
    if (chipTime) chipTime.textContent = `${d ? `${d}d ` : ''}${pad(h)}:${pad(mi)}:${pad(se)}`;
  };

  const open = () => {
    SC.session.set(SEEN, 1);
    if (chip) chip.hidden = true;
    paintClaimed();
    SC.modal.open('flash-offer');
  };
  // Closed any way (button, ×, Esc, backdrop): the gift button takes over
  new MutationObserver(() => { if (!m.classList.contains('open') && chip && document.body.contains(m)) chip.hidden = false; })
    .observe(m, { attributes: true, attributeFilter: ['class'] });
  chip?.addEventListener('click', open);

  claimBtn.addEventListener('click', async () => {
    if (claimBtn.disabled) return;
    claimBtn.disabled = true;
    const r = await SC.api('POST', m.dataset.claimUrl, { code });
    claimBtn.disabled = false;
    if (!r.ok) {
      SC.toast((r.data && r.data.message) || SC.t('flash.ended'), 'error');
      if (r.status === 422) end();
      return;
    }
    const data = { ...r.data }; delete data.message;
    SC.flashClaim.set(data);
    m.dataset.claimed = '1';
    try { await navigator.clipboard?.writeText(code); } catch (e) { /* not allowed: the code stays on screen */ }
    paintClaimed();
    SC.toast(r.data.message || SC.t('flash.claimed'));
    document.dispatchEvent(new CustomEvent('sc:flash-claimed', { detail: data }));
    setTimeout(() => SC.modal.close('flash-offer'), 900);
  });

  paintClaimed();
  tick();
  if (ends) timer = setInterval(tick, 1000);
  if (!document.body.contains(m)) return; // already over

  // First time in this tab for this window, and nothing claimed yet: open after a moment (not over another pop-up)
  if (!SC.session.get(SEEN, null) && !isClaimed()) {
    setTimeout(() => { if (document.body.contains(m) && !document.querySelector('.modal.open')) open(); else if (chip) chip.hidden = false; }, 1500);
  } else if (chip) {
    chip.hidden = false;
  }
});
