<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AccountPasswordController extends Controller
{
    public function showStudent(): View
    {
        return view('account.password', [
            'layout' => 'layouts.student',
            'actionRoute' => route('student.password.update'),
            'backRoute' => route('student.dashboard'),
            'roleLabel' => 'Student Account',
        ]);
    }

    public function updateStudent(Request $request, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);

        $student = Auth::guard('student')->user();
        if (!Hash::check($validated['current_password'], $student->password_hash)) {
            return back()->withErrors(['current_password' => 'Your current password is incorrect.']);
        }

        $student->update(['password_hash' => Hash::make($validated['password'])]);
        $request->session()->regenerate();
        $audit->log('student.password_changed', 'student', $student->student_id, [], $request);

        return redirect()->route('student.password.edit')->with('status', 'Your password has been updated securely.');
    }

    public function showOfficial(): View
    {
        return view('account.password', [
            'layout' => 'layouts.admin',
            'actionRoute' => route('admin.password.update'),
            'backRoute' => route('admin.dashboard'),
            'roleLabel' => 'Election Official Account',
        ]);
    }

    public function updateOfficial(Request $request, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);

        $user = Auth::guard('web')->user();
        if (!Hash::check($validated['current_password'], $user->password_hash)) {
            return back()->withErrors(['current_password' => 'Your current password is incorrect.']);
        }

        $user->update(['password_hash' => Hash::make($validated['password'])]);
        $request->session()->regenerate();
        $audit->log('user.password_changed', 'user', $user->user_id, [], $request);

        return redirect()->route('admin.password.edit')->with('status', 'Your password has been updated securely.');
    }
}
