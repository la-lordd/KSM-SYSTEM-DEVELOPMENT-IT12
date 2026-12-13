<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        if (!Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();
        $routeName = $request->route()?->getName();

        if (! $routeName || ! $user->canAccessAdminRoute($routeName)) {
            if ($user->canAccessAdminRoute('admin.dashboard')) {
                return redirect()->route('admin.dashboard')
                    ->with('error', 'You are not authorized to access that feature.');
            }

            abort(403);
        }

        return $next($request);
    }
}
