/**
 * How a session is carried. On a phone, the token itself (secure storage,
 * Authorization header); webSession.web.ts is the web app's, where an
 * HttpOnly cookie carries it and the page never sees it.
 */

/** The bearer token to send for this session's token. */
export function bearerFor(token: string | null): string | null {
  return token;
}

/** Extra fields the sign-in sends. */
export const loginClient: { client?: 'web' } = {};
