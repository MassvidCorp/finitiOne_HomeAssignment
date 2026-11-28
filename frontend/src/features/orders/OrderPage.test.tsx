import { screen } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import type { Order } from '../../api/types';
import { renderApp } from '../../test/render';
import { api, errorEnvelope, fixtures, server } from '../../test/server';

const pendingOrder: Order = {
  ...fixtures.notifiedOrder,
  sub_orders: fixtures.notifiedOrder.sub_orders.map((s) => ({ ...s, status: 'pending', notified_at: null })),
};

describe('order page', () => {
  it('polls while sub-orders are pending, until the vendors are notified', async () => {
    let calls = 0;
    server.use(
      http.get(api('/orders/:id'), () => {
        calls += 1;
        return HttpResponse.json(calls === 1 ? pendingOrder : fixtures.notifiedOrder);
      }),
    );
    renderApp(`/orders/${fixtures.notifiedOrder.id}`);

    expect(await screen.findAllByText('Notifying vendor…')).toHaveLength(3);
    expect(await screen.findAllByText('Vendor notified', {}, { timeout: 4_000 })).toHaveLength(3);
    expect(screen.getByText(/Order total/)).toBeInTheDocument();
  });

  it('shows a not-found order as an error', async () => {
    server.use(http.get(api('/orders/:id'), () => HttpResponse.json(errorEnvelope('ORDER_NOT_FOUND', 'The order does not exist.'), { status: 404 })));
    renderApp('/orders/01JDZ8R3ABCDEFGHJKMNPQRSTV');

    expect(await screen.findByRole('alert')).toHaveTextContent('The order does not exist.');
  });
});
