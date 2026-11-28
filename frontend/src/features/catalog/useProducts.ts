import { useQuery, type UseQueryResult } from '@tanstack/react-query';
import type { ApiError } from '../../api/client';
import { getProducts } from '../../api/endpoints';
import type { Product } from '../../api/types';

export function useProducts(): UseQueryResult<Product[], ApiError> {
  return useQuery({
    queryKey: ['products'],
    queryFn: ({ signal }) => getProducts(signal),
    staleTime: 5 * 60_000,
  });
}
