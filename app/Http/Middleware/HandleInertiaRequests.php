<?php

namespace App\Http\Middleware;

use App\Billing\Ledger;
use App\Http\Controllers\CreditController;
use App\Support\Nanodollars;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            // Balances read in cents (exact value on hover); reserved = holds of images still in progress.
            'balance' => fn () => $request->user() ? Nanodollars::toMoney(app(Ledger::class)->balance($request->user()), 2) : null,
            'reserved' => fn () => $request->user() ? Nanodollars::toMoney(app(Ledger::class)->reserved($request->user())) : null,
            'creditPacks' => CreditController::PACKS,
            'mailFrom' => config('mail.from.address'),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
