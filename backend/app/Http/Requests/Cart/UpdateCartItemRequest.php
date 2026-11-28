<?php

namespace App\Http\Requests\Cart;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCartItemRequest extends FormRequest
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
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantity.required' => 'The quantity field is required.',
            'quantity.min' => 'Use the remove button to delete this item.',
            'quantity.max' => 'The maximum orderable quantity is 100.',
        ];
    }

    public function quantity(): int
    {
        return (int) $this->input('quantity');
    }
}
