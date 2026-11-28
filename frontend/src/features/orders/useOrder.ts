import { useQuery, type UseQueryResult } from '@tanstack/react-query';
import type { ApiError } from '../../api/client';
import { getOrder } from '../../api/endpoints';
import type { Order } from '../../api/types';

export const POLL_MS = 2_000;

/** The order; polls while any sub-order still waits for its vendor notification. */
export function useOrder(id: string): UseQueryResult<Order, ApiError> {
  return useQuery({
    queryKey: ['order', id],
    queryFn: ({ signal }) => getOrder(id, signal),
    refetchInterval: (query) => (query.state.data?.sub_orders.some((s) => s.status === 'pending') ? POLL_MS : false),
    retry: (failures, error) => error.status >= 500 && failures < 2,
  });
}
