const pad = (value: number) => String(value).padStart(2, '0');

/** YYYY-MM-DD of a moment, on the phone's calendar. */
export function localDate(date: Date): string {
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/**
 * "YYYY-MM-DD HH:mm" of a server time (ISO with zone) in the phone's zone,
 * with Latin digits like every other number in the app. A bare date stays as
 * it is; something unreadable is shown as it came.
 */
export function localDateTime(value: string): string {
  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
    return value;
  }
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) {
    return value;
  }
  return `${localDate(date)} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** The day of a server time in the phone's zone. */
export function localDay(value: string): string {
  return localDateTime(value).slice(0, 10);
}
