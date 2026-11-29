import { useInfiniteQuery } from '@tanstack/react-query';
import { getMyOrders } from '../../api/endpoints';

/** The signed-in customer's orders, newest first, a page at a time (cursor = last order id). */
export function useMyOrders() {
  return useInfiniteQuery({
    queryKey: ['my-orders'],
    queryFn: ({ pageParam, signal }) => getMyOrders(pageParam, signal),
    initialPageParam: null as string | null,
    getNextPageParam: (page) => page.next_cursor,
  });
}
