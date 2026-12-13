<?php

use App\Support\RoleAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->change();
        });

        $users = DB::table('users')
            ->leftJoin('employees', 'users.emp_id', '=', 'employees.emp_id')
            ->select('users.user_id', 'users.role', 'employees.position')
            ->get();

        foreach ($users as $user) {
            $role = match ($user->role) {
                'Admin' => RoleAccess::OWNER,
                'Employee' => RoleAccess::fromEmployeePosition((string) $user->position),
                default => null,
            };

            if ($role === null) {
                DB::table('users')->where('user_id', $user->user_id)->delete();
                continue;
            }

            DB::table('users')->where('user_id', $user->user_id)->update(['role' => $role]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', [
                RoleAccess::OWNER,
                RoleAccess::STORE_MANAGER,
                RoleAccess::CASHIER,
                RoleAccess::INVENTORY_CLERK,
            ])->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->change();
        });

        DB::table('users')->where('role', RoleAccess::OWNER)->update(['role' => 'Admin']);
        DB::table('users')->whereIn('role', [
            RoleAccess::STORE_MANAGER,
            RoleAccess::CASHIER,
            RoleAccess::INVENTORY_CLERK,
        ])->update(['role' => 'Employee']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['Customer', 'Admin', 'Employee'])->change();
        });
    }
};
