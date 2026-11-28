import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import type { Quote } from '../../api/types';
import { goldenCart, renderApp } from '../../test/render';
import { api, errorEnvelope, fixtures, server } from '../../test/server';

const raisedQuote: Quote = {
  ...fixtures.goldenQuote,
  totals: { subtotal_agorot: 49_240, discount_agorot: 5_624, total_agorot: 43_616, savings_agorot: 2_500 },
};

describe('review and submit', () => {
  it('previews one group per vendor before submitting', async () => {
    renderApp('/review', goldenCart);

    for (const vendor of ['MegaStore', 'TechZone', 'BookNook']) {
      expect(await screen.findByRole('heading', { name: vendor })).toBeInTheDocument();
    }
    expect(screen.getByText(/419\.06/)).toBeInTheDocument();
  });

  it('on a price change shows the new total, then confirms it with the same idempotency key', async () => {
    const attempts: { key: string | null; total: unknown }[] = [];
    server.use(
      http.post(api('/orders'), async ({ request }) => {
        const body = (await request.json()) as { expected_total_agorot: number };
        attempts.push({ key: request.headers.get('Idempotency-Key'), total: body.expected_total_agorot });
        if (body.expected_total_agorot !== 43_616) {
          return HttpResponse.json(errorEnvelope('PRICE_CHANGED', 'Prices changed.', { quote: raisedQuote }), { status: 409 });
        }
        return HttpResponse.json(fixtures.notifiedOrder, { status: 201 });
      }),
    );
    const { router } = renderApp('/review', goldenCart);
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: 'Place order' }));
    expect(await screen.findByText(/Prices changed since you added these items/)).toBeInTheDocument();
    expect(screen.getByText(/436\.16/)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Confirm new total' }));
    await waitFor(() => {
      expect(router.state.location.pathname).toBe(`/orders/${fixtures.notifiedOrder.id}/done`);
    });

    expect(attempts.map((a) => a.total)).toEqual([41_906, 43_616]);
    expect(attempts[0]?.key).toMatch(/^[0-9a-f-]{36}$/);
    expect(attempts[1]?.key).toBe(attempts[0]?.key);
    expect(JSON.parse(localStorage.getItem('marketplace.cart.v1') ?? '{}')).toMatchObject({ lines: {} });
  });

  it('shows a submit error and keeps the cart', async () => {
    server.use(http.post(api('/orders'), () => HttpResponse.json(errorEnvelope('INTERNAL_ERROR', 'Something went wrong.'), { status: 500 })));
    renderApp('/review', goldenCart);

    await userEvent.setup().click(await screen.findByRole('button', { name: 'Place order' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Something went wrong.');
    expect(screen.getByRole('button', { name: 'Place order' })).toBeEnabled();
  });

  it('has nothing to review with an empty cart', async () => {
    renderApp('/review');
    expect(await screen.findByText('There is nothing to review yet.')).toBeInTheDocument();
  });
});
