<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductMediaRequest;
use App\Http\Resources\ProductMediaResource;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Support\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * A product's gallery — extra photos and videos after the cover image.
 *   GET    /v1/admin/products/{id}/media              list
 *   POST   /v1/admin/products/{id}/media              add files[] (photos are compressed to WebP, videos kept as uploaded)
 *   PUT    /v1/admin/products/{id}/media/order        {ids: [...]} new order
 *   DELETE /v1/admin/products/{id}/media/{media}      remove one (and its file)
 */
class ProductMediaController extends Controller
{
    public function index(Product $product)
    {
        return ProductMediaResource::collection($product->media()->get());
    }

    public function store(StoreProductMediaRequest $request, Product $product)
    {
        $next = (int) $product->media()->max('sort_order') + 1;

        foreach ($request->file('files') as $file) {
            $isVideo = in_array($file->getMimeType(), StoreProductMediaRequest::VIDEO_MIMES, true);

            $product->media()->create([
                'type' => $isVideo ? 'video' : 'image',
                'path' => $isVideo ? $file->store('products/media', 'public') : ImageOptimizer::store($file, 'products/media', 1600),
                'sort_order' => $next++,
            ]);
        }

        return ProductMediaResource::collection($product->media()->get())->response()->setStatusCode(201);
    }

    public function reorder(Request $request, Product $product)
    {
        $ids = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', Rule::exists('product_media', 'id')->where('product_id', $product->id)],
        ])['ids'];

        DB::transaction(function () use ($ids, $product) {
            foreach (array_values($ids) as $position => $id) {
                $product->media()->whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        return ProductMediaResource::collection($product->media()->get());
    }

    public function destroy(Product $product, ProductMedia $media)
    {
        abort_unless($media->product_id === $product->id, 404);
        $media->delete();

        return ProductMediaResource::collection($product->media()->get());
    }
}
