<?php

namespace App\Http\Requests\Vendor;

use App\Enums\VendorStaffRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adds an existing account to the caller's store.
 *
 * Staff are invited by email rather than registered here, so the only inputs
 * are the address to look up and the working role to hand out.
 */
class StoreVendorStaffRequest extends FormRequest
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
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'role' => ['required', 'string', Rule::in(VendorStaffRole::assignableValues())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'The staff member’s email is required.',
            'email.email' => 'Enter a valid email address.',
            'role.in' => 'Only a manager or a stock keeper can be added to the store.',
        ];
    }

    public function email(): string
    {
        return $this->string('email')->trim()->lower()->value();
    }

    public function role(): VendorStaffRole
    {
        return VendorStaffRole::from($this->string('role')->value());
    }
}
