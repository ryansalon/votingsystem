<?php

namespace App\Http\Controllers;

use App\Models\Election;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        $now = now();
        $activeElections = Election::query()
            ->where('status', '!=', 'completed')
            ->where('start_at', '<=', $now)
            ->where('end_at', '>=', $now)
            ->orderBy('end_at')
            ->get();

        $upcomingElection = $activeElections->isEmpty()
            ? Election::query()->where('status', '!=', 'completed')->where('start_at', '>', $now)->orderBy('start_at')->first()
            : null;

        return view('home', compact('activeElections', 'upcomingElection'));
    }

    public function forgotPassword(Request $request): View
    {
        $isStaff = $request->query('role') === 'staff';
        return view('auth.forgot-password', compact('isStaff'));
    }
}
