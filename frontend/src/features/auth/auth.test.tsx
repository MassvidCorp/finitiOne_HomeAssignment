import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';
import { goldenCart, renderApp } from '../../test/render';
import { api, asGuest, errorEnvelope, fixtures, server } from '../../test/server';
import { safeNext } from './RequireAuth';

describe('signing in', () => {
  it('offers a guest sign-in and sign-up in the header', async () => {
    server.use(asGuest);
    renderApp('/');

    expect(await screen.findByRole('link', { name: 'Sign in' })).toHaveAttribute('href', '/login');
    expect(screen.getByRole('link', { name: 'Create account' })).toHaveAttribute('href', '/register');
  });

  it('shows the signed-in customer and their tier', async () => {
    renderApp('/');

    expect(await screen.findByRole('button', { name: /Dana Levi/ })).toHaveTextContent('Gold');
    expect(screen.getByRole('link', { name: 'My orders' })).toBeInTheDocument();
  });

  it('sends a guest from a private page to sign in, then back to it', async () => {
    let signedIn = false;
    server.use(
      http.get(api('/auth/me'), () => HttpResponse.json(signedIn ? fixtures.me : { customer: null })),
      http.post(api('/auth/login'), async ({ request }) => {
        expect(await request.json()).toEqual({ email: 'dana@example.com', password: 'password' });
        signedIn = true;
        return HttpResponse.json(fixtures.me);
      }),
    );
    const { router } = renderApp('/account/orders');

    await waitFor(() => {
      expect(router.state.location.pathname).toBe('/login');
    });
    expect(router.state.location.search).toBe('?next=%2Faccount%2Forders');

    const user = userEvent.setup();
    await user.type(await screen.findByLabelText('Email'), 'dana@example.com');
    await user.type(screen.getByLabelText('Password'), 'password');
    await user.click(screen.getByRole('button', { name: 'Sign in' }));

    expect(await screen.findByRole('heading', { name: 'My orders' })).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/account/orders');
  });

  it('shows the server message for wrong credentials', async () => {
    server.use(
      asGuest,
      http.post(api('/auth/login'), () => HttpResponse.json(errorEnvelope('INVALID_CREDENTIALS', 'The email or password is incorrect.'), { status: 422 })),
    );
    renderApp('/login');

    const user = userEvent.setup();
    await user.type(await screen.findByLabelText('Email'), 'dana@example.com');
    await user.type(screen.getByLabelText('Password'), 'nope');
    await user.click(screen.getByRole('button', { name: 'Sign in' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('The email or password is incorrect.');
  });

  it('puts registration errors under their fields', async () => {
    server.use(
      asGuest,
      http.post(api('/auth/register'), () =>
        HttpResponse.json(errorEnvelope('VALIDATION_FAILED', 'The request is invalid.', { fields: { password: ['The password field must be at least 8 characters.'] } }), { status: 422 }),
      ),
    );
    renderApp('/register');

    const user = userEvent.setup();
    await user.type(await screen.findByLabelText('Full name'), 'Avi');
    await user.type(screen.getByLabelText('Email'), 'avi@example.com');
    await user.type(screen.getByLabelText('Password'), 'short');
    await user.type(screen.getByLabelText('Confirm password'), 'short');
    await user.click(screen.getByRole('button', { name: 'Create account' }));

    expect(await screen.findByText('The password field must be at least 8 characters.')).toBeInTheDocument();
    expect(screen.getByLabelText('Password')).toHaveAttribute('aria-invalid', 'true');
  });

  it('lets a guest review a priced cart but asks them to sign in to order', async () => {
    server.use(asGuest);
    renderApp('/review', goldenCart);

    expect(await screen.findByRole('link', { name: 'Sign in to place your order' })).toHaveAttribute('href', '/login?next=%2Freview');
    expect(screen.queryByRole('button', { name: 'Place order' })).not.toBeInTheDocument();
  });

  it('signing out from a private page lands on the catalog, not the sign-in page', async () => {
    let signedIn = true;
    server.use(
      http.get(api('/auth/me'), () => HttpResponse.json(signedIn ? fixtures.me : { customer: null })),
      http.post(api('/auth/logout'), () => {
        signedIn = false;
        return new HttpResponse(null, { status: 204 });
      }),
    );
    const { router } = renderApp('/account/orders');

    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: /Dana Levi/ }));
    await user.click(screen.getByRole('menuitem', { name: 'Sign out' }));

    expect(await screen.findByRole('link', { name: 'Sign in' })).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/');
  });

  it('never redirects outside the app after signing in', () => {
    expect(safeNext('/account/orders')).toBe('/account/orders');
    expect(safeNext('//evil.example')).toBe('/');
    expect(safeNext('https://evil.example')).toBe('/');
    expect(safeNext(null)).toBe('/');
  });
});
