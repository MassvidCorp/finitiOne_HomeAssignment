import { keepPreviousData, useInfiniteQuery } from '@tanstack/react-query';
import { getProducts } from '../../api/endpoints';
import type { ProductFilter } from '../../api/types';

/** The matching products, a page at a time. The server filters, so only what is shown is loaded. */
export function useProducts(filter: ProductFilter) {
  return useInfiniteQuery({
    queryKey: ['products', filter],
    queryFn: ({ pageParam, signal }) => getProducts(filter, pageParam, signal),
    initialPageParam: null as number | null,
    getNextPageParam: (page) => page.next_cursor,
    placeholderData: keepPreviousData,
    staleTime: 5 * 60_000,
  });
}
