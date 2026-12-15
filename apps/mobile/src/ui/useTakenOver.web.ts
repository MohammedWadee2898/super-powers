import { useSyncExternalStore } from 'react';

const never = () => () => undefined;

/**
 * A page rendered at build time (the web sign-in) knows no theme colour in
 * JavaScript: HeroUI then draws black, and hydration keeps whatever the page
 * holds. A part that colours itself so (the checkbox's tick) is drawn only
 * once the app has taken the page over: false while rendering at build time
 * and while hydrating, true from the next render on.
 */
export function useTakenOver(): boolean {
  return useSyncExternalStore(
    never,
    () => true,
    () => false,
  );
}
