<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListOrdersRequest;
use App\Http\Requests\ShowOrderRequest;
use App\Http\Resources\OrderHistoryResource;
use App\Http\Resources\OrderResource;
use App\Services\OrderReadService;

final class OrderController extends Controller
{
    public function __construct(private readonly OrderReadService $orders) {}

    public function show(ShowOrderRequest $request, string $order): OrderResource
    {
        return new OrderResource($this->orders->find($order, $request->customerId()));
    }

    public function index(ListOrdersRequest $request): OrderHistoryResource
    {
        return new OrderHistoryResource($this->orders->history($request->customerId(), $request->cursor()));
    }
}
