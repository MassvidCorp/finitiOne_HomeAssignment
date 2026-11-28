import { useMutation, useQueryClient, type UseMutationResult } from '@tanstack/react-query';
import type { ApiError } from '../../api/client';
import { placeOrder } from '../../api/endpoints';
import type { Order, PlaceOrderRequest } from '../../api/types';

export interface PlaceOrderVariables {
  request: PlaceOrderRequest;
  /** One per checkout attempt, reused on retry, so a retry can never create a second order. */
  idempotencyKey: string;
}

export function usePlaceOrder(): UseMutationResult<Order, ApiError, PlaceOrderVariables> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ request, idempotencyKey }) => placeOrder(request, idempotencyKey),
    onSuccess: (order) => {
      queryClient.setQueryData(['order', order.id], order);
    },
  });
}
