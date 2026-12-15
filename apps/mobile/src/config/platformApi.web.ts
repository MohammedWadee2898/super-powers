/**
 * The web app on the platform's own site (/app on the central domain) asks
 * that same site: no other address is built in, and the page's CSP allows
 * only its own origin.
 */
export function platformApiUrl(): string {
  return `${window.location.origin}/api/v2`;
}
