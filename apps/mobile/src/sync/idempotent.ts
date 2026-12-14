import { ApiError } from '@/api/errors';

/** How many times a send still running on the server is waited for. */
const IN_PROGRESS_ATTEMPTS = 3;
const MAX_WAIT_SECONDS = 5;

export const waitSeconds = (seconds: number) => new Promise<void>((resolve) => setTimeout(resolve, seconds * 1000));

export type SendOutcome<Result> =
  | { status: 'done'; result: Result }
  /** Refused for good (422, 409 operation_conflict): the next try needs a new operation_id. */
  | { status: 'refused'; error: ApiError }
  /** May or may not have happened: keep the operation_id and the body, and send them again as they are. */
  | { status: 'uncertain'; error: ApiError | null };

/**
 * Sends one idempotent write (an operation_id inside `send`). While the server
 * says the first send of the id is still running (409 operation_in_progress),
 * it waits the Retry-After it gives and asks again.
 */
export async function sendIdempotent<Result>(send: () => Promise<Result>, sleep: (seconds: number) => Promise<void> = waitSeconds): Promise<SendOutcome<Result>> {
  for (let attempt = 1; ; attempt++) {
    try {
      return { status: 'done', result: await send() };
    } catch (caught) {
      const error = caught instanceof ApiError ? caught : ApiError.network();
      if (error.code === 'operation_in_progress' && attempt < IN_PROGRESS_ATTEMPTS) {
        await sleep(Math.min(error.retryAfter ?? 2, MAX_WAIT_SECONDS));
        continue;
      }
      if (error.isDefinitiveRefusal) {
        return { status: 'refused', error };
      }
      return { status: 'uncertain', error: error.isUncertain ? null : error };
    }
  }
}
