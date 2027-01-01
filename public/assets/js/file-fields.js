/* Laravel: the file fields of an agent's documents (partials/file-field.blade.php): "Become an agent", the agent portal
   and the admin panel. A chosen file shows its name and size; a wrong type or too large a file is refused at once,
   before anything is sent. The server checks again (App\Support\AgentDocuments). The words come with the fields, in the
   page's language. */
(() => {
  const NAMES = /\.(pdf|jpe?g|png)$/i;
  const TYPES = ['application/pdf', 'image/jpeg', 'image/png'];
  /* Error line of a field, and its red border; an empty message takes both away */
  const flag = (input, box, err, message) => {
    err.textContent = message;
    err.classList.toggle('show', !!message);
    box.classList.toggle('is-invalid', !!message);
    if (message) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
  };

  const refuse = new Map(); // file input → refuse(message): the server didn't take its file
  document.querySelectorAll('[data-file-field]').forEach((field) => {
    const input = field.querySelector('input[type="file"]');
    const [box, icon, name, note, err] = ['.file-box', '[data-file-icon]', '[data-file-name]', '[data-file-note]', '.err'].map((s) => field.querySelector(s));
    const empty = { name: name.textContent, note: note.textContent };
    const d = field.dataset;

    const size = (bytes) => (bytes < 1048576
      ? d.sizeKb.replace(':size', Math.max(1, Math.round(bytes / 1024)))
      : d.sizeMb.replace(':size', (bytes / 1048576).toFixed(1).replace(/\.0$/, '')));

    const problem = (file) => {
      if (!NAMES.test(file.name) && !TYPES.includes(file.type)) return d.msgType;
      if (file.size > +d.maxBytes) return d.msgSize;
      // PHP drops a form over post_max_size altogether; leave room for the other fields
      const together = [...input.form.querySelectorAll('input[type="file"]')].reduce((sum, el) => sum + (el.files[0]?.size || 0), 0);
      return together > +d.maxTotal - 65536 ? d.msgTotal : '';
    };

    const show = (message) => {
      if (message) input.value = ''; // a refused file is never sent
      const file = input.files[0];
      name.textContent = file ? file.name : empty.name;
      note.textContent = file ? size(file.size) : empty.note;
      icon.innerHTML = SC.icon(file ? 'check' : 'upload', 'w-5 h-5');
      box.classList.toggle('has-file', !!file);
      flag(input, box, err, message);
      field.querySelector('[data-file-again]')?.remove();
    };
    const changed = () => show(input.files[0] ? problem(input.files[0]) : '');
    input.addEventListener('change', changed);
    if (input.files.length) changed(); // "Back" in browsers that bring the chosen file back
    refuse.set(input, show);
  });

  /* "Become an agent" is sent in the background: a page loaded again after a mistake comes back with its file fields
     empty (browsers don't keep chosen files). The server's messages go under their fields, as when it prints them
     itself. An answer this doesn't know is left to the browser: the form is sent again the ordinary way. */
  document.querySelectorAll('form[data-keep-files]').forEach((form) => {
    const d = form.dataset;
    const button = form.querySelector('button:not([type]), button[type="submit"]');
    const general = form.querySelector('[data-files-error]');

    const mark = (input, message) => {
      if (refuse.has(input)) { if (message) refuse.get(input)(message); return; }
      let cell = input;
      while (cell.parentElement !== form) cell = cell.parentElement;
      let err = cell.querySelector('.err');
      if (!err) {
        if (!message) return;
        err = document.createElement('p');
        err.className = 'err';
        err.id = `${input.id}-err`;
        cell.append(err);
        input.setAttribute('aria-describedby', err.id);
      }
      flag(input, input, err, message);
    };
    const say = (message) => { general.textContent = message; general.classList.toggle('show', !!message); };

    // A field being put right loses its message
    form.addEventListener('input', (e) => { if (e.target.hasAttribute('aria-invalid')) mark(e.target, ''); });

    form.addEventListener('submit', async (e) => {
      if (d.sending) return; // a second click: core.js stops it (data-submit-once)
      e.preventDefault();
      const words = button.innerHTML;
      button.textContent = d.msgSending;

      const post = () => fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      let res = null, data = null;
      try {
        res = await post();
        if (res.status === 419) {
          // The session ran out while the papers were being found: once more, with the token of a fresh page
          const page = new DOMParser().parseFromString(await (await fetch(location.pathname)).text(), 'text/html');
          form.elements._token.value = page.querySelector('meta[name="csrf-token"]').content;
          res = await post();
        }
        data = await res.json();
      } catch (error) { /* no connection, or an answer that isn't JSON */ }

      if (res?.ok && data?.sent) {
        const done = document.querySelector('template[data-sent]').content.firstElementChild.cloneNode(true);
        form.replaceWith(done);
        SC.hydrateIcons(done);
        done.scrollIntoView({ block: 'center' });
        done.focus({ preventScroll: true });
        return;
      }

      const errors = res?.status === 422 ? data?.errors : null;
      const message = !res ? d.msgOffline : { 413: d.msgRefused, 429: d.msgBusy }[res.status];
      if (!errors && !message) { form.submit(); return; }

      // It can be sent again (core.js locked it)
      delete d.sending;
      button.innerHTML = words;
      button.disabled = false;
      button.removeAttribute('aria-busy');

      [...form.elements].filter((el) => el.hasAttribute('aria-invalid')).forEach((el) => mark(el, ''));
      Object.entries(errors || {}).forEach(([key, messages]) => {
        const input = form.elements[key === 'dial' ? 'phone' : key];
        if (input) mark(input, messages[0]);
      });
      say(message || '');
      const first = form.querySelector('[aria-invalid="true"]');
      (first || general).scrollIntoView({ block: 'center' });
      first?.focus({ preventScroll: true });
    });
  });
})();
