<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Position;
use Illuminate\View\View;

class PositionController extends Controller
{
    public function index(): View
    {
        $positions = Position::query()
            ->with(['candidates.student', 'candidates.party', 'candidates.election'])
            ->orderBy('sort_order')
            ->orderBy('position_name')
            ->get();

        return view('admin.positions.index', compact('positions'));
    }
}
