<?php

namespace App\Enums;

/**
 * What a person working on a store is allowed to do.
 *
 * Ownership alone used to unlock the whole Seller Center. A store in the real
 * world has warehouse staff who must restock without touching prices, so the
 * capabilities behind every vendor endpoint are named here and granted per role.
 */
enum VendorStaffRole: string
{
    /** The account that owns the store. */
    case Owner = 'owner';

    /** Runs day to day business: catalogue, stock, orders, reporting. */
    case Manager = 'manager';

    /** Warehouse work: keeps quantities correct, reads the rest. */
    case StockKeeper = 'stock_keeper';

    public const PRODUCTS_VIEW = 'products.view';

    public const PRODUCTS_MANAGE = 'products.manage';

    public const INVENTORY_VIEW = 'inventory.view';

    public const INVENTORY_UPDATE = 'inventory.update';

    public const ORDERS_VIEW = 'orders.view';

    public const ORDERS_FULFIL = 'orders.fulfil';

    public const ANALYTICS_VIEW = 'analytics.view';

    public const STORE_MANAGE = 'store.manage';

    public const STAFF_MANAGE = 'staff.manage';

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => self::allPermissions(),
            self::Manager => [
                self::PRODUCTS_VIEW,
                self::PRODUCTS_MANAGE,
                self::INVENTORY_VIEW,
                self::INVENTORY_UPDATE,
                self::ORDERS_VIEW,
                self::ORDERS_FULFIL,
                self::ANALYTICS_VIEW,
            ],
            self::StockKeeper => [
                self::PRODUCTS_VIEW,
                self::INVENTORY_VIEW,
                self::INVENTORY_UPDATE,
                self::ORDERS_VIEW,
            ],
        };
    }

    /**
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        return [
            self::PRODUCTS_VIEW,
            self::PRODUCTS_MANAGE,
            self::INVENTORY_VIEW,
            self::INVENTORY_UPDATE,
            self::ORDERS_VIEW,
            self::ORDERS_FULFIL,
            self::ANALYTICS_VIEW,
            self::STORE_MANAGE,
            self::STAFF_MANAGE,
        ];
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::StockKeeper => 'Stock keeper',
        };
    }

    /**
     * Roles an owner may hand out. Ownership itself only moves through admin
     * intervention, so a staff member can never promote themselves.
     *
     * @return list<string>
     */
    public static function assignableValues(): array
    {
        return [self::Manager->value, self::StockKeeper->value];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
