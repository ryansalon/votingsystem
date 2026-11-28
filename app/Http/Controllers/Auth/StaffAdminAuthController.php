<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class StaffAdminAuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('admin.dashboard');
        }
        return view('auth.staff-login');
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string'],
            'role' => ['required', 'in:admin,staff'],
        ]);

        $key = 'staff-login:' . strtolower($validated['username']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $mins = max(1, (int)ceil(RateLimiter::availableIn($key) / 60));
            return back()
                ->withInput($request->only('username', 'role'))
                ->withErrors(['username' => "Too many failed login attempts. Try again in {$mins} minute(s)."]);
        }

        $user = User::query()
            ->where('username', $validated['username'])
            ->where('role', $validated['role'])
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password_hash)) {
            RateLimiter::hit($key, 600);
            return back()
                ->withInput($request->only('username', 'role'))
                ->withErrors(['username' => 'Invalid username, password, or selected role.']);
        }

        RateLimiter::clear($key);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('admin.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('staff.login')->with('status', 'You have been signed out.');
    }
}
