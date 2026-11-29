import { focusManager } from '@tanstack/react-query';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { goldenCart, renderApp } from '../test/render';
import { fixtures, server } from '../test/server';
import { ApiError } from './client';
import { shouldRetry } from './queryClient';

let calls: string[] = [];

beforeEach(() => {
  calls = [];
  server.events.on('request:start', ({ request }) => {
    calls.push(`${request.method} ${new URL(request.url).pathname}`);
  });
});

afterEach(() => {
  server.events.removeAllListeners();
  focusManager.setFocused(undefined);
});

const settle = () => new Promise((resolve) => setTimeout(resolve, 500));

describe('unnecessary API calls', () => {
  it('prices the cart once from the catalog to the review page', async () => {
    renderApp('/', goldenCart);
    await userEvent.click(await screen.findByRole('link', { name: /^Review order/ }));
    await screen.findByRole('heading', { name: 'Review your order' });
    await settle();

    expect(calls.filter((call) => call === 'POST /api/cart/quote')).toHaveLength(1);
  });

  it('never refetches an order whose vendors are all notified', async () => {
    renderApp(`/orders/${fixtures.notifiedOrder.id}`);
    await screen.findByRole('heading', { name: 'Order placed' });
    focusManager.setFocused(false);
    focusManager.setFocused(true);
    await settle();

    expect(calls.filter((call) => call.startsWith('GET /api/orders/'))).toHaveLength(1);
  });

  it('retries a server error twice and a client error never', () => {
    const error = (status: number) => new ApiError(status, 'VALIDATION_FAILED', '', {}, null);

    expect([0, 1, 2].map((failures) => shouldRetry(failures, error(503)))).toEqual([true, true, false]);
    expect(shouldRetry(0, error(429))).toBe(false);
  });
});
