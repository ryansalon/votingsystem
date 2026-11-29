<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PartyController extends Controller
{
    public function index(): View
    {
        $parties = Party::query()->withCount('candidates')->orderBy('party_name')->get();
        return view('admin.parties.index', compact('parties'));
    }

    public function store(Request $request, ApprovalService $approvalService): RedirectResponse
    {
        $validated = $request->validate([
            'party_name' => ['required', 'string', 'min:2', 'max:150', 'unique:party,party_name'],
            'acronym' => ['required', 'string', 'min:2', 'max:20', 'unique:party,acronym'],
            'platform_text' => ['required', 'string', 'min:5'],
        ]);
        $validated['acronym'] = strtoupper(trim($validated['acronym']));

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('create', 'party', null, $validated, $user->user_id);
            return redirect()->route('admin.parties.index')->with('status', 'Party creation request submitted for administrator approval.');
        }

        Party::query()->create($validated);
        return redirect()->route('admin.parties.index')->with('status', 'Party added successfully.');
    }

    public function edit(Party $party): View
    {
        return view('admin.parties.edit', compact('party'));
    }

    public function update(Request $request, Party $party, ApprovalService $approvalService): RedirectResponse
    {
        $validated = $request->validate([
            'party_name' => ['required', 'string', 'min:2', 'max:150', 'unique:party,party_name,' . $party->party_id . ',party_id'],
            'acronym' => ['required', 'string', 'min:2', 'max:20', 'unique:party,acronym,' . $party->party_id . ',party_id'],
            'platform_text' => ['required', 'string', 'min:5'],
        ]);
        $validated['acronym'] = strtoupper(trim($validated['acronym']));

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('update', 'party', $party->party_id, $validated, $user->user_id);
            return redirect()->route('admin.parties.index')->with('status', 'Party update request submitted for administrator approval.');
        }

        $party->update($validated);
        return redirect()->route('admin.parties.index')->with('status', 'Party updated successfully.');
    }

    public function destroy(Party $party, ApprovalService $approvalService): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('delete', 'party', $party->party_id, ['party_name' => $party->party_name], $user->user_id);
            return redirect()->route('admin.parties.index')->with('status', 'Party deletion request submitted for administrator approval.');
        }

        $party->delete();
        return redirect()->route('admin.parties.index')->with('status', 'Party deleted.');
    }
}
