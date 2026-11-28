<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Stock / price edit for one inventory row, posted from the admin Inventory screen.
 *
 * Mirrors the vendor API's optimistic-lock and price rules so the shared
 * VendorCatalogService::updateStock() keeps enforcing them for panel users too.
 */
class UpdateAdminInventoryRequest extends FormRequest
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
            'lock_version' => ['required', 'integer', 'min:0'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'quantity' => ['nullable', 'integer', 'min:0'],
            'is_available' => ['nullable', 'boolean'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'price.min' => 'The price cannot be negative.',
            'quantity.min' => 'The stock quantity cannot be negative.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'lock_version' => (int) $this->validated()['lock_version'],
            'price' => $this->validated()['price'] ?? null,
            'sale_price' => $this->has('sale_price') && $this->input('sale_price') !== ''
                ? $this->validated()['sale_price']
                : null,
            'quantity' => $this->validated()['quantity'] ?? null,
            'lead_time_days' => $this->validated()['lead_time_days'] ?? null,
            'is_available' => $this->boolean('is_available'),
        ];
    }
}
