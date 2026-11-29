import { useQuery, type UseQueryResult } from '@tanstack/react-query';
import type { ApiError } from '../../api/client';
import { getCategories } from '../../api/endpoints';
import type { Category } from '../../api/types';

export function useCategories(): UseQueryResult<Category[], ApiError> {
  return useQuery({
    queryKey: ['categories'],
    queryFn: ({ signal }) => getCategories(signal),
    staleTime: 60 * 60_000,
  });
}
