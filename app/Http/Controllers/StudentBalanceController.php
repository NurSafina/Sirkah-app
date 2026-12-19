<?php

namespace App\Http\Controllers;

use App\Models\Student;
use Illuminate\Http\Request;

class StudentBalanceController extends Controller
{
    public function index()
    {
        return view('student-balance.index');
    }

    public function check(Request $request)
    {
        $validated = $request->validate([
            'card_token' => ['required', 'string', 'max:255'],
        ], [
            'card_token.required' => 'Silakan scan barcode kartu santri terlebih dahulu.',
        ]);

        $student = Student::where('card_token', trim($validated['card_token']))->first();

        if (! $student || $student->status !== 'active' || $student->card_status !== 'active') {
            return back()
                ->withInput()
                ->withErrors(['card_token' => 'Kartu santri tidak ditemukan atau sedang tidak aktif.']);
        }

        $dailyLimit = (float) config('services.sirkah.daily_spending_limit', 10000);
        $spentToday = (float) $student->transactions()
            ->whereDate('created_at', today())
            ->where('status', 'completed')
            ->sum('total');

        $recentTransactions = $student->transactions()
            ->where('status', 'completed')
            ->latest()
            ->limit(5)
            ->get(['transaction_code', 'total', 'created_at']);

        return view('student-balance.index', [
            'student' => $student,
            'spentToday' => $spentToday,
            'dailyLimit' => $dailyLimit,
            'remainingToday' => max(0, $dailyLimit - $spentToday),
            'recentTransactions' => $recentTransactions,
        ]);
    }
}
