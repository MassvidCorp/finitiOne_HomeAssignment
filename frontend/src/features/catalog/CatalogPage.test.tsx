import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import { api, errorEnvelope, fixtures, server } from '../../test/server';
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

  it('asks the server to filter, with one request for a typed word', async () => {
    const queries: string[] = [];
    server.use(
      http.get(api('/products'), ({ request }) => {
        queries.push(new URL(request.url).search);
        return HttpResponse.json(fixtures.products);
      }),
    );
    renderApp('/');
    const user = userEvent.setup();
    await user.selectOptions(await screen.findByRole('combobox', { name: 'Filter by category' }), await screen.findByRole('option', { name: 'Books' }));
    await user.type(screen.getByRole('searchbox', { name: 'Search products' }), 'clean');

    await waitFor(() => {
      expect(queries).toEqual(['', '?category=2', '?category=2&search=clean']);
    });
  });

  describe('filters in the URL', () => {
    function recordQueries(empty = false) {
      const queries: string[] = [];
      server.use(
        http.get(api('/products'), ({ request }) => {
          const search = new URL(request.url).search;
          queries.push(search);
          return HttpResponse.json(empty && search !== '' ? { products: [], next_cursor: null } : fixtures.products);
        }),
      );
      return queries;
    }
    const select = () => screen.findByRole('combobox', { name: 'Filter by category' });
    const box = () => screen.getByRole('searchbox', { name: 'Search products' });
    const search = (router: ReturnType<typeof renderApp>['router']) => router.state.location.search;
    const go = async (router: ReturnType<typeof renderApp>['router'], delta: number) => {
      await act(async () => {
        await router.navigate(delta);
      });
    };

    it('opens with the filters from the URL', async () => {
      const queries = recordQueries();
      const { queryClient } = renderApp('/?category=2&search=clean');

      const category = await select();
      await screen.findByRole('option', { name: 'Books' });
      expect(category).toHaveValue('2');
      expect(box()).toHaveValue('clean');
      await screen.findByRole('heading', { name: 'Wireless Mouse' });
      expect(queries).toEqual(['?category=2&search=clean']);
      expect(queryClient.getQueryData(['products', { categoryId: 2, search: 'clean' }])).toBeDefined();
    });

    it('writes filters to the URL: typing replaces, category and clear push', async () => {
      recordQueries();
      const { router } = renderApp('/');
      const user = userEvent.setup();
      await user.selectOptions(await select(), await screen.findByRole('option', { name: 'Books' }));
      await waitFor(() => { expect(search(router)).toBe('?category=2'); });

      await user.type(box(), 'cle');
      expect(box()).toHaveValue('cle');
      await waitFor(() => { expect(search(router)).toBe('?category=2&search=cle'); });
      await user.type(box(), 'an');
      await waitFor(() => { expect(search(router)).toBe('?category=2&search=clean'); });

      await go(router, -1);
      await waitFor(() => { expect(search(router)).toBe(''); });
      expect(await select()).toHaveValue('');
      expect(box()).toHaveValue('');
      await go(router, 1);
      await waitFor(() => { expect(search(router)).toBe('?category=2&search=clean'); });
      expect(await select()).toHaveValue('2');
      expect(box()).toHaveValue('clean');

      await user.clear(box());
      await waitFor(() => { expect(search(router)).toBe('?category=2'); });
      await user.selectOptions(await select(), 'All categories');
      await waitFor(() => { expect(search(router)).toBe(''); });
    });

    it('keeps what is typed, including a trailing space, and the focus', async () => {
      recordQueries();
      const { router } = renderApp('/');
      const user = userEvent.setup();
      await screen.findByRole('heading', { name: 'Wireless Mouse' });
      await user.type(box(), 'usb ');
      await waitFor(() => { expect(search(router)).toBe('?search=usb'); });
      expect(box()).toHaveValue('usb ');
      expect(box()).toHaveFocus();

      await user.type(box(), 'c');
      expect(box()).toHaveValue('usb c');
      await waitFor(() => { expect(search(router)).toBe('?search=usb+c'); });
    });

    it.each(['abc', '0', '-1', '1.5', '99999999999999999999'])('ignores the category %s', async (category) => {
      const queries = recordQueries();
      renderApp(`/?category=${category}`);
      await screen.findByRole('heading', { name: 'Wireless Mouse' });
      expect(queries).toEqual(['']);
    });

    it('limits and trims the search', async () => {
      const queries = recordQueries();
      renderApp(`/?search=${'a'.repeat(101)}`);
      await screen.findByRole('heading', { name: 'Wireless Mouse' });
      expect(queries).toEqual([`?search=${'a'.repeat(100)}`]);
      expect(box()).toHaveValue('a'.repeat(100));
    });

    it('ignores a search of spaces only', async () => {
      const queries = recordQueries();
      renderApp('/?search=%20%20');
      await screen.findByRole('heading', { name: 'Wireless Mouse' });
      expect(queries).toEqual(['']);
    });

    it('clears both filters from the empty state', async () => {
      recordQueries(true);
      const { router } = renderApp('/?category=2&search=zzz');
      await userEvent.click(await screen.findByRole('button', { name: 'Clear filters' }));

      await waitFor(() => { expect(search(router)).toBe(''); });
      expect(await select()).toHaveValue('');
      expect(box()).toHaveValue('');
      expect(await screen.findByRole('heading', { name: 'Wireless Mouse' })).toBeInTheDocument();
    });

    it('shows loading, not an empty catalog, while the unfiltered list loads after clearing', async () => {
      let release: () => void = () => undefined;
      const gate = new Promise<void>((resolve) => {
        release = resolve;
      });
      server.use(
        http.get(api('/products'), async ({ request }) => {
          if (new URL(request.url).search === '') {
            await gate;
            return HttpResponse.json(fixtures.products);
          }
          return HttpResponse.json({ products: [], next_cursor: null });
        }),
      );
      renderApp('/?category=2&search=zzz');
      await userEvent.click(await screen.findByRole('button', { name: 'Clear filters' }));

      expect(await screen.findByRole('status', { name: 'Loading products…' })).toBeInTheDocument();
      expect(screen.queryByText('No products are available right now.')).not.toBeInTheDocument();
      release();
      expect(await screen.findByRole('heading', { name: 'Wireless Mouse' })).toBeInTheDocument();
    });

    it('keeps pending text when the category changes', async () => {
      const queries = recordQueries();
      const { router } = renderApp('/');
      const user = userEvent.setup();
      await screen.findByRole('heading', { name: 'Wireless Mouse' });
      await user.type(box(), 'clean');
      await user.selectOptions(await select(), await screen.findByRole('option', { name: 'Books' }));

      await waitFor(() => { expect(search(router)).toBe('?category=2&search=clean'); });
      await waitFor(() => { expect(queries.at(-1)).toBe('?category=2&search=clean'); });
      await new Promise((resolve) => setTimeout(resolve, 400));
      expect(search(router)).toBe('?category=2&search=clean');
      expect(queries.at(-1)).toBe('?category=2&search=clean');

      await go(router, -1);
      await waitFor(() => { expect(search(router)).toBe(''); });
      expect(box()).toHaveValue('');
    });

    it('drops an unapplied draft when going back to its entry', async () => {
      recordQueries();
      const { router } = renderApp('/?category=2');
      const user = userEvent.setup();
      await screen.findByRole('heading', { name: 'Wireless Mouse' });
      await user.type(box(), 'clean');
      await user.click(screen.getByRole('link', { name: 'Marketplace home' }));
      await go(router, -1);
      await waitFor(() => { expect(search(router)).toBe('?category=2'); });
      expect(box()).toHaveValue('');
    });

    it('drops a pending search when leaving the page', async () => {
      recordQueries();
      const { router } = renderApp('/?category=2');
      const user = userEvent.setup();
      await screen.findByRole('heading', { name: 'Wireless Mouse' });
      await user.type(box(), 'clean');
      await user.click(screen.getByRole('link', { name: 'Marketplace home' }));
      await new Promise((resolve) => setTimeout(resolve, 400));
      expect(search(router)).toBe('');
      expect(box()).toHaveValue('');

      await user.type(box(), 'clean');
      await user.click(screen.getByRole('link', { name: /Review cart/ }));
      await new Promise((resolve) => setTimeout(resolve, 400));
      expect(router.state.location.pathname).toBe('/review');
      expect(search(router)).toBe('');
    });
  });

  it('loads the next page only when asked, and keeps the first', async () => {
    const [first, second] = fixtures.products.products;
    const cursors: (string | null)[] = [];
    server.use(
      http.get(api('/products'), ({ request }) => {
        const cursor = new URL(request.url).searchParams.get('cursor');
        cursors.push(cursor);
        return HttpResponse.json(cursor === null ? { products: [first], next_cursor: 1 } : { products: [second], next_cursor: null });
      }),
    );
    renderApp('/');
    await userEvent.click(await screen.findByRole('button', { name: 'Show more products' }));

    expect(await screen.findByRole('heading', { name: 'USB-C Cable' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Wireless Mouse' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Show more products' })).not.toBeInTheDocument();
    expect(cursors).toEqual([null, '1']);
  });
});
