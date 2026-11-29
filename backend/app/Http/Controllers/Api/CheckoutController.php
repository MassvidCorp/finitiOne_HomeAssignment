<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlaceOrderRequest;
use App\Http\Resources\OrderResource;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;

final class CheckoutController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function store(PlaceOrderRequest $request): JsonResponse
    {
        $placed = $this->orders->place(
            $request->toCart(),
            $request->expectedTotalAgorot(),
            $request->idempotencyKey(),
        );

        return (new OrderResource($placed->order))
            ->response()
            ->setStatusCode($placed->created ? 201 : 200);
    }
}
