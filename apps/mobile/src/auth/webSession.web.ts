/**
 * The web app (/app, same origin as the API): the server keeps the token in
 * an HttpOnly, SameSite=Strict cookie (WebAppSession), so the page sends no
 * Authorization header and holds only a marker that it is signed in.
 */
export const COOKIE_SESSION = true;

export const COOKIE_SESSION_MARKER = 'cookie-session';

export function bearerFor(_token: string | null): string | null {
  return null;
}

export const loginClient: { client?: 'web' } = { client: 'web' };
