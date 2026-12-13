<?php

use App\Actions\ApplyGenerationUpdate;
use App\Actions\DeleteAccount;
use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Enums\LedgerType;
use App\Jobs\SubmitGeneration;
use App\Models\CreditLedgerEntry;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeError;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const CREATE = 'https://pixelforge.promptedit.dev/v1/generations';

function submitOnce(Generation $generation): void
{
    app()->call([new SubmitGeneration($generation), 'handle']);
}

function pendingHeld(): Generation
{
    return heldGeneration(['status' => GenerationStatus::Pending, 'pixelforge_id' => null, 'rates' => null]);
}

it('does not give up after 6 attempts when a timeout means Pixelforge may have created it', function () {
    $generation = pendingHeld();
    Http::fake([CREATE => Http::sequence()
        ->pushFailedConnection()
        ->whenEmpty(Http::response(['error' => ['code' => 'rate_limit_exceeded', 'message' => 'Slow down']], 429, ['Retry-After' => '5']))]);

    foreach (range(1, 8) as $attempt) {
        submitOnce($generation);
    }

    expect($generation->fresh()->status)->toBe(GenerationStatus::Pending)
        ->and($generation->fresh()->submit_outcome_unknown)->toBeTrue();
});

it('marks a timed out submit as unconfirmed, not definitely failed, when it finally gives up', function () {
    $generation = pendingHeld();
    $generation->forceFill(['created_at' => now()->subMinutes(31)])->saveQuietly();
    Http::fake([CREATE => Http::response('', 502)]);

    submitOnce($generation);

    expect($generation->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->fresh()->error_code)->toBe('submit_unconfirmed');
});

it('revives a generation we gave up on when Pixelforge reports it succeeded, and charges it once', function () {
    $generation = pendingHeld();
    app(ApplyGenerationUpdate::class)->failBeforeAcceptance($generation, 'submit_unconfirmed', 'Could not confirm.');
    expect(app(Ledger::class)->balance($generation->user))->toBe(5_000_000_000);

    $object = pixelforgeObject($generation, 'succeeded', ['id' => 'gen_LATE']);
    postWebhook(webhookEvent($object))->assertOk();
    postWebhook(webhookEvent($object))->assertOk();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->pixelforge_id)->toBe('gen_LATE')
        ->and($generation->charged)->toBe(70_700_000)
        ->and(CreditLedgerEntry::where('generation_id', $generation->id)->where('type', 'charge')->count())->toBe(1)
        ->and(app(Ledger::class)->balance($generation->user))->toBe(5_000_000_000 - 70_700_000);
});

it('never lets the submit job fail a generation Pixelforge already accepted', function () {
    $generation = heldGeneration(); // queued

    (new SubmitGeneration($generation))->failed(new RuntimeException('boom'));
    app(ApplyGenerationUpdate::class)->failBeforeAcceptance($generation, 'overloaded', 'busy');

    expect($generation->fresh()->status)->toBe(GenerationStatus::Queued);
});

it('uses our own words for Pixelforge failures', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'failed', [
        'error' => ['code' => 'internal_error', 'message' => 'Something went wrong on our side while generating.'],
    ])))->assertOk();

    expect($generation->fresh()->error_message)
        ->toContain('Pixelforge had an internal error')
        ->not->toContain('our side');
});

it('keeps polling other generations when one of them breaks', function () {
    $broken = heldGeneration(pixelforgeId: 'gen_BROKEN');
    $fine = heldGeneration(pixelforgeId: 'gen_FINE');
    foreach ([$broken, $fine] as $generation) {
        $generation->forceFill(['updated_at' => now()->subMinutes(5)])->saveQuietly();
    }
    Http::fake([
        '*/generations/gen_BROKEN' => Http::response(pixelforgeObject($broken, 'succeeded', ['status' => 'mystery'])),
        '*/generations/gen_FINE' => Http::response(pixelforgeObject($fine, 'succeeded')),
    ]);

    $this->artisan('pixelforge:poll')->assertSuccessful();

    expect($fine->fresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($broken->fresh()->poll_failures)->toBe(1);
});

it('stops polling a generation after repeated failures such as 404', function () {
    $generation = heldGeneration(pixelforgeId: 'gen_GONE');
    $generation->forceFill(['updated_at' => now()->subMinutes(5), 'poll_failures' => 10])->saveQuietly();
    Http::fake();

    $this->artisan('pixelforge:poll')->assertSuccessful();

    Http::assertNothingSent();
});

it('resubmits a pending generation whose submit job was lost', function () {
    Queue::fake([SubmitGeneration::class]);
    $generation = pendingHeld();
    $generation->forceFill(['updated_at' => now()->subMinutes(15)])->saveQuietly();

    $this->artisan('pixelforge:poll')->assertSuccessful();

    Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generation->is($generation));
});

it('does not call Pixelforge when checking a finished generation', function () {
    $generation = heldGeneration(['status' => GenerationStatus::Succeeded], 'gen_DONE');
    Http::fake();

    $this->actingAs($generation->user)->post("/generations/{$generation->id}/refresh")->assertRedirect();

    Http::assertNothingSent();
});

it('caps Pixelforge calls for the whole app, whatever the number of users', function () {
    config(['pixelforge.app_requests_per_minute' => 2]);
    Http::fake(['*/generations/*' => Http::response(['id' => 'x'])]);
    $client = app(PixelforgeClient::class);

    $client->getGeneration('gen_1');
    $client->getGeneration('gen_2');

    expect(fn () => $client->getGeneration('gen_3'))->toThrow(PixelforgeError::class);
    Http::assertSentCount(2);
});

it('caps generations per UTC day for the whole app', function () {
    fakePricing();
    config(['pixelforge.app_daily_limit' => 2]);
    Generation::factory()->count(2)->create();
    $user = User::factory()->create();
    app(Ledger::class)->addCredit($user, 5_000_000_000, LedgerType::Purchase, 'Test');

    $this->actingAs($user)
        ->post('/generations', ['prompt' => 'One more', 'size' => '1024x1024', 'quality' => 'low'])
        ->assertSessionHasErrors('daily_limit');
});

it('keeps money records when an account is deleted, and gives no second welcome credit', function () {
    $generation = heldGeneration(['status' => GenerationStatus::Succeeded, 'charged' => 70_700_000, 'provider_cost' => 56_560_000]);
    $email = $generation->user->email;

    app(DeleteAccount::class)->handle($generation->user);

    expect(Generation::find($generation->id))->not->toBeNull()
        ->and(Generation::find($generation->id)->prompt)->toBe('[deleted]')
        ->and(CreditLedgerEntry::where('user_id', $generation->user_id)->count())->toBeGreaterThan(0);

    $this->post('/register', ['name' => 'Back', 'email' => $email, 'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd', 'terms' => '1']);
    expect(app(Ledger::class)->balance(User::where('email', $email)->sole()))->toBe(0);
});

it('answers clearly when Pixelforge pricing is down instead of a server error', function () {
    Http::fake(['*/pricing' => Http::response('', 503)]);
    Cache::forget('pixelforge.pricing');

    $this->actingAs(User::factory()->create())
        ->postJson('/estimate', ['prompt' => 'x', 'size' => '1024x1024', 'quality' => 'low'])
        ->assertStatus(503)
        ->assertJsonPath('code', 'pricing_unavailable');
});
