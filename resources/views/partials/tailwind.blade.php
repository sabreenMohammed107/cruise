{{-- Tailwind (Play CDN) + brand theme, as in the template. Moves to a Vite build in phase 7.

     Step 50 (iOS Safari / WebKit): the CDN rebuilds its CSS on every DOM change, and its rebuilds could run side by
     side. Each one puts the classes it has just found in one shared place, marks them as done, and only reads that
     place later; a rebuild that started in between replaced them, so they never got any CSS. WebKit's timing hit this
     on every page: classes that only exist in the HTML the page scripts draw (h-[250px] on the cabin photos,
     text-right / start-4 on the date of birth, the colours of the discounts box…) had no CSS on iPhones, which left
     photos 0px high and colours black.
     The script below wraps the CDN's own observer (only the one created while the CDN script runs) so its rebuilds
     run one after the other: changes that come in during a rebuild are handed over right after it. The version is
     pinned, since this relies on how 3.4.17 rebuilds. --}}
<script>
  (function () {
    var Native = window.MutationObserver;
    if (!Native) return;
    function Guarded(callback) {
      var script = document.currentScript;
      if (!script || !/cdn\.tailwindcss\.com/.test(script.src)) return new Native(callback);
      var busy = false, waiting = [];
      var run = function (records, observer) {
        busy = true;
        Promise.resolve()
          .then(function () { return callback(records, observer); })
          .catch(function () {})
          .then(function () {
            busy = false;
            if (waiting.length) { var next = waiting; waiting = []; run(next, observer); }
          });
      };
      return new Native(function (records, observer) {
        if (busy) { waiting.push.apply(waiting, records); return; }
        run(records, observer);
      });
    }
    Guarded.prototype = Native.prototype;
    window.MutationObserver = Guarded;
  })();
</script>
<script src="https://cdn.tailwindcss.com/3.4.17"></script>
<script src="@asset('assets/js/tailwind.config.js')"></script>
