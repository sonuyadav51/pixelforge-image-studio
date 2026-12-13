<?php

namespace App\Http\Controllers;

use App\Billing\Ledger;
use App\Enums\LedgerType;
use App\Support\Nanodollars;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Fake "Buy credits": adds credit without a payment, for the demo.
 */
class CreditController extends Controller
{
    public const PACKS = [5, 10, 25];

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $dollars = (int) $request->validate(['dollars' => ['required', 'integer', Rule::in(self::PACKS)]])['dollars'];

        $max = (int) config('pixelforge.max_balance_dollars');
        if ($ledger->balance($request->user()) + $dollars * Nanodollars::PER_DOLLAR > $max * Nanodollars::PER_DOLLAR) {
            throw ValidationException::withMessages(['dollars' => "This demo keeps balances at \${$max} or less. Use some credit first."]);
        }

        $ledger->addCredit($request->user(), $dollars * Nanodollars::PER_DOLLAR, LedgerType::Purchase, "Bought \${$dollars} of credit (demo, no payment)");

        Inertia::flash('toast', ['type' => 'success', 'message' => "Added \${$dollars}.00 of credit."]);

        return back();
    }
}
