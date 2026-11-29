import { keepPreviousData, useQuery, type UseQueryResult } from '@tanstack/react-query';
import type { ApiError } from '../../api/client';
import { quoteCart } from '../../api/endpoints';
import type { Quote, QuoteRequest } from '../../api/types';
import { useMe } from '../auth/useMe';

/** Cart → review reuses the quote. Placing the order always re-prices it on the server. */
const QUOTE_STALE_MS = 60_000;

/** The customer is part of the key: the same cart costs a Gold member less than a guest. */
export function quoteKey(customerId: number | null, request: QuoteRequest | null) {
  return ['quote', customerId, request?.lines ?? []] as const;
}

/**
 * The server's price for the cart: every price and discount on screen comes from here. The
 * previous quote stays on screen while the next one loads. A null request disables it.
 */
export function useQuote(request: QuoteRequest | null): UseQueryResult<Quote, ApiError> {
  const me = useMe();
  const customerId = me.data?.id ?? null;

  return useQuery({
    queryKey: quoteKey(customerId, request),
    queryFn: ({ signal }) => {
      if (request === null) throw new Error('useQuote ran without a request');
      return quoteCart(request, signal);
    },
    // Wait for the session check, so a signed-in customer is never priced as a guest first.
    enabled: request !== null && !me.isPending,
    placeholderData: keepPreviousData,
    staleTime: QUOTE_STALE_MS,
  });
}
