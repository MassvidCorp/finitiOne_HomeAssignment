import { useQuery, type UseQueryResult } from '@tanstack/react-query';
import type { ApiError } from '../../api/client';
import { getMe } from '../../api/endpoints';
import type { Customer } from '../../api/types';

export const ME_KEY = ['me'] as const;

/** The signed-in customer, or null for a guest. Sign-in and sign-out write it directly. */
export function useMe(): UseQueryResult<Customer | null, ApiError> {
  return useQuery({
    queryKey: ME_KEY,
    queryFn: async ({ signal }) => (await getMe(signal)).customer,
    staleTime: Infinity,
  });
}
