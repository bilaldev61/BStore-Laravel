<?php

namespace App\Http\Requests\Vendor;

use App\Enums\VendorStaffRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Moves a staff member between the working roles an owner may hand out.
 */
class UpdateVendorStaffRequest extends FormRequest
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
            'role' => ['required', 'string', Rule::in(VendorStaffRole::assignableValues())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.in' => 'Only a manager or a stock keeper role can be assigned.',
        ];
    }

    public function role(): VendorStaffRole
    {
        return VendorStaffRole::from($this->string('role')->value());
    }
}
