<?php

namespace App\Http\Requests\Admin;

use App\Enums\ProductStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Full "add a product" form for the Blade admin panel.
 *
 * The panel posts one flat set of fields, so this request folds them into the
 * header + single-variant shape VendorCatalogService::create() expects. Price and
 * stock live on the variant's inventory row, which the service writes atomically.
 */
class StoreAdminProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['required', Rule::enum(ProductStatus::class)],
            'sku' => ['nullable', 'string', 'max:64', 'unique:product_variants,sku'],
            'barcode' => ['nullable', 'string', 'max:64', 'unique:product_variants,barcode'],
            'weight_grams' => ['nullable', 'integer', 'min:0'],
            'price' => ['required', 'numeric', 'min:0'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'lte:price'],
            'quantity' => ['nullable', 'integer', 'min:0'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_available' => ['nullable', 'boolean'],
            'images' => ['nullable', 'array', 'max:12'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category_id.required' => 'Please select a category.',
            'name.required' => 'The product name is required.',
            'price.required' => 'A price is required.',
            'sale_price.lte' => 'The sale price cannot be higher than the regular price.',
            'sku.unique' => 'This product code is already in use.',
            'images.*.image' => 'Each product image must be an image file.',
            'images.*.max' => 'Each product image must be 4 MB or smaller.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validated();

        return [
            'category_id' => $data['category_id'],
            'brand_id' => $data['brand_id'] ?? null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'status' => ProductStatus::from($data['status']),
            'is_active' => ProductStatus::from($data['status']) === ProductStatus::Approved,
            'variants' => [[
                'sku' => $data['sku'] ?? null,
                'barcode' => $data['barcode'] ?? null,
                'weight_grams' => $data['weight_grams'] ?? null,
                'price' => $data['price'],
                'sale_price' => $data['sale_price'] ?? null,
                'quantity' => $data['quantity'] ?? 0,
                'lead_time_days' => $data['lead_time_days'] ?? 0,
                'is_available' => $this->boolean('is_available'),
            ]],
        ];
    }
}
