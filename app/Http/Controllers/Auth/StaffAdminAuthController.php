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
    private const DUMMY_BCRYPT_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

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

        $username = trim($validated['username']);
        $key = 'staff-login:' . strtolower($username) . '|' . $request->ip();
        $acctKey = 'staff-login-acct:' . strtolower($username);
        $ipTripped = RateLimiter::tooManyAttempts($key, 5);
        $acctTripped = RateLimiter::tooManyAttempts($acctKey, 15);
        if ($ipTripped || $acctTripped) {
            $waitSec = max(
                $ipTripped ? RateLimiter::availableIn($key) : 0,
                $acctTripped ? RateLimiter::availableIn($acctKey) : 0
            );
            $mins = max(1, (int)ceil($waitSec / 60));
            return back()
                ->withInput(['username' => $username, 'role' => $validated['role']])
                ->with('auth_error_kind', 'throttle')
                ->withErrors(['username' => "Too many failed login attempts. Try again in {$mins} minute(s)."]);
        }

        $user = User::query()
            ->where('username', $username)
            ->where('role', $validated['role'])
            ->first();

        $passwordMatches = $user
            ? Hash::check($validated['password'], $user->password_hash)
            : Hash::check($validated['password'], self::DUMMY_BCRYPT_HASH) && false;

        if (!$user || !$passwordMatches) {
            RateLimiter::hit($key, 600);
            RateLimiter::hit($acctKey, 900);
            return back()
                ->withInput(['username' => $username, 'role' => $validated['role']])
                ->with('auth_error_kind', 'credentials')
                ->withErrors(['username' => 'Invalid username, password, or selected role.']);
        }

        RateLimiter::clear($key);
        RateLimiter::clear($acctKey);
        // Clear any leftover student session on shared campus PCs before logging official in
        if (Auth::guard('student')->check()) {
            Auth::guard('student')->logout();
        }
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
