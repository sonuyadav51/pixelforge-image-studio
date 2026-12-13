<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function succeededGeneration(User $user, string $completedAt, int $providerCost, int $charged): Generation
{
    return Generation::factory()->for($user)->queued()->create([
        'status' => GenerationStatus::Succeeded,
        'completed_at' => $completedAt,
        'provider_cost' => $providerCost,
        'charged' => $charged,
    ]);
}

function fakeUsage(string $date, int $generations, string $cost): void
{
    Http::fake(['https://pixelforge.promptedit.dev/v1/usage*' => Http::response([
        'object' => 'usage',
        'data' => [['date' => $date, 'generations' => $generations, 'input_text_tokens' => 0, 'input_image_tokens' => 0, 'output_tokens' => 0, 'reasoning_tokens' => 0, 'cost_usd' => $cost]],
    ])]);
}

it('is only for admins', function () {
    $this->actingAs(User::factory()->create())->get('/admin/report')->assertForbidden();
});

it('totals spend, provider cost and profit per day and per user', function () {
    $this->travelTo('2026-12-13 12:00:00');
    $alice = User::factory()->create(['name' => 'Alice']);
    succeededGeneration($alice, '2026-12-13 09:00:00', 56_560_000, 70_700_000);
    succeededGeneration($alice, '2026-12-12 23:59:59', 100_000_000, 125_000_000);
    Generation::factory()->for($alice)->create(['status' => GenerationStatus::Failed, 'completed_at' => '2026-12-13 10:00:00', 'provider_cost' => 0, 'charged' => 0]);

    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin/report?days=7')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Report')
            ->where('totals.generations', 2)
            ->where('totals.charged.exact', '$0.195700000')
            ->where('totals.provider_cost.exact', '$0.156560000')
            ->where('totals.profit.exact', '$0.039140000')
            ->where('perDay.0.date', '2026-12-13')
            ->where('perDay.0.charged.exact', '$0.070700000')
            ->where('perDay.1.date', '2026-12-12')
            ->where('perUser.0.user', 'Alice'));
});

it('reconciles against GET /v1/usage', function () {
    $this->travelTo('2026-12-13 12:00:00');
    succeededGeneration(User::factory()->create(), '2026-12-13 09:00:00', 56_560_000, 70_700_000);
    fakeUsage('2026-12-13', 1, '0.056560000');

    $this->artisan('pixelforge:reconcile', ['--days' => 1])
        ->expectsOutputToContain('Every day matches')
        ->assertSuccessful();
});

it('fails the reconcile command when a day differs', function () {
    $this->travelTo('2026-12-13 12:00:00');
    succeededGeneration(User::factory()->create(), '2026-12-13 09:00:00', 56_560_000, 70_700_000);
    fakeUsage('2026-12-13', 1, '0.056560001');

    $this->artisan('pixelforge:reconcile', ['--days' => 1])->assertFailed();
});
