<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Services\OfferService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ProductController extends Controller
{
    public function __construct(private readonly OfferService $offers) {}

    public function index(): AnonymousResourceCollection
    {
        return ProductResource::collection($this->offers->catalog());
    }
}
