/**
 * After `expo export --platform web` (npm run build:web): makes the export
 * behave as the app does on a phone, and reports what a first visit loads.
 *
 * - React Native reads `textAlign: left/right` as the line's start/end in a
 *   right-to-left app; a browser takes them literally. HeroUI's styles are
 *   written that way, so the exported CSS gets `start`/`end` (the page is
 *   dir="rtl"). Inline styles (left-to-right number fields) are untouched.
 * - Prints the gzipped size of the JavaScript and CSS the page loads first.
 */
import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';

const out = path.resolve(process.argv[2] ?? '../../resources/web-app');
const cssDir = path.join(out, '_expo/static/css');
for (const file of fs.existsSync(cssDir) ? fs.readdirSync(cssDir) : []) {
  const full = path.join(cssDir, file);
  const css = fs.readFileSync(full, 'utf8');
  fs.writeFileSync(full, css.replaceAll('text-align:left', 'text-align:start').replaceAll('text-align:right', 'text-align:end'));
}

const html = fs.readFileSync(path.join(out, 'index.html'), 'utf8');
const first = [...html.matchAll(/(?:src|href)="\/app\/(_expo\/static\/[^"]+\.(?:js|css))"/g)].map((match) => match[1]);
let total = 0;
for (const file of new Set(first)) {
  const size = zlib.gzipSync(fs.readFileSync(path.join(out, file)), { level: 9 }).length;
  total += size;
  console.log(`${String(Math.round(size / 1024)).padStart(5)} KB gz  ${file}`);
}
console.log(`${String(Math.round(total / 1024)).padStart(5)} KB gz  first load (JavaScript and CSS)`);
