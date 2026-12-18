<?php

namespace Tests\Feature;

use App\Support\RoleAccess;
use Database\Seeders\OwnerAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerAccountSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_account_is_seeded_idempotently_and_can_log_in_by_email(): void
    {
        $values = [
            'KSM_ADMIN_EMAIL' => 'owner@example.test',
            'KSM_ADMIN_PASSWORD' => 'secure-owner-password',
        ];
        $original = [];

        foreach ($values as $key => $value) {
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
            $this->seed(OwnerAccountSeeder::class);
            $this->seed(OwnerAccountSeeder::class);

            $this->assertDatabaseCount('employees', 1);
            $this->assertDatabaseCount('users', 1);
            $this->assertDatabaseHas('users', [
                'username' => 'admin',
                'role' => RoleAccess::OWNER,
            ]);

            $this->post(route('login'), [
                'email' => 'owner@example.test',
                'password' => 'secure-owner-password',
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
