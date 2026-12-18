/**
 * Whether a part may draw what takes its colour from the theme in
 * JavaScript. On a phone always (useTakenOver.web.ts: in a browser, once the
 * app has taken over a page rendered at build time).
 */
export function useTakenOver(): boolean {
  return true;
}
