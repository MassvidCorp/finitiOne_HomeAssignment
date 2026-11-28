import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { renderApp } from '../../test/render';

describe('order done page', () => {
  it('confirms the order and leads back to the catalog', async () => {
    const { router } = renderApp('/orders/01JDZ8R3ABCDEFGHJKMNPQRSTV/done');

    expect(await screen.findByRole('heading', { name: "You're all set" })).toBeInTheDocument();
    expect(screen.getByText('01JDZ8R3ABCDEFGHJKMNPQRSTV')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'View order details' })).toHaveAttribute('href', '/orders/01JDZ8R3ABCDEFGHJKMNPQRSTV');

    await userEvent.setup().click(screen.getByRole('link', { name: 'Back to the catalog' }));
    expect(router.state.location.pathname).toBe('/');
  });
});
