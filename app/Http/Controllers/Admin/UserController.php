<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        $users = User::query()->orderByDesc('user_id')->get();
        $adminCount = $users->where('role', 'admin')->count();
        $staffCount = $users->where('role', 'staff')->count();
        return view('admin.users.index', compact('users', 'adminCount', 'staffCount'));
    }

    public function store(Request $request, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100', 'unique:user,username'],
            'email' => ['required', 'email', 'max:150', 'unique:user,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'in:admin,staff'],
        ]);

        $created = User::query()->create([
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password_hash' => Hash::make($validated['password']),
            'role' => $validated['role'],
        ]);

        $audit->log('user.created', 'user', $created->user_id, ['username' => $created->username, 'role' => $created->role], $request);
        return redirect()->route('admin.users.index')->with('status', 'User account created.');
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100', 'unique:user,username,' . $user->user_id . ',user_id'],
            'email' => ['required', 'email', 'max:150', 'unique:user,email,' . $user->user_id . ',user_id'],
            'role' => ['required', 'in:admin,staff'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        if ($user->role === 'admin' && $validated['role'] !== 'admin' && User::query()->where('role', 'admin')->count() <= 1) {
            return back()->withErrors(['role' => 'Cannot demote the last remaining administrator.']);
        }

        $data = [
            'username' => $validated['username'],
            'email' => $validated['email'],
            'role' => $validated['role'],
        ];
        if (!empty($validated['password'])) {
            $data['password_hash'] = Hash::make($validated['password']);
        }

        $user->update($data);
        $audit->log('user.updated', 'user', $user->user_id, ['role' => $user->role, 'password_reset' => !empty($validated['password'])], $request);
        return redirect()->route('admin.users.index')->with('status', 'User account updated.');
    }

    public function destroy(Request $request, User $user, AuditService $audit): RedirectResponse
    {
        $current = Auth::guard('web')->user();
        if ($user->user_id === $current->user_id) {
            return back()->withErrors(['user' => 'You cannot delete your own account while signed in.']);
        }
        if ($user->role === 'admin' && User::query()->where('role', 'admin')->count() <= 1) {
            return back()->withErrors(['user' => 'Cannot delete the last remaining administrator account.']);
        }

        $uid = $user->user_id;
        $uname = $user->username;
        $user->delete();
        $audit->log('user.deleted', 'user', $uid, ['username' => $uname], $request);
        return redirect()->route('admin.users.index')->with('status', 'User account deleted.');
    }
}
