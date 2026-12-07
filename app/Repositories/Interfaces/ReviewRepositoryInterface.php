<?php

namespace App\Repositories\Interfaces;

use App\Models\Product;
use App\Models\Review;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ReviewRepositoryInterface
{
    public function forProduct(Product $product, array $filters = []): LengthAwarePaginator;

    /** Count of reviews per star (5 → 1) for the rating breakdown bars. */
    public function breakdown(Product $product): array;

    public function findForUser(Product $product, int $userId): ?Review;

    /** Creates the customer's review of the product, or replaces their earlier one. */
    public function upsert(Product $product, int $userId, array $data): Review;

    public function delete(Review $review): void;

    public function adminList(array $filters = []): LengthAwarePaginator;
}
