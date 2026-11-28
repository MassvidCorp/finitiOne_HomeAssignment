import { useMutation, useQueryClient, type UseMutationResult } from '@tanstack/react-query';
import { useNavigate } from 'react-router';
import type { ApiError } from '../../api/client';
import { login, logout, register } from '../../api/endpoints';
import type { Customer, LoginRequest, RegisterRequest } from '../../api/types';
import { ME_KEY } from './useMe';

/**
 * Who is signed in changes every price (loyalty tier) and every private page, so a change of
 * customer writes the new one and drops everything cached for the previous one.
 */
function useSwitchCustomer() {
  const queryClient = useQueryClient();
  return (customer: Customer | null) => {
    queryClient.removeQueries({ queryKey: ['quote'] });
    queryClient.removeQueries({ queryKey: ['order'] });
    queryClient.removeQueries({ queryKey: ['my-orders'] });
    queryClient.setQueryData(ME_KEY, customer);
  };
}

export function useLogin(): UseMutationResult<Customer | null, ApiError, LoginRequest> {
  const switchCustomer = useSwitchCustomer();
  return useMutation({
    mutationFn: async (request) => (await login(request)).customer,
    onSuccess: switchCustomer,
  });
}

export function useRegister(): UseMutationResult<Customer | null, ApiError, RegisterRequest> {
  const switchCustomer = useSwitchCustomer();
  return useMutation({
    mutationFn: async (request) => (await register(request)).customer,
    onSuccess: switchCustomer,
  });
}

/**
 * Leave for the catalog first, then forget the customer: forgetting first would let a private
 * page's guard send the shopper to the sign-in page instead.
 */
export function useLogout(): UseMutationResult<null, ApiError, void> {
  const switchCustomer = useSwitchCustomer();
  const navigate = useNavigate();
  return useMutation({
    mutationFn: logout,
    onSuccess: async () => {
      // flushSync: the catalog must be on screen (the guard unmounted) before the customer goes.
      await navigate('/', { replace: true, flushSync: true });
      switchCustomer(null);
    },
  });
}
