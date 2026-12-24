<?php

namespace App\Support\Authorization;

/**
 * Single source of truth for roles, permissions and the default role → permission matrix.
 * Add new permissions here when a feature task needs them, then re-run RolesAndPermissionsSeeder.
 */
final class PermissionCatalog
{
    public const SUPER_ADMIN = 'super_admin';

    public const OWNER = 'owner';

    public const MANAGER = 'manager';

    public const CASHIER = 'cashier';

    public const WAREHOUSE = 'warehouse';

    /** @var array<string, string> name => label */
    public const ROLES = [
        self::SUPER_ADMIN => 'Super Admin',
        self::OWNER => 'Owner',
        self::MANAGER => 'Manager',
        self::CASHIER => 'Cashier',
        self::WAREHOUSE => 'Warehouse',
    ];

    /** @var array<string, string> name => label */
    public const PERMISSIONS = [
        'admin.access' => 'Access the admin panel',
        'users.view' => 'View users',
        'users.manage' => 'Create, update and delete users of the company',
        'stores.view' => 'View stores',
        'stores.update' => 'Update stores',
        'stores.access_all' => 'Access every store of the company',
        'products.view' => 'View products',
        'products.create' => 'Create products',
        'products.update' => 'Update products',
        'products.delete' => 'Delete products',
        'orders.view' => 'View orders',
        'orders.create' => 'Create orders',
        'orders.cancel' => 'Cancel orders',
        'orders.refund' => 'Refund orders',
        'orders.discount_override' => 'Give discounts above the cashier limit / approve them',
        'orders.review' => 'Review flagged offline sales',
        'inventory.view' => 'View inventory',
        'inventory.adjust' => 'Adjust inventory',
        'reports.view' => 'View reports',
        'customers.view' => 'View customers',
        'customers.create' => 'Create customers (also at the till)',
        'customers.update' => 'Update customers',
        'customers.delete' => 'Delete customers',
        'suppliers.view' => 'View suppliers',
        'suppliers.manage' => 'Create, update and delete suppliers',
        'purchases.view' => 'View purchase orders and goods receipts',
        'purchases.create' => 'Create, edit and place purchase orders',
        'purchases.receive' => 'Receive goods against purchase orders',
        'purchases.cancel' => 'Cancel or close purchase orders',
        'purchases.return' => 'Return received goods to the supplier',
        'payables.view' => 'View what is owed to suppliers',
        'payables.pay' => 'Record payments to suppliers',
        'audit.view' => 'View the audit log',
        'delivery.manage' => 'Manage delivery areas and fees of the web shop',
        'cash.manage' => 'Open and close the cash drawer, pay cash in and out',
        'cash.view' => 'View the cash shifts of the store, including other people\'s',
    ];

    /**
     * Super Admin is not listed: it bypasses every check via Gate::before.
     *
     * @return array<string, list<string>>
     */
    public static function matrix(): array
    {
        $all = array_keys(self::PERMISSIONS);

        return [
            self::SUPER_ADMIN => [],
            self::OWNER => $all,
            self::MANAGER => [
                'admin.access', 'users.view',
                'stores.view',
                'products.view', 'products.create', 'products.update', 'products.delete',
                'orders.view', 'orders.create', 'orders.cancel', 'orders.refund', 'orders.discount_override', 'orders.review',
                'inventory.view', 'inventory.adjust',
                'reports.view',
                'customers.view', 'customers.create', 'customers.update', 'customers.delete',
                'suppliers.view', 'suppliers.manage',
                'purchases.view', 'purchases.create', 'purchases.receive', 'purchases.cancel', 'purchases.return',
                'payables.view', 'payables.pay',
                'cash.manage', 'cash.view',
                'delivery.manage',
            ],
            self::CASHIER => [
                'stores.view',
                'products.view',
                'orders.view', 'orders.create',
                'inventory.view',
                'customers.view', 'customers.create',
                'cash.manage',
            ],
            self::WAREHOUSE => [
                'stores.view',
                'products.view',
                'inventory.view', 'inventory.adjust',
                'suppliers.view',
                'purchases.view', 'purchases.receive',
            ],
        ];
    }
}
