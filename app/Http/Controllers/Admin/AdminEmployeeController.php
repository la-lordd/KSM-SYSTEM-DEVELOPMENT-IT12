<?php

namespace App\Http\Controllers\Admin;

use App\Models\Employee;
use App\Models\User;
use App\Http\Controllers\Controller;
use App\Support\RoleAccess;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminEmployeeController extends Controller
{
    public function monitoring(Request $request)
    {
        $salesActivity = DB::table('orders')
            ->select('created_by')
            ->selectRaw('COUNT(*) AS order_count')
            ->selectRaw('SUM(CASE WHEN order_status = ? THEN total_amount ELSE 0 END) AS completed_sales', ['Completed'])
            ->selectRaw('MAX(order_date) AS last_order_at')
            ->groupBy('created_by');

        $employees = Employee::query()
            ->leftJoin('users', 'users.emp_id', '=', 'employees.emp_id')
            ->leftJoinSub($salesActivity, 'sales_activity', function ($join) {
                $join->on('sales_activity.created_by', '=', 'users.user_id');
            })
            ->select([
                'employees.emp_id',
                'employees.fname',
                'employees.mname',
                'employees.lname',
                'employees.position',
                'employees.status',
                'sales_activity.order_count',
                'sales_activity.completed_sales',
                'sales_activity.last_order_at',
            ]);

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $employees->where(function ($query) use ($search) {
                $query->where('employees.fname', 'like', "%{$search}%")
                    ->orWhere('employees.mname', 'like', "%{$search}%")
                    ->orWhere('employees.lname', 'like', "%{$search}%")
                    ->orWhere('employees.position', 'like', "%{$search}%");
            });
        }

        return view('admin.employees.monitoring', [
            'employees' => $employees->orderBy('employees.lname')->paginate(12)->withQueryString(),
        ]);
    }

    /**
     * Display a listing of all employees.
     */
    public function index(Request $request)
    {
        $query = Employee::query();
        
        // Filter by position if specified
        if ($request->has('position') && !empty($request->position)) {
            $query->where('position', $request->position);
        }
        
        // Search functionality
        if ($request->has('search') && !empty($request->search)) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('fname', 'like', "%{$search}%")
                  ->orWhere('mname', 'like', "%{$search}%")
                  ->orWhere('lname', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('contact_number', 'like', "%{$search}%");
            });
        }
        
        $employees = $query->orderBy('lname')->paginate(8);
        
        return view('admin.employees.index', compact('employees'));
    }

    /**
     * Show the form for creating a new employee.
     */
    public function create()
    {
        return view('admin.employees.create');
    }

    /**
     * Store a newly created employee in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'fname' => 'required|string|max:50',
            'mname' => 'nullable|string|max:50',
            'lname' => 'required|string|max:50',
            'gender' => 'nullable|string|in:Male,Female,Other',
            'birthdate' => 'required|date',
            'contact_number' => 'required|string|max:20',
            'email' => 'required|email|unique:employees,email|max:100',
            // Address fields
            'street' => 'required|string|max:100',
            'barangay' => 'required|string|max:100',
            'city' => 'required|string|max:100',
            'province' => 'required|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'country' => 'required|string|max:50',
            'position' => 'required|string|max:100',
            'salary' => 'required|numeric|min:0',
            'password' => [
                Rule::requiredIf(RoleAccess::fromEmployeePosition((string) $request->input('position')) !== null),
                'nullable',
                'min:8',
                'confirmed',
            ],
        ]);
        
        // Add additional fields
        $validated['status'] = 'Active';
        $validated['hired_date'] = now(); // Changed from hire_date to hired_date to match model
        
        DB::beginTransaction();
        try {
            // Create the employee
            $employee = Employee::create($validated);
            
            $role = RoleAccess::fromEmployeePosition($employee->position);
            if ($role !== null) {
                $username = strtolower(explode('@', $employee->email)[0]);
                $baseUsername = $username;
                $suffix = 1;
                while (User::where('username', $username)->exists()) {
                    $username = $baseUsername.$suffix++;
                }

                User::create([
                    'username' => $username,
                    'password' => $validated['password'],
                    'role' => $role,
                    'emp_id' => $employee->emp_id,
                ]);
            }

            AuditLogger::record(
                'staff.created',
                'Employee',
                $employee->emp_id,
                "Employee #{$employee->emp_id} created with position {$employee->position}.",
                ['position' => $employee->position, 'account_role' => $role]
            );
            
            DB::commit();
            return redirect()->route('admin.employees.index')
                ->with('success', 'Employee created successfully with user account.');
        } catch (\Exception $e) {
            DB::rollback();
            return back()->withErrors('Failed to create employee: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * Display the specified employee.
     */
    public function show(Employee $employee)
    {
        return view('admin.employees.show', compact('employee'));
    }

    /**
     * Show the form for editing the specified employee.
     */
    public function edit(Employee $employee)
    {
        return view('admin.employees.edit', compact('employee'));
    }

    /**
     * Update the specified employee in storage.
     */
    public function update(Request $request, Employee $employee)
    {
        $validated = $request->validate([
            'fname' => 'required|string|max:50',
            'mname' => 'nullable|string|max:50',
            'lname' => 'required|string|max:50',
            'gender' => 'nullable|string|in:Male,Female,Other',
            'birthdate' => 'required|date',
            'contact_number' => 'required|string|max:20',
            'email' => ['required', 'email', 'max:100', Rule::unique('employees')->ignore($employee->emp_id, 'emp_id')],
            // Address fields
            'street' => 'required|string|max:100',
            'barangay' => 'required|string|max:100',
            'city' => 'required|string|max:100',
            'province' => 'required|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'country' => 'required|string|max:50',
            'position' => 'required|string|max:100',
            'salary' => 'required|numeric|min:0',
            'status' => 'nullable|in:Active,Inactive',
        ]);
        
        DB::beginTransaction();
        try {
            // If status isn't provided in the form, maintain the current status
            if (!isset($validated['status'])) {
                $validated['status'] = $employee->status ?? 'Active';
            }
            
            $previousPosition = $employee->position;
            $previousStatus = $employee->status;
            $employee->update($validated);
            
            $user = User::where('emp_id', $employee->emp_id)->first();
            $previousRole = $user?->role;
            $role = RoleAccess::fromEmployeePosition($employee->position);
            if ($user && $role === null) {
                $user->delete();
            } elseif ($user && $role !== null) {
                $user->update(['role' => $role]);
            }

            AuditLogger::record(
                'staff.updated',
                'Employee',
                $employee->emp_id,
                "Employee #{$employee->emp_id} updated.",
                [
                    'position_from' => $previousPosition,
                    'position_to' => $employee->position,
                    'status_from' => $previousStatus,
                    'status_to' => $employee->status,
                    'account_role_from' => $previousRole,
                    'account_role_to' => $role,
                ]
            );

            DB::commit();
            return redirect()->route('admin.employees.show', $employee->emp_id)
                ->with('success', 'Employee updated successfully.');
        } catch (\Exception $e) {
            DB::rollback();
            return back()->withErrors('Failed to update employee: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * Remove the specified employee from storage.
     */
    public function destroy(Employee $employee)
    {
        try {
            $employeeId = $employee->emp_id;
            $position = $employee->position;
            $employee->delete();
            AuditLogger::record(
                'staff.deleted',
                'Employee',
                $employeeId,
                "Employee #{$employeeId} ({$position}) deleted."
            );

            return redirect()->route('admin.employees.index')
                ->with('success', 'Employee deleted successfully.');
        } catch (\Exception $e) {
            return back()->withErrors('Failed to delete employee: ' . $e->getMessage());
        }
    }
}