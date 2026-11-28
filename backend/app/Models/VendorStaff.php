<?php

namespace App\Models;

use App\Enums\VendorStaffRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person allowed to work on somebody's store.
 *
 * The owner has a row here too, so `can()` never has to branch between
 * "is this the owner" and "is this staff".
 */
#[Fillable(['vendor_id', 'user_id', 'role', 'invited_by_user_id'])]
class VendorStaff extends Model
{
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => VendorStaffRole::class,
        ];
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The owner who added this member, when it was not the backfilled owner row.
     *
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }

    public function isOwner(): bool
    {
        return $this->role === VendorStaffRole::Owner;
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->role->permissions(), true);
    }
}
