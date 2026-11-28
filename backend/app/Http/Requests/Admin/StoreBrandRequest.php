<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreBrandRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:brands,slug'],
            'logo_path' => ['nullable', 'string', 'max:255'],
            // The controller reads this with $request->file('logo') and writes it into
            // public/brands, which is served directly and tracked in git, so without a rule
            // here any type or size was accepted onto a web-served path. Square artwork
            // around 512px renders best in the brand tiles, and WebP keeps it smallest.
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The brand name is required.',
            'slug.unique' => 'This brand slug is already in use.',
            'logo.image' => 'The logo must be an image.',
            'logo.mimes' => 'The logo must be a JPG, PNG or WebP file.',
            'logo.max' => 'The logo must be 2 MB or smaller.',
        ];
    }
}
