import { defineConfig } from 'astro/config';
import { fileURLToPath } from 'node:url';
import mdx from '@astrojs/mdx';
import starlight from '@astrojs/starlight';
import { unified } from '@astrojs/markdown-remark';

import {
  polipagePreset,
  enforcePageShape,
  canonicalSlugs,
} from './src/preset/index.js';
import { rehypeInlineCodeBreaks } from './src/preset/theme/inline-code-breaks.js';
import { PROFILES } from './src/preset/profiles.js';
import { withTheme } from './src/preset/theme/with-theme.js';

// The preset lives at docs/src/preset/. It's vendored from the
// sdk-docs-preset reference repo; see docs/src/preset/README.md.
// The `@preset` alias is what every MDX file uses to import shared
// components (e.g. `@preset/components/ApiKeyCallout.astro`) and the
// theme CSS path (`@preset/theme/poli-page.css`: `withTheme` below makes it the
// site's `customCss` and drops the preset's own `styles/poli-page.css`).
const presetRoot = fileURLToPath(new URL('./src/preset', import.meta.url));

// The pages embed their PHP snippets from the contract-tested example app
// (`import x from '@example/...?raw'`, cut with src/snippet.js).
const exampleRoot = fileURLToPath(new URL('../example-app', import.meta.url));

// This site has no home page (`/` redirects to the Install page, see `redirects`
// below), so the integration profile's `index.mdx` is not required here. The
// requirement is dropped here, in this config, rather than in the vendored preset,
// so a preset sync does not undo it. After a preset update, check that `PROFILES`
// is still exported and not frozen; if it is not, the build fails or this override
// silently stops applying.
PROFILES.integration.requiredPages = PROFILES.integration.requiredPages.filter(
  (page) => page !== 'index.mdx',
);

// The page-set lint, with the integration profile. It goes in both places:
// `markdown.processor` lints `.md` pages, `mdx()` lints `.mdx` pages.
const lint = [enforcePageShape, [canonicalSlugs, { profile: 'integration' }]];

// Keeps inline code chips whole and wraps tables so a wide one scrolls (the
// theme CSS keys on its output). Like the lint, it goes in both places.
const rehypePlugins = [rehypeInlineCodeBreaks];

// Run `astro build` from this folder (`npm run build` in docs/): the preset
// and the lint read the pages from the working directory.
export default defineConfig({
  site: 'https://poli-page.github.io',
  base: '/symfony',
  // The site has no home page: its root opens the Install page.
  redirects: { '/': '/symfony/getting-started/install/' },
  vite: {
    resolve: {
      alias: { '@preset': presetRoot, '@example': exampleRoot },
    },
  },
  markdown: {
    processor: unified({ remarkPlugins: lint, rehypePlugins }),
  },
  integrations: [
    starlight(
      withTheme(
        polipagePreset({
          profile: 'integration',
          framework: 'Symfony',
          repo: 'poli-page/symfony',
        }),
      ),
    ),
    // After starlight(), so Starlight uses this mdx() instead of its own.
    mdx({ optimize: true, gfm: true, remarkPlugins: lint, rehypePlugins }),
  ],
});
