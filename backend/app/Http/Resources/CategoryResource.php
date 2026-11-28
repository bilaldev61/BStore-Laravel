<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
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
            // Resolved like BrandResource: the column can hold a committed /categories/x.webp
            // path, a bare public-disk path or an absolute URL from an earlier upload. Stays
            // null when unset so the storefront falls back to its own tile artwork instead of
            // requesting the favicon that product_image_url() would substitute.
            'image' => $this->image ? product_image_url($this->image) : null,
            'depth' => $this->depth,
            'sort_order' => $this->sort_order,
            'parent_id' => $this->parent_id,
            'parent' => $this->whenLoaded('parent', fn() => $this->parent === null ? null : [
                'id' => $this->parent->id,
                'name' => $this->parent->name,
                'slug' => $this->parent->slug,
            ]),
            'children' => $this->whenLoaded(
                'childrenRecursive',
                fn() => self::collection($this->childrenRecursive),
            ),
        ];
    }
}
