<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $fillable = ['product_id', 'user_id', 'rating', 'title', 'comment', 'verified_purchase'];

    protected $casts = [
        'rating' => 'integer',
        'verified_purchase' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Keep the product's average and count in step with its reviews.
        static::saved(fn (Review $review) => $review->product?->refreshRating());
        static::deleted(fn (Review $review) => $review->product?->refreshRating());
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
