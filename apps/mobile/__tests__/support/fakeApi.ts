import { jest } from '@jest/globals';

import type { ApiClient, RequestOptions } from '@/api/client';

export type Handler = (path: string, options: RequestOptions) => unknown;

/** An ApiClient whose answers come from `handler`; throw an ApiError to fail a request. */
export function fakeApi(handler: Handler) {
  const request = jest.fn(async (path: string, options: RequestOptions) => handler(path, options ?? {}));
  return { api: { request } as unknown as ApiClient, request };
}
