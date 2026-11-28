import { screen, within } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import { renderApp } from '../../test/render';
import { api, fixtures, server } from '../../test/server';

describe('my orders', () => {
  it('shows lifetime totals and each order with what it saved', async () => {
    renderApp('/account/orders');

    const stats = await screen.findByText('Saved vs other vendors');
    expect(stats.closest('div')).toHaveTextContent('₪25.00');

    const row = screen.getByRole('link', { name: /Wireless Mouse × 1, USB-C Cable × 5/ });
    expect(row).toHaveAttribute('href', `/orders/${fixtures.myOrders.orders[0]?.id ?? ''}`);
    expect(within(row).getByText('₪419.06')).toBeInTheDocument();
    expect(within(row).getByText('All vendors notified')).toBeInTheDocument();
  });

  it('has a way back to the catalog when there are no orders yet', async () => {
    server.use(
      http.get(api('/me/orders'), () =>
        HttpResponse.json({ orders: [], next_cursor: null, summary: { orders_count: 0, spent_agorot: 0, discount_agorot: 0, savings_agorot: 0 } }),
      ),
    );
    renderApp('/account/orders');

    expect(await screen.findByText("You haven't placed an order yet.")).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Browse the catalog' })).toHaveAttribute('href', '/');
  });

  it('shows the price comparison the order was placed with', async () => {
    renderApp(`/orders/${fixtures.notifiedOrder.id}`);

    expect(await screen.findByText(/You saved/)).toHaveTextContent('₪25.00');
    expect(screen.getAllByText('Our pick').length).toBeGreaterThan(0);
  });
});
