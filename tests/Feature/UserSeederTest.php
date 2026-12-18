<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RoleAccess;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_role_accounts_are_seeded_with_their_existing_permissions(): void
    {
        $accounts = [
            'KSM_ADMIN_EMAIL' => ['admin@example.test', 'owner-password-123'],
            'KSM_ADMIN_PASSWORD' => ['admin@example.test', 'owner-password-123'],
            'KSM_MANAGER_EMAIL' => ['manager@example.test', 'manager-password-123'],
            'KSM_MANAGER_PASSWORD' => ['manager@example.test', 'manager-password-123'],
            'KSM_CASHIER_EMAIL' => ['cashier@example.test', 'cashier-password-123'],
            'KSM_CASHIER_PASSWORD' => ['cashier@example.test', 'cashier-password-123'],
            'KSM_INVENTORY_EMAIL' => ['inventory@example.test', 'inventory-password-123'],
            'KSM_INVENTORY_PASSWORD' => ['inventory@example.test', 'inventory-password-123'],
        ];
        $original = [];

        foreach ($accounts as $key => [$email, $password]) {
            $value = str_ends_with($key, '_EMAIL') ? $email : $password;
            $original[$key] = [
                'process' => getenv($key),
                'env_exists' => array_key_exists($key, $_ENV),
                'env' => $_ENV[$key] ?? null,
                'server_exists' => array_key_exists($key, $_SERVER),
                'server' => $_SERVER[$key] ?? null,
            ];
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        try {
            $this->seed(UserSeeder::class);
            $this->seed(UserSeeder::class);

            $this->assertDatabaseCount('employees', 4);
            $this->assertDatabaseCount('users', 4);

            $owner = User::where('username', 'admin')->firstOrFail();
            $manager = User::where('username', 'manager')->firstOrFail();
            $cashier = User::where('username', 'cashier')->firstOrFail();
            $inventoryClerk = User::where('username', 'inventory')->firstOrFail();

            $this->assertSame(RoleAccess::OWNER, $owner->role);
            $this->assertSame(RoleAccess::STORE_MANAGER, $manager->role);
            $this->assertSame(RoleAccess::CASHIER, $cashier->role);
            $this->assertSame(RoleAccess::INVENTORY_CLERK, $inventoryClerk->role);

            $this->assertTrue(Hash::check('owner-password-123', $owner->password));
            $this->assertTrue(Hash::check('manager-password-123', $manager->password));
            $this->assertTrue(Hash::check('cashier-password-123', $cashier->password));
            $this->assertTrue(Hash::check('inventory-password-123', $inventoryClerk->password));

            $this->assertTrue(RoleAccess::canAccessRoute($owner, 'admin.employees.index'));
            $this->assertTrue(RoleAccess::canAccessRoute($manager, 'admin.products.index'));
            $this->assertFalse(RoleAccess::canAccessRoute($manager, 'admin.employees.index'));
            $this->assertTrue(RoleAccess::canAccessRoute($cashier, 'admin.orders.index'));
            $this->assertFalse(RoleAccess::canAccessRoute($cashier, 'admin.inventories.index'));
            $this->assertTrue(RoleAccess::canAccessRoute($inventoryClerk, 'admin.inventories.index'));
            $this->assertFalse(RoleAccess::canAccessRoute($inventoryClerk, 'admin.orders.create'));

            $this->post(route('login'), [
                'email' => 'admin@example.test',
                'password' => 'owner-password-123',
            ])->assertRedirect(route('admin.dashboard'));
        } finally {
            foreach ($original as $key => $state) {
                if ($state['process'] === false) {
                    putenv($key);
                } else {
                    putenv("{$key}={$state['process']}");
                }

                if ($state['env_exists']) {
                    $_ENV[$key] = $state['env'];
                } else {
                    unset($_ENV[$key]);
                }

                if ($state['server_exists']) {
                    $_SERVER[$key] = $state['server'];
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }
}
