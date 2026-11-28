<?php

namespace App\Models;

use App\Enums\UserRole;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'phone', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    protected $attributes = ['is_active' => true, 'role' => 'customer'];

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * Operations staff run the store through the admin panel with a reduced scope.
     */
    public function isStaff(): bool
    {
        return $this->role === UserRole::Staff;
    }

    /**
     * Whether the account may sign in to the server-rendered admin panel at all.
     * Super admins and operations staff both get in; the two tiers then branch
     * on isAdmin() for the sections staff must not reach.
     */
    public function hasPanelAccess(): bool
    {
        return $this->role === UserRole::Admin || $this->role === UserRole::Staff;
    }

    /**
     * Get the vendor profiles owned by the user.
     *
     * @return HasMany<Vendor, $this>
     */
    public function vendors(): HasMany
    {
        return $this->hasMany(Vendor::class);
    }

    /**
     * Get the store attached to the account.
     *
     * Vendor access is granted by owning a store row, not by the `role`
     * column, so an admin can sell without giving up the admin role.
     *
     * @return HasOne<Vendor, $this>
     */
    public function store(): HasOne
    {
        return $this->hasOne(Vendor::class);
    }

    /**
     * Store memberships held through delegation rather than ownership.
     *
     * @return HasMany<VendorStaff, $this>
     */
    public function staffMemberships(): HasMany
    {
        return $this->hasMany(VendorStaff::class);
    }

    /**
     * Get the shipping addresses saved by the user.
     *
     * @return HasMany<Address, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /**
     * Get the carts owned by the user.
     *
     * @return HasMany<Cart, $this>
     */
    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    /**
     * Get the orders placed by the user.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Get the reviews written by the user.
     *
     * @return HasMany<ProductReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    /**
     * Get the sub-order status changes performed by the user.
     *
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function orderStatusChanges(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class, 'changed_by_user_id');
    }
}
