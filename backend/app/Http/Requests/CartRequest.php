<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\Cart;
use App\Data\CartLine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

/** Shape-only validation shared by the quote and the order. Existence is a service concern. */
abstract class CartRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:' . config()->integer('marketplace.cart.max_lines')],
            'lines.*' => ['required', 'array'],
            'lines.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:' . config()->integer('marketplace.cart.max_quantity')],
        ];
    }

    public function toCart(): Cart
    {
        /** @var array{lines: non-empty-list<array{product_id: int|string, quantity: int|string}>} $data */
        $data = $this->validated();
        $customerId = Auth::guard('web')->id(); // from the session, never the body: no query

        return new Cart(
            customerId: $customerId === null ? null : (int) $customerId,
            lines: array_map(
                static fn(array $line): CartLine => new CartLine((int) $line['product_id'], (int) $line['quantity']),
                $data['lines'],
            ),
        );
    }
}
