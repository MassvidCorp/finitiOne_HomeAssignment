import { QueryClient } from '@tanstack/react-query';
import { ApiError } from './client';

/** Only a server error is worth repeating: a 4xx gets the same answer every time. */
export function shouldRetry(failures: number, error: Error): boolean {
  return error instanceof ApiError && error.status >= 500 && failures < 2;
}

export function createQueryClient(): QueryClient {
  return new QueryClient({ defaultOptions: { queries: { retry: shouldRetry } } });
}
