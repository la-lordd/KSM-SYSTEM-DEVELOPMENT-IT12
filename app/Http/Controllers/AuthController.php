<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use App\Support\RoleAccess;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required'
        ]);

        $employee = Employee::where('email', $credentials['email'])->first();

        if ($employee) {
            $user = User::where('emp_id', $employee->emp_id)->first();

            if (
                $user
                && $employee->status === 'Active'
                && RoleAccess::fromEmployeePosition($employee->position) === $user->role
                && Hash::check($credentials['password'], $user->password)
            ) {
                Auth::login($user);
                $request->session()->regenerate();

                return redirect()->intended(route('admin.dashboard'));
            }
        }

        return back()->withErrors([
            'email' => 'Invalid credentials',
        ])->withInput($request->only('email'));
    }

    public function logout()
    {
        Auth::logout();
        return redirect('/login');
    }
    
}