/** A report period typed by hand: two dates (YYYY-MM-DD), the first not after the second. */
export function validPeriod(from: string, to: string): boolean {
  const date = /^\d{4}-\d{2}-\d{2}$/;
  return date.test(from) && date.test(to) && !Number.isNaN(Date.parse(from)) && !Number.isNaN(Date.parse(to)) && from <= to;
}
