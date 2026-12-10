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
        $search = trim((string) ($filters['search'] ?? ''));
        $like = '%'.addcslashes($search, '%_\\').'%';

        return Review::query()
            ->with(['user:id,name,email', 'product' => fn ($q) => $q->select('id', 'name', 'slug', 'image', 'fragrance_family', 'concentration', 'size_ml')])
            ->when($filters['rating'] ?? null, fn (Builder $q, $rating) => $q->where('rating', (int) $rating))
            ->when($filters['max_rating'] ?? null, fn (Builder $q, $max) => $q->where('rating', '<=', (int) $max))
            ->when(isset($filters['verified']), fn (Builder $q) => $q->where('verified_purchase', (bool) $filters['verified']))
            ->when($filters['product_id'] ?? null, fn (Builder $q, $id) => $q->where('product_id', (int) $id))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('title', 'like', $like)
                ->orWhere('comment', 'like', $like)
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))
                ->orWhereHas('product', fn (Builder $p) => $p->withTrashed()->where('name', 'like', $like))))
            ->latest()
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();
    }
}
