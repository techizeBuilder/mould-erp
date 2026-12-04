<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The employee attendance app: an employee is signed in (mobile + PIN) when the session holds their id.
 * Kept apart from ERP user logins, which they don't have.
 */
class EnsureStaffSignedIn
{
    public const SESSION_KEY = 'staff_employee_id';

    public function handle(Request $request, Closure $next): Response
    {
        $employee = ($id = $request->session()->get(self::SESSION_KEY)) ? Employee::find($id) : null;

        // Signed out, or the PIN was removed / the employee left since signing in.
        if (! $employee || ! $employee->hasPin() || $employee->status !== 'active') {
            $request->session()->forget(self::SESSION_KEY);
            $request->session()->put('staff.intended', $request->fullUrl());

            return redirect()->route('staff.login');
        }

        $request->attributes->set('staff', $employee);

        return $next($request);
    }
}
