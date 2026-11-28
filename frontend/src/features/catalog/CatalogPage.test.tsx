import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import { api, errorEnvelope, server } from '../../test/server';
import { goldenCart, renderApp } from '../../test/render';

describe('catalog and cart', () => {
  it('lists products with their best vendor and price', async () => {
    renderApp('/');

    const mouse = (await screen.findByRole('heading', { name: 'Wireless Mouse' })).closest('article');
    expect(mouse).not.toBeNull();
    // The first mention is the winning vendor; the others are inside the comparison table.
    expect(within(mouse as HTMLElement).getAllByText('MegaStore')[0]).toHaveClass('product__vendor-name');
    expect(within(mouse as HTMLElement).getByText('Compare 4 vendors')).toBeInTheDocument();
    expect((mouse as HTMLElement).querySelector('.product__price')).toHaveTextContent('₪84.90');
    expect(screen.getByText('Your cart is empty.')).toBeInTheDocument();
  });

  it('shows the quote: vendor, discounts per line and the totals', async () => {
    renderApp('/', goldenCart);

    const cart = await screen.findByRole('complementary', { name: 'Your cart' });
    expect(await within(cart).findByText('Buy 5+ -5%')).toBeInTheDocument();
    expect(within(cart).getByText('Books -10%')).toBeInTheDocument();
    expect(within(cart).getByText(/419\.06/)).toBeInTheDocument();
  });

  it('sends one quote request for a burst of quantity clicks', async () => {
    const bodies: unknown[] = [];
    server.use(
      http.post(api('/cart/quote'), async ({ request }) => {
        bodies.push(await request.json());
        return HttpResponse.json((await import('../../test/fixtures/quote-golden.json')).default);
      }),
    );
    renderApp('/', { lines: { 1: 1 } });
    await waitFor(() => {
      expect(bodies).toHaveLength(1);
    });

    const more = await screen.findByRole('button', { name: 'One more Wireless Mouse' });
    const user = userEvent.setup();
    await user.click(more);
    await user.click(more);
    await user.click(more);

    await waitFor(() => {
      expect(bodies).toHaveLength(2);
    });
    expect(bodies[1]).toEqual({ lines: [{ product_id: 1, quantity: 4 }] });
  });

  it('shows the API error when the cart cannot be priced, with a retry', async () => {
    server.use(
      http.post(api('/cart/quote'), () =>
        HttpResponse.json(errorEnvelope('PRODUCT_UNAVAILABLE', 'Some products are not available from any vendor.', { product_ids: [7] }), { status: 422 }),
      ),
    );
    renderApp('/', { lines: { 7: 1 } });

    expect(await screen.findByRole('alert')).toHaveTextContent('Some products are not available from any vendor.');
    expect(screen.getByRole('button', { name: 'Try again' })).toBeInTheDocument();
  });

  it('shows a retryable error when the catalog cannot load', async () => {
    server.use(http.get(api('/products'), () => HttpResponse.json(errorEnvelope('INTERNAL_ERROR', 'Something went wrong.'), { status: 500 })));
    renderApp('/');

    expect(await screen.findByRole('alert')).toHaveTextContent('Something went wrong.');
  });
});
