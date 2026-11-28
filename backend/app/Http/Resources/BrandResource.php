<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BrandResource extends JsonResource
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
            // Resolved here rather than left as a raw column value because the column holds
            // two shapes: a root-relative demo path (/brands/x.webp) and a public-disk upload
            // path (brands/x.png). Stays null when unset so the storefront can show its
            // placeholder glyph - product_image_url() falls back to the favicon instead.
            'logo' => $this->logo_path ? product_image_url($this->logo_path) : null,
        ];
    }
}
