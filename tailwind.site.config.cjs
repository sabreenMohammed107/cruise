/* Tailwind 3.4.17 build of the public site's CSS (npm run build:css → public/assets/css/site.css).
   The theme is read from public/assets/js/tailwind.config.js, which the admin pages still load next to the Play CDN,
   so both stay one theme. */
const fs = require('fs');
const vm = require('vm');

const sandbox = { tailwind: {} };
vm.runInNewContext(fs.readFileSync(__dirname + '/public/assets/js/tailwind.config.js', 'utf8'), sandbox);

module.exports = {
  ...sandbox.tailwind.config,
  content: [
    './resources/views/**/*.blade.php',
    './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
    '!./resources/views/admin/**',
    './public/assets/js/**/*.js',
    './app/**/*.php',
    './config/**/*.php',
    './lang/**/*.php',
  ],
  // Classes put together in Blade from a colour name (bg-{{ $item->tone }}-50 …): Highlight::TONES
  safelist: [
    { pattern: /^(bg|text|border)-(ocean|lagoon|sun)-(50|100|400|500|600|700)$/ },
  ],
};
