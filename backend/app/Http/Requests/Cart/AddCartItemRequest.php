<?php

namespace App\Http\Requests\Cart;

use Illuminate\Foundation\Http\FormRequest;

class AddCartItemRequest extends FormRequest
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
            'vendor_inventory_id' => ['required', 'integer', 'exists:vendor_inventories,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'vendor_inventory_id.required' => 'Select a product before adding it to the cart.',
            'vendor_inventory_id.exists' => 'This product is no longer available.',
            'quantity.min' => 'The quantity must be at least 1.',
            'quantity.max' => 'The maximum orderable quantity is 100.',
        ];
    }

    public function quantity(): int
    {
        return (int) ($this->input('quantity') ?? 1);
    }
}
