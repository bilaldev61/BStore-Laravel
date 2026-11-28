<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBrandRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('brands', 'slug')->ignore($this->route('brand'))],
            'logo_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            // Same constraints as creation; an empty file input submits null and passes.
            'logo' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.unique' => 'This brand slug is already in use.',
            'logo.image' => 'The logo must be an image.',
            'logo.mimes' => 'The logo must be a JPG, PNG or WebP file.',
            'logo.max' => 'The logo must be 2 MB or smaller.',
        ];
    }
}
