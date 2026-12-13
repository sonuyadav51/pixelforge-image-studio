<?php

use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Enums\LedgerType;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    fakePricing();
    Queue::fake();
});

function userWithCredit(int $nanodollars = 2_000_000_000): User
{
    $user = User::factory()->create();
    app(Ledger::class)->addCredit($user, $nanodollars, LedgerType::Purchase, 'Test');

    return $user;
}

it('redirects guests to the login page', function () {
    $this->get('/generate')->assertRedirect('/login');
});

it('shows the generate page with sizes and qualities from the price list', function () {
    $this->actingAs(userWithCredit())->get('/generate')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generate')
            ->where('pricing.sizes', ['1024x1024', '1536x1024', '1024x1536'])
            ->where('pricing.qualities', ['low', 'medium', 'high'])
            ->where('balance.display', '$2.00'));
});

it('estimates the price range before submitting', function () {
    $this->actingAs(userWithCredit())
        ->postJson('/estimate', ['prompt' => str_repeat('a', 400), 'size' => '1536x1024', 'quality' => 'high', 'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png']])
        ->assertOk()
        // Docs worked example: max provider cost $0.373875, plus 25%.
        ->assertJsonPath('max.exact', '$0.467343750')
        ->assertJsonPath('tokens.max.inputText', 115)
        ->assertJsonPath('can_afford', true);
});

it('creates a pending generation, holds the maximum and queues the submit', function () {
    $user = userWithCredit();

    $this->actingAs($user)->post('/generations', [
        'prompt' => 'A lighthouse at dawn',
        'size' => '1024x1024',
        'quality' => 'low',
        'reference_images' => [],
    ])->assertRedirect('/generate');

    $generation = Generation::sole();
    expect($generation->status)->toBe(GenerationStatus::Pending)
        ->and($generation->estimated_max_charge)->toBeGreaterThan(0)
        ->and(app(Ledger::class)->balance($user))->toBe(2_000_000_000 - $generation->estimated_max_charge);
    Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generation->is($generation));
});

it('refuses to generate when the balance cannot cover the maximum', function () {
    $user = userWithCredit(10_000_000); // $0.01

    $this->actingAs($user)->post('/generations', [
        'prompt' => 'A lighthouse at dawn',
        'size' => '1536x1024',
        'quality' => 'high',
    ])->assertSessionHasErrors('balance');

    expect(Generation::count())->toBe(0)
        ->and(app(Ledger::class)->balance($user))->toBe(10_000_000);
    Queue::assertNothingPushed();
});

it('validates input with the same rules as Pixelforge', function () {
    $this->actingAs(userWithCredit())->post('/generations', [
        'prompt' => str_repeat('a', 4001),
        'size' => '512x512',
        'quality' => 'ultra',
        'reference_images' => ['ftp://example.com/a.png', 'b', 'c', 'd', 'e'],
    ])->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images', 'reference_images.0']);
});

it('prefills the form when trying a failed generation again', function () {
    $user = userWithCredit();
    $failed = Generation::factory()->for($user)->create(['status' => GenerationStatus::Failed, 'prompt' => 'Try me again', 'quality' => 'high']);

    $this->actingAs($user)->get('/generate?from='.$failed->id)
        ->assertInertia(fn (Assert $page) => $page->where('prefill.prompt', 'Try me again')->where('prefill.quality', 'high'));
});

it('shows only your own generations in history', function () {
    $user = userWithCredit();
    Generation::factory()->for($user)->create(['prompt' => 'mine']);
    Generation::factory()->create(['prompt' => 'someone else']);

    $this->actingAs($user)->get('/history')
        ->assertInertia(fn (Assert $page) => $page
            ->component('History')
            ->has('generations.data', 1)
            ->where('generations.data.0.prompt', 'mine')
            ->where('hasActive', true));
});

it('does not let you refresh someone else\'s generation', function () {
    $other = Generation::factory()->queued()->create();

    $this->actingAs(userWithCredit())->post("/generations/{$other->id}/refresh")->assertNotFound();
});

