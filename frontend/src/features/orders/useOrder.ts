import { useQuery, type UseQueryResult } from '@tanstack/react-query';
import type { ApiError } from '../../api/client';
import { getOrder } from '../../api/endpoints';
import type { Order } from '../../api/types';

export const POLL_MS = 2_000;

function isPending(order: Order | undefined): boolean {
  return order?.sub_orders.some((s) => s.status === 'pending') ?? false;
}

/** The order; polls while any sub-order waits for its vendor notification, then never refetches: it is final. */
export function useOrder(id: string): UseQueryResult<Order, ApiError> {
  return useQuery({
    queryKey: ['order', id],
    queryFn: ({ signal }) => getOrder(id, signal),
    staleTime: (query) => (isPending(query.state.data) ? 0 : Infinity),
    refetchInterval: (query) => (isPending(query.state.data) ? POLL_MS : false),
  });
}
