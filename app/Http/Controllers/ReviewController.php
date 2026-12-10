<?php

namespace App\Http\Controllers;

use App\Http\Requests\Review\StoreReviewRequest;
use App\Http\Resources\AdminReviewResource;
use App\Http\Resources\ReviewResource;
use App\Models\Product;
use App\Models\Review;
use App\Repositories\Interfaces\ReviewRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Product ratings and reviews.
 *   GET    /v1/products/{slug}/reviews            public list + average + star breakdown
 *   GET    /v1/products/{slug}/reviews/mine       the signed-in customer's own review (or null)
 *   POST   /v1/products/{slug}/reviews            create or update own review {rating 1–5, title?, comment?}
 *   DELETE /v1/products/{slug}/reviews            delete own review
 *   GET    /v1/admin/reviews, DELETE /v1/admin/reviews/{id}   moderation
 */
class ReviewController extends Controller
{
    public function __construct(
        private readonly ReviewRepositoryInterface $reviews
    ) {}

    public function index(Request $request, Product $product)
    {
        abort_unless($product->is_active, 404);

        $filters = $request->validate([
            'rating' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'sort' => ['sometimes', 'nullable', 'in:latest,highest,lowest'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        return ReviewResource::collection($this->reviews->forProduct($product, $filters))
            ->additional(['summary' => [
                'average' => (float) $product->rating_avg,
                'count' => (int) $product->rating_count,
                'breakdown' => $this->reviews->breakdown($product),
            ]]);
    }

    public function mine(Request $request, Product $product): JsonResponse
    {
        $review = $this->reviews->findForUser($product, $request->user()->id)?->load('user:id,name');

        return response()->json(['data' => $review ? new ReviewResource($review) : null]);
    }

    public function store(StoreReviewRequest $request, Product $product)
    {
        abort_unless($product->is_active, 404);

        $existed = (bool) $this->reviews->findForUser($product, $request->user()->id);
        $review = $this->reviews->upsert($product, $request->user()->id, $request->validated());

        return (new ReviewResource($review))
            ->additional(['product_rating' => $this->rating($product)])
            ->response()
            ->setStatusCode($existed ? 200 : 201);
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        $review = $this->reviews->findForUser($product, $request->user()->id);
        abort_unless($review, 404);

        $this->reviews->delete($review);

        return response()->json([
            'status' => 'success',
            'message' => 'Review deleted.',
            'product_rating' => $this->rating($product),
        ]);
    }

    public function adminIndex(Request $request)
    {
        $filters = $request->validate([
            'rating' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'max_rating' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'verified' => ['sometimes', 'boolean'],
            'product_id' => ['sometimes', 'integer'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        return AdminReviewResource::collection($this->reviews->adminList($filters))
            ->additional(['summary' => [
                'total' => Review::count(),
                'average' => round((float) Review::avg('rating'), 2),
                'verified' => Review::where('verified_purchase', true)->count(),
                'low' => Review::where('rating', '<=', 2)->count(),
            ]]);
    }

    public function adminDestroy(Review $review): JsonResponse
    {
        $this->reviews->delete($review);

        return response()->json(['status' => 'success', 'message' => 'Review deleted.']);
    }

    private function rating(Product $product): array
    {
        $product->refresh();

        return ['average' => (float) $product->rating_avg, 'count' => (int) $product->rating_count];
    }
}
