<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** A review for moderation: the customer's full name and email, and the product with its image. */
class AdminReviewResource extends ReviewResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'customer' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ] : null),
            'product' => $this->whenLoaded('product', fn () => $this->product ? [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'slug' => $this->product->slug,
                'image_url' => $this->product->image_url,
                'fragrance_family' => $this->product->fragrance_family,
                'concentration' => $this->product->concentration,
                'size_ml' => $this->product->size_ml,
            ] : null),
        ];
    }
}
