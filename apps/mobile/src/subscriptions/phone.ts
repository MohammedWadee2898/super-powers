/** The rule UpdateSubscriptionPhoneRequest applies (openapi: ^05[69][0-9]{7}$), after Arabic digits are read. */
export function isValidPhone(value: string): boolean {
  return /^05[69]\d{7}$/.test(value);
}
