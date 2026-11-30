const path = require('path');

// Mirror Nova's theme-driven "gray" palette instead of Tailwind's static one
const grayShades = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
const gray = Object.fromEntries(grayShades.map(shade => [shade, `rgba(var(--colors-gray-${shade}))`]));

module.exports = {
  content: [path.resolve(__dirname, 'resources/**/*.{vue,js,ts,jsx,tsx,scss}')],
  prefix: 'o1-',
  // Nova adds `dark` to <html>. A bare `.dark` selector would be rewritten to `.o1-dark` by
  // the prefix above and never match, but Tailwind leaves attribute selectors alone.
  // Must be 'class' and not 'selector', as the latter uses :where(), which adds no specificity. Other
  // packages with the same prefix define the same light mode classes and would override dark mode.
  darkMode: ['class', '[class~="dark"]'],
  theme: {
    extend: {
      colors: { gray },
    },
  },
  safelist: [],
};
