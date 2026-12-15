/**
 * After `expo export --platform web` (npm run build:web, static output):
 * makes the export behave as the app does on a phone, fit the page's CSP,
 * and reports what a first visit loads.
 *
 * - React Native reads `textAlign: left/right` as the line's start/end in a
 *   right-to-left app; a browser takes them literally. HeroUI's styles are
 *   written that way, so the exported CSS gets `start`/`end` (the page is
 *   dir="rtl"). Inline styles (left-to-right number fields) are untouched.
 * - Pages: Laravel (WebAppController) serves login.html and company.html,
 *   rendered at build time so they paint before any script runs, and
 *   index.html for every other address. Expo marks a static page with an
 *   inline script (hydrate, do not re-render); the CSP allows no inline
 *   script, so it moves into a file, deferred before the app's scripts.
 *   index.html drops it: it is the shell for any address, and the router
 *   renders that address afresh. The other exported pages are removed.
 * - Fails if an inline script is left, and prints the gzipped size of the
 *   JavaScript and CSS each page loads first.
 * - Writes precache.json: every hashed file of this build, which the service
 *   worker fetches after a first visit so the whole app opens offline.
 */
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';

const out = path.resolve(process.argv[2] ?? '../../resources/web-app');
const PAGES = ['index.html', 'login.html', 'company.html'];
const MARK = /<script id="_R_">([^<]*)<\/script>/;

const cssDir = path.join(out, '_expo/static/css');
for (const file of fs.existsSync(cssDir) ? fs.readdirSync(cssDir) : []) {
  const full = path.join(cssDir, file);
  const css = fs.readFileSync(full, 'utf8');
  fs.writeFileSync(full, css.replaceAll('text-align:left', 'text-align:start').replaceAll('text-align:right', 'text-align:end'));
}

for (const page of PAGES) {
  const full = path.join(out, page);
  let html = fs.readFileSync(full, 'utf8');
  const mark = html.match(MARK);
  if (page === 'index.html') {
    html = html.replace(MARK, '');
  } else if (mark) {
    const name = `_expo/static/js/web/hydrate-${crypto.createHash('sha256').update(mark[1]).digest('hex').slice(0, 16)}.js`;
    fs.writeFileSync(path.join(out, name), `${mark[1]}\n`);
    // Deferred like the app's scripts and placed before them, so it still runs first without holding up the page.
    const flag = `<script defer src="/app/${name}"></script>`;
    html = html.replace(MARK, '');
    html = /<script defer/.test(html) ? html.replace(/<script defer/, `${flag}<script defer`) : html.replace('</body>', `${flag}</body>`);
  }
  if (/<script(?![^>]*\ssrc=)[^>]*>/.test(html)) {
    throw new Error(`${page} still has an inline script, which the page's CSP refuses.`);
  }
  fs.writeFileSync(full, html);
}

/** Removes every exported page but PAGES (and folders left empty). */
function prune(directory) {
  for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
    const full = path.join(directory, entry.name);
    if (entry.isDirectory()) {
      if (path.relative(out, full) !== '_expo') {
        prune(full);
        if (fs.readdirSync(full).length === 0) {
          fs.rmdirSync(full);
        }
      }
    } else if (entry.name.endsWith('.html') && !(directory === out && PAGES.includes(entry.name))) {
      fs.rmSync(full);
    }
  }
}
prune(out);

/** Every file under a folder, as /app/... addresses. */
function files(directory) {
  return fs.existsSync(directory)
    ? fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => (entry.isDirectory() ? files(path.join(directory, entry.name)) : [`/app/${path.relative(out, path.join(directory, entry.name)).split(path.sep).join('/')}`]))
    : [];
}
const hashed = [...files(path.join(out, '_expo/static')), ...files(path.join(out, 'assets'))].filter((file) => !file.endsWith('.map'));
fs.writeFileSync(path.join(out, 'precache.json'), `${JSON.stringify(hashed)}\n`);

for (const page of PAGES) {
  const html = fs.readFileSync(path.join(out, page), 'utf8');
  const first = [...html.matchAll(/(?:src|href)="\/app\/(_expo\/static\/[^"]+\.(?:js|css))"/g)].map((match) => match[1]);
  let total = 0;
  for (const file of new Set(first)) {
    total += zlib.gzipSync(fs.readFileSync(path.join(out, file)), { level: 9 }).length;
  }
  console.log(`${String(Math.round(total / 1024)).padStart(5)} KB gz  first load of ${page} (JavaScript and CSS)`);
}