it('adds fake credit packs', function () {
    $user = userWithCredit(0);

    $this->actingAs($user)->post('/credits', ['dollars' => 10])->assertRedirect();
    $this->actingAs($user)->post('/credits', ['dollars' => 1000])->assertSessionHasErrors('dollars');

    expect(app(Ledger::class)->balance($user))->toBe(10_000_000_000);
});

it('gives new users welcome credit', function () {
    $this->post('/register', [
        'name' => 'New Person',
        'email' => 'asksonuaa+welcome@gmail.com',
        'password' => 'Str0ng!Passw0rd',
        'password_confirmation' => 'Str0ng!Passw0rd',
        'terms' => '1',
    ]);

    expect(app(Ledger::class)->balance(User::sole()))->toBe(2_000_000_000);
});

it('asks unverified users to confirm their email before generating', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get('/generate')->assertRedirect('/email/verify');
    $this->actingAs($user)->post('/generations', ['prompt' => 'x', 'size' => '1024x1024', 'quality' => 'low'])
        ->assertRedirect('/email/verify');

    expect(Generation::count())->toBe(0);
});

it('emails a verification link on sign up', function () {
    Notification::fake();

    $this->post('/register', [
        'name' => 'New Person',
        'email' => 'asksonuaa+verify@gmail.com',
        'password' => 'Str0ng!Passw0rd',
        'password_confirmation' => 'Str0ng!Passw0rd',
        'terms' => '1',
    ])->assertRedirect();

    Notification::assertSentTo(User::sole(), VerifyEmail::class);
});

it('bills a repeated reference image only once', function () {
    $user = userWithCredit();

    $this->actingAs($user)->post('/generations', [
        'prompt' => 'A lighthouse',
        'size' => '1024x1024',
        'quality' => 'low',
        'reference_images' => ['https://example.com/a.png', ' https://example.com/a.png ', 'https://example.com/b.png'],
    ])->assertRedirect('/generate');

    expect(Generation::sole()->reference_images)->toBe(['https://example.com/a.png', 'https://example.com/b.png']);
});

it('shows the most each quality could cost, to point at cheaper options', function () {
    $this->actingAs(userWithCredit())
        ->postJson('/estimate', ['prompt' => str_repeat('a', 400), 'size' => '1536x1024', 'quality' => 'high', 'reference_images' => []])
        ->assertOk()
        // high: 115 x 5 + 6,450 x 40 + 8,000 x 12.50 = $0.358575, +25% = $0.448218750
        ->assertJsonPath('max_by_quality.high.exact', '$0.448218750')
        // medium: 115 x 5 + 1,650 x 40 + 2,000 x 12.50 = $0.091575, +25% = $0.114468750
        ->assertJsonPath('max_by_quality.medium.exact', '$0.114468750')
        ->assertJsonStructure(['max_by_quality' => ['low', 'medium', 'high']]);
});

it('shows your latest images under the composer and polls while any is in progress', function () {
    $user = userWithCredit();
    Generation::factory()->count(8)->for($user)->create();

    $this->actingAs($user)->get('/generate')
        ->assertInertia(fn (Assert $page) => $page
            ->has('recent.data', 6)
            ->where('hasActive', true));
});

it('filters history by status and shows totals', function () {
    $user = userWithCredit();
    Generation::factory()->for($user)->queued()->create(['status' => GenerationStatus::Succeeded, 'charged' => 70_700_000, 'completed_at' => now()]);
    Generation::factory()->for($user)->create(['status' => GenerationStatus::Failed]);
    Generation::factory()->for($user)->create(); // pending

    $this->actingAs($user)->get('/history?status=failed')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'failed')
            ->has('generations.data', 1)
            ->where('generations.data.0.status', 'failed')
            ->where('totals.spent_this_month.exact', '$0.070700000')
            ->where('totals.images', 1)
            ->where('totals.failed', 1)
            ->where('totals.in_progress', 1));
});

it('shares the credit reserved by images in progress', function () {
    $generation = heldGeneration(); // holds 86,000,000

    $this->actingAs($generation->user)->get('/history')
        ->assertInertia(fn (Assert $page) => $page->where('reserved.exact', '$0.086000000'));

    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')))->assertOk();

    $this->actingAs($generation->user)->get('/history')
        ->assertInertia(fn (Assert $page) => $page->where('reserved.exact', '$0.000000000'));
});
