<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'status' => $this->status?->value,
            'is_active' => $this->is_active,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'price_from' => $this->when(
                array_key_exists('price_from', $this->resource->getAttributes()),
                fn() => $this->price_from === null ? null : (float) $this->price_from,
            ),
            'brand' => $this->whenLoaded('brand', fn() => $this->brand === null ? null : [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
            ]),
            'category' => $this->whenLoaded('category', fn() => $this->category === null ? null : [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ]),
            'images' => $this->whenLoaded('images', fn() => $this->images->map(fn($image) => [
                'id' => $image->id,
                // Resolved rather than passed through: the column holds a committed
                // /products/x.webp path, a public-disk upload path and, for rows written
                // before the media change, a full URL. The storefront renders this value
                // straight into an <img src> from its own origin, so it needs the URL.
                'path' => product_image_url($image->path),
                'alt' => $image->alt,
                'sort_order' => $image->sort_order,
                'is_primary' => $image->is_primary,
                'variant_id' => $image->variant_id,
            ])->values()->all()),
            'variants' => $this->whenLoaded(
                'variants',
                fn() => ProductVariantResource::collection($this->variants),
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
