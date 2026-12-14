/**
 * The time by the server's clock, as far as the app can tell (MOBILE-APP.md
 * section 7, ported from mobile/lib/core/trusted_clock.dart). The phone's clock
 * is moved by how far it was from the server's last answer. Business rules
 * (whether readings are open, when a reading was taken, which day "today" is)
 * use trustedNow(); a phone set to the wrong day is told so.
 *
 * Unlike Flutter, the offset takes away half the round trip, and `server_time`
 * from /me and /reading-assignments counts too.
 */

/** Within this the phone is taken as right. */
export const CLOCK_TOLERANCE_MS = 5 * 60 * 1000;

let offsetMs = 0;
let known = false;

/** The server's time minus the phone's, once an answer has said. */
export function clockOffsetMs(): number {
  return offsetMs;
}

export function clockKnown(): boolean {
  return known;
}

export function clockIsOff(): boolean {
  return known && Math.abs(offsetMs) > CLOCK_TOLERANCE_MS;
}

export function trustedNow(): Date {
  return new Date(Date.now() + offsetMs);
}

/**
 * Learn the offset from a server time (a `Date` header or an ISO time). The
 * server read its clock about half way between sending and receiving. A
 * missing or malformed value changes nothing.
 */
export function observeServerTime(value: string | null | undefined, sentAt: number, receivedAt: number): void {
  if (!value) {
    return;
  }
  const server = Date.parse(value);
  if (Number.isNaN(server)) {
    return;
  }
  offsetMs = server - (sentAt + (receivedAt - sentAt) / 2);
  known = true;
}

/** Back to trusting the phone, as before any answer. */
export function resetClock(): void {
  offsetMs = 0;
  known = false;
}

/** The difference in words, for the warning: "3 ساعة", "1 يوم". */
export function describeClockOffset(): string {
  const minutes = Math.round(Math.abs(offsetMs) / 60_000);
  if (minutes >= 24 * 60) {
    return `${Math.round(minutes / (24 * 60))} يوم`;
  }
  if (minutes >= 60) {
    return `${Math.round(minutes / 60)} ساعة`;
  }
  return `${minutes} دقيقة`;
}
