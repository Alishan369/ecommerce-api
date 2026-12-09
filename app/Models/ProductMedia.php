<?php

namespace App\Models;

use App\Support\StoredImage;
use Illuminate\Database\Eloquent\Model;

/** One extra photo or video in a product's gallery (the cover stays in products.image). */
class ProductMedia extends Model
{
    public const TYPES = ['image', 'video'];

    /** Gallery items per product, cover not included. */
    public const MAX_PER_PRODUCT = 12;

    protected $table = 'product_media';

    protected $fillable = ['product_id', 'type', 'path', 'sort_order'];

    protected $casts = ['sort_order' => 'integer'];

    protected static function booted(): void
    {
        static::deleted(fn (ProductMedia $media) => StoredImage::delete($media->path));
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function getUrlAttribute(): ?string
    {
        return StoredImage::url($this->path);
    }
}
