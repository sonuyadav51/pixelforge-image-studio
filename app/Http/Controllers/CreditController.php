<?php

namespace App\Http\Controllers;

use App\Billing\Ledger;
use App\Enums\LedgerType;
use App\Support\Nanodollars;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

        $ledger->addCredit($request->user(), $dollars * Nanodollars::PER_DOLLAR, LedgerType::Purchase, "Bought \${$dollars} of credit (demo, no payment)");

        Inertia::flash('toast', ['type' => 'success', 'message' => "Added \${$dollars}.00 of credit."]);

        return back();
    }
}
