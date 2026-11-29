<?php

namespace App\Http\Controllers;

use App\Services\BallotService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReceiptVerificationController extends Controller
{
    public function show(Request $request, BallotService $ballotService): View
    {
        $code = trim((string)$request->query('code', ''));
        $result = $code !== '' ? $ballotService->verifyReceipt($code) : null;
        $searched = $code !== '';

        return view('verify-receipt', compact('code', 'result', 'searched'));
    }

    public function check(Request $request, BallotService $ballotService): View
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'min:8', 'max:20'],
        ]);

        $code = strtoupper(trim($validated['code']));
        $result = $ballotService->verifyReceipt($code);
        $searched = true;

        return view('verify-receipt', compact('code', 'result', 'searched'));
    }
}
