<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuoteCartRequest;
use App\Http\Resources\QuoteResource;
use App\Services\PricingService;

final class CartQuoteController extends Controller
{
    public function __construct(private readonly PricingService $pricing) {}

    public function store(QuoteCartRequest $request): QuoteResource
    {
        return new QuoteResource($this->pricing->quote($request->toCart()));
    }
}
