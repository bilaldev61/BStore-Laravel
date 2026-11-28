<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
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
        $category = $this->route('category');

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('categories', 'slug')->ignore($category)],
            'parent_id' => [
                'bail',
                'sometimes',
                'nullable',
                'integer',
                'exists:categories,id',
                // A category cannot be filed under itself.
                Rule::notIn([$category?->id]),
                function (string $attribute, mixed $value, \Closure $fail) use ($category) {
                    $visited = [$category?->id];
                    $parentId = $value;

                    while ($parentId !== null) {
                        if (in_array((int) $parentId, $visited, true)) {
                            $fail('A parent category cannot be one of its own sub-categories.');

                            return;
                        }

                        $visited[] = (int) $parentId;
                        $parentId = Category::query()->whereKey($parentId)->value('parent_id');
                    }
                },
            ],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'max:4096'],
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.unique' => 'This category slug is already in use.',
            'parent_id.exists' => 'The selected parent category was not found.',
            'parent_id.not_in' => 'A category cannot be its own parent.',
            'image.image' => 'The category image must be a file (jpg, png, webp…).',
            'image.max' => 'The category image must be 4 MB or smaller.',
        ];
    }
}
