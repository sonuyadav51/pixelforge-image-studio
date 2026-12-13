<?php

use App\Actions\DeleteAccount;
use App\Enums\GenerationStatus;
use App\Jobs\StoreGenerationImage;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

const PNG = "\x89PNG\r\n\x1a\nfake-image-bytes";
const IMAGE_URL = 'https://pixelforge.promptedit.dev/images/gen_X.png?expires=1&signature=abc';

beforeEach(fn () => Storage::fake('local'));

function succeededWithImage(array $state = []): Generation
{
    return Generation::factory()->queued()->create([
        'status' => GenerationStatus::Succeeded,
        'image_url' => IMAGE_URL,
        'image_url_expires_at' => now()->addDay(),
        ...$state,
    ]);
}

it('queues a copy of the image when a generation succeeds', function () {
    Queue::fake();
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')))->assertOk();

    Queue::assertPushed(StoreGenerationImage::class, fn ($job) => $job->generation->is($generation));
});

it('stores the PNG and is safe to run twice', function () {
    Http::fake([IMAGE_URL => Http::response(PNG, 200, ['Content-Type' => 'image/png'])]);
    $generation = succeededWithImage();

    (new StoreGenerationImage($generation))->handle();
    (new StoreGenerationImage($generation))->handle();

    expect($generation->fresh()->image_path)->toBe("generations/{$generation->uuid}.png");
    Storage::disk('local')->assertExists("generations/{$generation->uuid}.png");
    Http::assertSentCount(1);
});

it('never downloads from a host other than Pixelforge', function () {
    Http::fake();
    $generation = succeededWithImage(['image_url' => 'https://169.254.169.254/latest/meta-data']);

    (new StoreGenerationImage($generation))->handle();

    Http::assertNothingSent();
    expect($generation->fresh()->image_path)->toBeNull();
});

it('refuses a download that is not a PNG', function () {
    Http::fake([IMAGE_URL => Http::response('<html>not an image</html>')]);
    $generation = succeededWithImage();

    (new StoreGenerationImage($generation))->handle();

    expect($generation->fresh()->image_path)->toBeNull();
});

it('throws so the queue retries when Pixelforge fails', function () {
    Http::fake([IMAGE_URL => Http::response('', 503)]);

    (new StoreGenerationImage(succeededWithImage()))->handle();
})->throws(RuntimeException::class);

it('serves the stored image only to its owner, with a download option', function () {
    $generation = succeededWithImage(['image_path' => 'generations/x.png']);
    Storage::disk('local')->put('generations/x.png', PNG);

    $this->actingAs($generation->user)->get("/generations/{$generation->id}/image")
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');

    $this->actingAs($generation->user)->get("/generations/{$generation->id}/image?download=1")
        ->assertOk()
        ->assertDownload("pixelforge-{$generation->id}.png");

    $this->actingAs(User::factory()->create())->get("/generations/{$generation->id}/image")->assertNotFound();
});

it('falls back to the Pixelforge link until we have a copy, then reports it expired', function () {
    $generation = succeededWithImage();

    $this->actingAs($generation->user)->get("/generations/{$generation->id}/image")->assertRedirect(IMAGE_URL);

    $generation->update(['image_url_expires_at' => now()->subMinute()]);
    $this->actingAs($generation->user)->get("/generations/{$generation->id}/image")->assertNotFound();
    expect($generation->fresh()->imageHasExpired())->toBeTrue();
});

it('keeps showing stored images after the Pixelforge link expires', function () {
    $generation = succeededWithImage(['image_path' => 'generations/y.png', 'image_url_expires_at' => now()->subDay()]);
    Storage::disk('local')->put('generations/y.png', PNG);

    expect($generation->imageHasExpired())->toBeFalse();
    $this->actingAs($generation->user)->get("/generations/{$generation->id}/image")->assertOk();
});

it('deletes stored images with the account', function () {
    $generation = succeededWithImage(['image_path' => 'generations/z.png']);
    Storage::disk('local')->put('generations/z.png', PNG);

    app(DeleteAccount::class)->handle($generation->user);

    Storage::disk('local')->assertMissing('generations/z.png');
});

it('does not follow redirects away from Pixelforge', function () {
    Http::fake([IMAGE_URL => Http::response('', 302, ['Location' => 'http://169.254.169.254/'])]);
    $generation = succeededWithImage();

    expect(fn () => (new StoreGenerationImage($generation))->handle())->toThrow(RuntimeException::class);
    expect($generation->fresh()->image_path)->toBeNull();
});
