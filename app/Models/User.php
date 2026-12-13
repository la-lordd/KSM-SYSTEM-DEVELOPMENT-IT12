<?php

namespace App\Models;

use App\Models\Order;
use App\Support\RoleAccess;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'users';
    protected $primaryKey = 'user_id';

    protected $fillable = [
        'username',
        'password',
        'role',
        'cus_id',
        'emp_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'cus_id', 'cus_id');
    }

    public function hasRole($role)
    {
        return $this->role === $role;
    }

    public function canAccessAdminRoute(string $routeName): bool
    {
        return $this->role === RoleAccess::OWNER
            || ($this->employee?->status === 'Active' && RoleAccess::canAccessRoute($this, $routeName));
    }

    public function canAccessOrder(Order $order): bool
    {
        return RoleAccess::canAccessOrder($this, $order);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'emp_id', 'emp_id');
    }

}

