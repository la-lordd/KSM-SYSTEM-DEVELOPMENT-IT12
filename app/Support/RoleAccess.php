<?php

namespace App\Support;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Str;

final class RoleAccess
{
    public const OWNER = 'Owner';

    public const STORE_MANAGER = 'Store Manager';

    public const CASHIER = 'Cashier/Sales Clerk';

    public const INVENTORY_CLERK = 'Inventory Clerk';

    public static function fromEmployeePosition(string $position): ?string
    {
        return match ($position) {
            'Admin' => self::OWNER,
            'Manager' => self::STORE_MANAGER,
            'Cashier' => self::CASHIER,
            'Inventory Clerk' => self::INVENTORY_CLERK,
            default => null,
        };
    }

    public static function canAccessRoute(User $user, string $routeName): bool
    {
        if ($user->role === self::OWNER) {
            return true;
        }

        if ($user->role === self::STORE_MANAGER) {
            return (
                Str::is('admin.*', $routeName)
                && ! Str::is('admin.employees.*', $routeName)
                && ! Str::is('admin.audit-logs.*', $routeName)
            )
                || $routeName === 'payments.verify-gcash';
        }

        $allowedRoutes = match ($user->role) {
            self::CASHIER => [
                'admin.dashboard',
                'admin.products.index',
                'admin.products.show',
                'admin.orders.index',
                'admin.orders.create',
                'admin.orders.store',
                'admin.orders.show',
                'admin.orders.receipt',
                'admin.orders.calculate',
                'admin.orders.update-status',
                'admin.orders.add-payment',
                'admin.customers.create',
                'admin.customers.store',
                'admin.payments.create_from_order',
                'admin.payments.store',
                'payments.verify-gcash',
            ],
            self::INVENTORY_CLERK => [
                'admin.dashboard',
                'admin.products.index',
                'admin.products.show',
                'admin.inventories.index',
                'admin.inventories.create',
                'admin.inventories.store',
                'admin.inventories.show',
                'admin.inventories.low_stock_alerts',
                'admin.inventories.export',
                'admin.inventories.stock_history',
                'admin.suppliers.index',
                'admin.suppliers.show',
                'admin.purchase-orders.index',
                'admin.purchase-orders.show',
                'admin.purchase-orders.receive',
                'admin.dashboard.notifications.mark-read',
            ],
            default => [],
        };

        return in_array($routeName, $allowedRoutes, true);
    }

    public static function canAccessOrder(User $user, Order $order): bool
    {
        return in_array($user->role, [self::OWNER, self::STORE_MANAGER], true)
            || ($user->role === self::CASHIER && (int) $order->created_by === (int) $user->getKey());
    }
}
