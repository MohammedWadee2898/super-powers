import { API_ERROR_CODES, type ApiErrorCode, type AppVersion, type Suspension } from './types';

/** Fallback Arabic messages for when the server's body is missing or unreadable. */
const FALLBACK_MESSAGES: Record<'network' | 'server_error' | 'unreadable', string> = {
  network: 'تعذّر الاتصال بالخادم. تحقّق من الإنترنت ثم أعد المحاولة.',
  server_error: 'حدث خطأ في الخادم. أعد المحاولة بعد قليل.',
  unreadable: 'وصل رد غير مفهوم من الخادم. أعد المحاولة.',
};

/** What a code means when the server sent none we know. */
function codeForStatus(status: number): ApiErrorCode {
  switch (status) {
    case 401:
      return 'unauthenticated';
    case 403:
      return 'forbidden';
    case 404:
      return 'not_found';
    case 409:
      return 'operation_conflict';
    case 422:
      return 'validation_failed';
    case 423:
      return 'tenant_read_only';
    case 426:
      return 'upgrade_required';
    case 429:
      return 'rate_limited';
    default:
      return 'server_error';
  }
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isKnownCode(value: unknown): value is ApiErrorCode {
  return typeof value === 'string' && (API_ERROR_CODES as readonly string[]).includes(value);
}

function readFieldErrors(value: unknown): Record<string, string[]> {
  if (!isRecord(value)) {
    return {};
  }
  const fieldErrors: Record<string, string[]> = {};
  for (const [field, messages] of Object.entries(value)) {
    if (Array.isArray(messages)) {
      const texts = messages.filter((message): message is string => typeof message === 'string' && message.trim() !== '');
      if (texts.length > 0) {
        fieldErrors[field] = texts;
      }
    }
  }
  return fieldErrors;
}

/**
 * A failed v2 request. `status` is 0 when no response arrived (network), which
 * for a write means "uncertain": resend with the same operation_id.
 */
export class ApiError extends Error {
  readonly status: number;
  readonly code: ApiErrorCode;
  readonly fieldErrors: Record<string, string[]>;
  readonly retryAfter: number | null;
  readonly update: AppVersion | null;
  readonly requestId: string | null;
  /** With `password_change_required` from sign-in: the ticket for POST /password (PasswordChangeTicket). */
  readonly changeTicket: string | null;
  /** With `tenant_suspended`: the company, the reason and the platform's contact. */
  readonly suspension: Suspension | null;

  constructor(options: {
    status: number;
    code: ApiErrorCode;
    message: string;
    fieldErrors?: Record<string, string[]>;
    retryAfter?: number | null;
    update?: AppVersion | null;
    requestId?: string | null;
    changeTicket?: string | null;
    suspension?: Suspension | null;
  }) {
    super(options.message);
    this.name = 'ApiError';
    this.status = options.status;
    this.code = options.code;
    this.fieldErrors = options.fieldErrors ?? {};
    this.retryAfter = options.retryAfter ?? null;
    this.update = options.update ?? null;
    this.requestId = options.requestId ?? null;
    this.changeTicket = options.changeTicket ?? null;
    this.suspension = options.suspension ?? null;
  }

  /**
   * No response at all, a 5xx, or a success the app could not read: a write
   * may or may not have happened, so it is sent again with the same operation_id.
   */
  get isUncertain(): boolean {
    return this.status === 0 || this.status >= 500 || (this.status >= 200 && this.status < 300);
  }

  /**
   * The server refused this very request for good, so it was not carried out
   * and the next try needs a new operation_id: a validation error (422) or the
   * same id with other data (409 operation_conflict). Anything else (401, 403
   * and 423 from middleware, 409 operation_in_progress, 426, 429) proves
   * nothing about an earlier send of the same id.
   */
  get isDefinitiveRefusal(): boolean {
    return this.status === 422 || (this.status === 409 && this.code === 'operation_conflict');
  }

  /** A request tried before the company's server is known (the tenant is not set yet). Nothing was sent. */
  static noCompany(): ApiError {
    return new ApiError({ status: 0, code: 'server_error', message: 'لم يُحدَّد خادم الشركة بعد. انتظر لحظة ثم أعد المحاولة.' });
  }

  static network(): ApiError {
    return new ApiError({ status: 0, code: 'server_error', message: FALLBACK_MESSAGES.network });
  }
}

/**
 * Turns an error response into an ApiError, reading the v2 error shape
 * (`message`, `code`, `errors`, `retry_after`, `update`, `request_id`).
 * The message shown is the first field error, then `message` (as the Flutter
 * client does), then an Arabic fallback; the server's text is never replaced
 * by an English one.
 */
export function parseApiError(status: number, body: unknown, headers?: { get(name: string): string | null }): ApiError {
  const code = isRecord(body) && isKnownCode(body.code) ? body.code : codeForStatus(status);

  if (!isRecord(body)) {
    return new ApiError({
      status,
      code,
      message: status >= 500 ? FALLBACK_MESSAGES.server_error : FALLBACK_MESSAGES.unreadable,
      retryAfter: readRetryAfter(undefined, headers),
      requestId: headers?.get('X-Request-Id') ?? null,
    });
  }

  const fieldErrors = readFieldErrors(body.errors);
  const firstFieldError = Object.values(fieldErrors)[0]?.[0];
  const serverMessage = typeof body.message === 'string' && body.message.trim() !== '' ? body.message : undefined;
  const fallback = status >= 500 ? FALLBACK_MESSAGES.server_error : FALLBACK_MESSAGES.unreadable;

  return new ApiError({
    status,
    code,
    message: firstFieldError ?? serverMessage ?? fallback,
    fieldErrors,
    retryAfter: readRetryAfter(body.retry_after, headers),
    update: isRecord(body.update) ? (body.update as unknown as AppVersion) : null,
    requestId: typeof body.request_id === 'string' ? body.request_id : (headers?.get('X-Request-Id') ?? null),
    changeTicket: typeof body.change_ticket === 'string' ? body.change_ticket : null,
    suspension: code === 'tenant_suspended' ? readSuspension(body) : null,
  });
}

function readText(value: unknown): string | null {
  return typeof value === 'string' && value.trim() !== '' ? value : null;
}

function readSuspension(body: Record<string, unknown>): Suspension {
  const contact = isRecord(body.contact) ? body.contact : {};
  return {
    company: readText(body.company),
    reason: readText(body.reason),
    contact: { phone: readText(contact.phone), whatsapp: readText(contact.whatsapp), email: readText(contact.email) },
  };
}

function readRetryAfter(value: unknown, headers?: { get(name: string): string | null }): number | null {
  if (typeof value === 'number' && Number.isFinite(value) && value >= 0) {
    return value;
  }
  const header = headers?.get('Retry-After');
  if (header && /^\d+$/.test(header.trim())) {
    return Number(header.trim());
  }
  return null;
}
