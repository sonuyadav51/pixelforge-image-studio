<?php

namespace App\Http\Controllers\Admin;

use App\Billing\SpendReport;
use App\Http\Controllers\Controller;
use App\Http\Resources\GenerationResource;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeError;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __invoke(Request $request, SpendReport $report, PixelforgeClient $pixelforge): Response
    {
        $validated = $request->validate(['days' => ['nullable', 'integer', 'in:7,30,90']]);
        $days = (int) ($validated['days'] ?? 30);

        $to = CarbonImmutable::now('UTC')->startOfDay();
        $from = $to->subDays($days - 1);

        $perDay = $report->perDay($from, $to);
        $money = fn (array $row) => [
            ...$row,
            'charged' => GenerationResource::money($row['charged']),
            'provider_cost' => GenerationResource::money($row['provider_cost']),
            'profit' => GenerationResource::money($row['profit']),
        ];

        return Inertia::render('admin/Report', [
            'days' => $days,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'perDay' => array_reverse(array_map($money, $perDay)),
            'perUser' => array_map($money, $report->perUser($from, $to)),
            'totals' => $money([
                'generations' => array_sum(array_column($perDay, 'generations')),
                'charged' => array_sum(array_column($perDay, 'charged')),
                'provider_cost' => array_sum(array_column($perDay, 'provider_cost')),
                'profit' => array_sum(array_column($perDay, 'profit')),
            ]),
            // Slower (one API call), so the page shows first and this loads after.
            'reconciliation' => Inertia::defer(function () use ($report, $pixelforge, $from, $to) {
                try {
                    $rows = $report->reconcile($from, $to, $pixelforge->usage($from->toDateString(), $to->toDateString()));
                } catch (PixelforgeError $error) {
                    return ['error' => 'Could not load GET /v1/usage from Pixelforge ('.$error->errorCode.').', 'rows' => []];
                }

                return [
                    'error' => null,
                    'rows' => array_reverse(array_map(fn (array $row) => [
                        ...$row,
                        'our_cost' => GenerationResource::money($row['our_cost']),
                        'their_cost' => GenerationResource::money($row['their_cost']),
                    ], $rows)),
                ];
            }),
        ]);
    }
}
