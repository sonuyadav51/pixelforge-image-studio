<?php

namespace App\Billing;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Support\Nanodollars;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What users were charged, what Pixelforge charged us, and the profit: per day and per user.
 *
 * Days are UTC days of completion, because that is how Pixelforge bills in GET /v1/usage.
 * Only succeeded generations cost anything; failed ones have zero cost and are left out.
 */
final class SpendReport
{
    /**
     * @return Collection<int, Generation>
     */
    private function succeeded(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Generation::query()
            ->with('user:id,name,email')
            ->where('status', GenerationStatus::Succeeded)
            ->whereBetween('completed_at', [$from->startOfDay(), $to->endOfDay()])
            ->get(['id', 'user_id', 'completed_at', 'provider_cost', 'charged',
                'input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens']);
    }

    /**
     * One row per day in the range, including days without usage (like /v1/usage).
     *
     * @return list<array{date: string, generations: int, charged: int, provider_cost: int, profit: int}>
     */
    public function perDay(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $byDay = $this->succeeded($from, $to)->groupBy(fn (Generation $g): string => (string) $g->completed_at?->utc()->toDateString());

        $rows = [];
        for ($day = $from->startOfDay(); $day->lte($to); $day = $day->addDay()) {
            $rows[] = $this->totals($day->toDateString(), $byDay->get($day->toDateString(), collect()));
        }

        return $rows;
    }

    /**
     * @return list<array{user: string, email: string, generations: int, charged: int, provider_cost: int, profit: int}>
     */
    public function perUser(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values($this->succeeded($from, $to)
            ->groupBy('user_id')
            ->map(function (Collection $generations) {
                $user = $generations->first()?->user;
                $totals = $this->totals('', $generations);

                return [
                    'user' => (string) $user?->name,
                    'email' => (string) $user?->email,
                    'generations' => $totals['generations'],
                    'charged' => $totals['charged'],
                    'provider_cost' => $totals['provider_cost'],
                    'profit' => $totals['profit'],
                ];
            })
            ->sortByDesc('charged')
            ->values()
            ->all());
    }

    /**
     * Compare our provider cost per day with Pixelforge's GET /v1/usage response.
     *
     * @param  list<array{date: string, generations: int, cost_usd: string}>  $usage  From PixelforgeClient::usage()
     * @return list<array{date: string, our_generations: int, their_generations: int, our_cost: int, their_cost: int, matches: bool, counts_match: bool}>
     */
    public function reconcile(CarbonImmutable $from, CarbonImmutable $to, array $usage): array
    {
        $ours = collect($this->perDay($from, $to))->keyBy('date');

        return array_map(function (array $theirs) use ($ours) {
            $our = $ours->get($theirs['date'], ['generations' => 0, 'provider_cost' => 0]);
            $theirCost = Nanodollars::fromDollars($theirs['cost_usd']);

            return [
                'date' => $theirs['date'],
                'our_generations' => $our['generations'],
                'their_generations' => (int) $theirs['generations'],
                'our_cost' => $our['provider_cost'],
                'their_cost' => $theirCost,
                // Money is what must match. Counts are shown too, but Pixelforge may count differently.
                'matches' => $our['provider_cost'] === $theirCost,
                'counts_match' => $our['generations'] === (int) $theirs['generations'],
            ];
        }, $usage);
    }

    /**
     * @param  Collection<int, Generation>  $generations
     * @return array{date: string, generations: int, charged: int, provider_cost: int, profit: int}
     */
    private function totals(string $date, Collection $generations): array
    {
        $charged = (int) $generations->sum('charged');
        $providerCost = (int) $generations->sum('provider_cost');

        return [
            'date' => $date,
            'generations' => $generations->count(),
            'charged' => $charged,
            'provider_cost' => $providerCost,
            'profit' => $charged - $providerCost,
        ];
    }
}
