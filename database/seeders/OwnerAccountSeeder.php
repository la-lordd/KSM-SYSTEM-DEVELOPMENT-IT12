<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\User;
use App\Support\RoleAccess;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OwnerAccountSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('KSM_ADMIN_EMAIL');
        $password = env('KSM_ADMIN_PASSWORD');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string) $password) < 8) {
            throw new RuntimeException(
                'Set KSM_ADMIN_EMAIL to a valid email and KSM_ADMIN_PASSWORD to at least 8 characters.'
            );
        }

        DB::transaction(function () use ($email, $password): void {
            $employee = Employee::firstOrCreate(
                ['email' => $email],
                [
                    'fname' => 'System',
                    'lname' => 'Owner',
                    'birthdate' => '1990-01-01',
                    'contact_number' => '0000000000',
                    'city' => 'N/A',
                    'province' => 'N/A',
                    'position' => 'Admin',
                    'salary' => 0,
                    'status' => 'Active',
                ]
            );

            $employee->update([
                'position' => 'Admin',
                'status' => 'Active',
            ]);

            $user = User::firstOrNew(['emp_id' => $employee->emp_id]);
            $user->username = 'admin';
            $user->password = $password;
            $user->role = RoleAccess::OWNER;
            $user->cus_id = null;
            $user->save();
        });
    }
}
