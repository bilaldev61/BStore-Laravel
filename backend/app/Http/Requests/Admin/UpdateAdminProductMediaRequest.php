<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Image gallery editor for one product on the admin panel.
 *
 * Posted as its own multipart form from the product edit screen: add new files,
 * tick existing rows for removal, and pick which surviving image is primary. The
 * removal ids are re-scoped to the current product in the controller, so a foreign
 * id can never delete another listing's image.
 */
class UpdateAdminProductMediaRequest extends FormRequest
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
            'images' => ['nullable', 'array', 'max:12'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer', 'exists:product_images,id'],
            'primary_image_id' => ['nullable', 'integer', 'exists:product_images,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'images.*.image' => 'Each product image must be an image file.',
            'images.*.max' => 'Each product image must be 4 MB or smaller.',
        ];
    }

    /**
     * Newly uploaded files, or an empty array when none were attached.
     *
     * @return array<int, \Illuminate\Http\UploadedFile>
     */
    public function uploadedFiles(): array
    {
        return array_values(array_filter((array) $this->file('images', [])));
    }

    /**
     * Ids the operator ticked for removal.
     *
     * @return array<int, int>
     */
    public function removeImageIds(): array
    {
        return array_map('intval', (array) $this->input('remove_images', []));
    }
}
