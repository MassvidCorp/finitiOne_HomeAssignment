<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListProductsRequest;
use App\Http\Resources\ProductPageResource;
use App\Services\CatalogService;

final class ProductController extends Controller
{
    public function __construct(private readonly CatalogService $catalog) {}

    public function index(ListProductsRequest $request): ProductPageResource
    {
        return new ProductPageResource($this->catalog->page($request->categoryId(), $request->search(), $request->cursor()));
    }
}
