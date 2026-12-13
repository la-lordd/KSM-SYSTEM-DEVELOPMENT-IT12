<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\User;
use App\Support\RoleAccess;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            [
                'username' => 'admin',
                'position' => 'Admin',
                'role' => RoleAccess::OWNER,
                'email' => env('KSM_ADMIN_EMAIL'),
                'password' => env('KSM_ADMIN_PASSWORD'),
            ],
            [
                'username' => 'manager',
                'position' => 'Manager',
                'role' => RoleAccess::STORE_MANAGER,
                'email' => env('KSM_MANAGER_EMAIL'),
                'password' => env('KSM_MANAGER_PASSWORD'),
            ],
            [
                'username' => 'cashier',
                'position' => 'Cashier',
                'role' => RoleAccess::CASHIER,
                'email' => env('KSM_CASHIER_EMAIL'),
                'password' => env('KSM_CASHIER_PASSWORD', env('KSM_STAFF_PASSWORD')),
            ],
            [
                'username' => 'inventory',
                'position' => 'Inventory Clerk',
                'role' => RoleAccess::INVENTORY_CLERK,
                'email' => env('KSM_INVENTORY_EMAIL'),
                'password' => env('KSM_INVENTORY_PASSWORD'),
            ],
        ];

        foreach ($accounts as &$account) {
            $account['email'] = $account['email'] ?: Employee::where('position', $account['position'])->value('email');
            $existingEmployee = $account['email']
                ? Employee::where('email', $account['email'])->first()
                : null;
            $hasExistingAccount = $existingEmployee
                && User::where('emp_id', $existingEmployee->emp_id)->exists();

            if (! $account['password'] && ! $hasExistingAccount) {
                throw new RuntimeException(
                    "Set a password for the new {$account['role']} account using the matching KSM_*_PASSWORD variable."
                );
            }
        }
        unset($account);

        $emails = array_column($accounts, 'email');
        if (
            count(array_filter($emails, fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))) !== 4
            || count(array_unique($emails)) !== 4
            || count(array_filter($accounts, fn ($account) => $account['password'] && strlen((string) $account['password']) < 8)) !== 0
        ) {
            throw new RuntimeException(
                'Set four distinct valid account emails and passwords of at least 8 characters '
                    .'using KSM_ADMIN, KSM_MANAGER, KSM_CASHIER, and KSM_INVENTORY variables.'
            );
        }

        DB::transaction(function () use ($accounts) {
            foreach ($accounts as $account) {
                $this->createAccount($account);
            }
        });
    }

    private function createAccount(array $account): void
    {
        $employee = Employee::firstOrCreate(
            ['email' => $account['email']],
            [
                'fname' => ucfirst($account['username']),
                'lname' => 'Account',
                'birthdate' => '1990-01-01',
                'contact_number' => '0000000000',
                'city' => 'N/A',
                'province' => 'N/A',
                'position' => $account['position'],
                'salary' => 0,
                'status' => 'Active',
            ]
        );

        $employee->update([
            'position' => $account['position'],
            'status' => 'Active',
        ]);

        $user = User::firstOrNew(['emp_id' => $employee->emp_id]);
        $user->username = $account['username'];
        if ($account['password']) {
            $user->password = $account['password'];
        }
        $user->role = $account['role'];
        $user->cus_id = null;
        $user->save();
    }
}
