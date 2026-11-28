<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BrandController extends Controller
{
    /**
     * Depth guard so a malformed parent chain cannot loop forever.
     */
    private const MAX_CATEGORY_DEPTH = 10;

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['category' => ['nullable', 'string', 'max:255']]);

        $query = Brand::query()->where('is_active', true)->orderBy('name');

        // When a category is given, keep only brands that actually sell a
        // published product in that category or any of its descendants.
        if ($request->filled('category')) {
            $treeIds = $this->categoryTreeIds($request->string('category')->value());

            $query
                ->whereHas('products', fn(Builder $products) => $products
                    ->published()
                    ->whereIn('category_id', $treeIds))
                ->when($treeIds === [], fn(Builder $brands) => $brands->whereRaw('1 = 0'));
        } else {
            $query->whereHas('products', fn(Builder $products) => $products->published());
        }

        return BrandResource::collection($query->get());
    }

    /**
     * Resolve a category slug to the ids of itself and every descendant.
     *
     * @return list<int>
     */
    private function categoryTreeIds(string $slug): array
    {
        $rootId = Category::query()->where('slug', $slug)->value('id');

        if ($rootId === null) {
            return [];
        }

        $ids = [$rootId];

        for ($depth = 0, $frontier = [$rootId]; $frontier !== [] && $depth < self::MAX_CATEGORY_DEPTH; $depth++) {
            $frontier = Category::query()
                ->whereIn('parent_id', $frontier)
                ->whereNotIn('id', $ids)
                ->pluck('id')
                ->all();

            $ids = array_merge($ids, $frontier);
        }

        return array_values($ids);
    }
}
