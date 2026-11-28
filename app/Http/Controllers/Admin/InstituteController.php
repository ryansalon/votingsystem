<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Institute;
use Illuminate\View\View;

class InstituteController extends Controller
{
    public function index(): View
    {
        $rows = Institute::query()->orderBy('institute_name')->orderBy('program_name')->get();
        $groups = $rows->groupBy('institute_name');
        return view('admin.institutes.index', compact('groups', 'rows'));
    }
}
