<?php

namespace App\Repositories;

use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Repositories\Interfaces\ReviewRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ReviewRepository implements ReviewRepositoryInterface
{
    private const PER_PAGE = 10;

    public function forProduct(Product $product, array $filters = []): LengthAwarePaginator
    {
        $query = $product->reviews()
            ->with('user:id,name')
            ->when($filters['rating'] ?? null, fn ($q, $rating) => $q->where('rating', (int) $rating));

        match ($filters['sort'] ?? 'latest') {
            'highest' => $query->orderByDesc('rating'),
            'lowest' => $query->orderBy('rating'),
            default => null,
        };

        return $query->latest()
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? self::PER_PAGE))
            ->withQueryString();
    }

    public function breakdown(Product $product): array
    {
        $counts = $product->reviews()
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $breakdown = [];
        foreach ([5, 4, 3, 2, 1] as $star) {
            $breakdown[(string) $star] = (int) ($counts[$star] ?? 0);
        }

        return $breakdown;
    }

    public function findForUser(Product $product, int $userId): ?Review
    {
        return $product->reviews()->where('user_id', $userId)->first();
    }

    public function upsert(Product $product, int $userId, array $data): Review
    {
        $verified = Order::query()
            ->where('user_id', $userId)
            ->where('status', 'delivered')
            ->whereHas('items', fn (Builder $q) => $q->where('product_id', $product->id))
            ->exists();

        $review = Review::updateOrCreate(
            ['product_id' => $product->id, 'user_id' => $userId],
            [
                'rating' => $data['rating'],
                'title' => $data['title'] ?? null,
                'comment' => $data['comment'] ?? null,
                'verified_purchase' => $verified,
            ],
        );

        return $review->load('user:id,name');
    }

    public function delete(Review $review): void
    {
        $review->delete();
    }

    public function adminList(array $filters = []): LengthAwarePaginator
    {
        return Review::query()
            ->with(['user:id,name', 'product:id,name,slug'])
            ->when($filters['rating'] ?? null, fn (Builder $q, $rating) => $q->where('rating', (int) $rating))
            ->latest()
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();
    }
}
