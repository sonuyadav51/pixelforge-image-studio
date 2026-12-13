<?php

use App\Models\Generation;
use App\Models\ReferenceUpload;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['pixelforge.reference_uploads.disk' => 'r2', 'filesystems.disks.r2.url' => 'https://uploads.test']);
    Storage::fake('r2', ['url' => 'https://uploads.test']);
});

/** A real image made with GD, saved as a temporary upload. */
function realImage(string $type = 'png', int $width = 200, int $height = 120, string $append = ''): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 90, 60, 200));
    ob_start();
    $type === 'png' ? imagepng($image) : ($type === 'webp' ? imagewebp($image) : imagejpeg($image));
    $bytes = ob_get_clean().$append;
    $path = tempnam(sys_get_temp_dir(), 'img');
    file_put_contents($path, $bytes);
    $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][$type];

    return new UploadedFile($path, "reference.{$type}", $mime, null, true);
}

function uploader(): User
{
    return User::factory()->create();
}

it('stores a valid image under a random name and returns its public URL', function (string $type) {
    $user = uploader();

    $response = $this->actingAs($user)->postJson('/reference-images', ['file' => realImage($type)])
        ->assertCreated()
        ->assertJsonPath('width', 200)
        ->assertJsonPath('height', 120);

    $upload = ReferenceUpload::sole();
    expect($upload->user_id)->toBe($user->id)
        ->and($upload->path)->toMatch('#^reference-images/\d{4}/\d{2}/[0-9a-f-]{36}\.(png|jpg|webp)$#')
        ->and($response->json('url'))->toBe('https://uploads.test/'.$upload->path);
    Storage::disk('r2')->assertExists($upload->path);
})->with(['png', 'jpg', 'webp']);

it('strips anything hidden in the file by re-encoding the pixels', function () {
    $file = realImage('png', append: '<?php system($_GET["c"]); ?>');

    $this->actingAs(uploader())->postJson('/reference-images', ['file' => $file])->assertCreated();

    $stored = Storage::disk('r2')->get(ReferenceUpload::sole()->path);
    expect($stored)->not->toContain('<?php')
        ->and(str_starts_with($stored, "\x89PNG\r\n\x1a\n"))->toBeTrue();
});

it('refuses SVG, text renamed to .png, and other files', function (UploadedFile $file) {
    $this->actingAs(uploader())->postJson('/reference-images', ['file' => $file])->assertStatus(422)->assertJsonValidationErrors('file');

    expect(ReferenceUpload::count())->toBe(0);
    expect(Storage::disk('r2')->allFiles())->toBe([]);
})->with([
    'svg' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'text as png' => fn () => UploadedFile::fake()->createWithContent('fake.png', 'just some text, not an image'),
    'pdf' => fn () => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'),
    'html' => fn () => UploadedFile::fake()->createWithContent('page.png', '<html><script>alert(1)</script></html>'),
]);

it('refuses files over 5 MB', function () {
    $this->actingAs(uploader())
        ->postJson('/reference-images', ['file' => UploadedFile::fake()->image('huge.png')->size(6000)])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['file' => 'at most 5 MB']);
});

it('refuses images that are too small or too large in pixels', function (int $width, int $height) {
    $this->actingAs(uploader())->postJson('/reference-images', ['file' => realImage('png', $width, $height)])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');
})->with([[32, 32], [5000, 100]]);

it('limits uploads per user per day', function () {
    config(['pixelforge.reference_uploads.per_user_per_day' => 1]);
    $user = uploader();

    $this->actingAs($user)->postJson('/reference-images', ['file' => realImage()])->assertCreated();
    $this->actingAs($user)->postJson('/reference-images', ['file' => realImage()])->assertStatus(422);
});

it('requires being signed in and verified', function () {
    $this->postJson('/reference-images', ['file' => realImage()])->assertUnauthorized();
    $this->actingAs(User::factory()->unverified()->create())->postJson('/reference-images', ['file' => realImage()])->assertForbidden();
});

it('only lets the owner use an uploaded image in a generation', function () {
    fakePricing();
    $owner = uploader();
    $url = $this->actingAs($owner)->postJson('/reference-images', ['file' => realImage()])->json('url');
    $stranger = userWithCredit();

    $this->actingAs($stranger)
        ->post('/generations', ['prompt' => 'x', 'size' => '1024x1024', 'quality' => 'low', 'reference_images' => [$url]])
        ->assertSessionHasErrors('reference_images.0');

    expect(Generation::count())->toBe(0);
});

it('marks an upload used when a generation includes it, so it is never pruned', function () {
    fakePricing();
    $user = userWithCredit();
    $url = $this->actingAs($user)->postJson('/reference-images', ['file' => realImage()])->json('url');

    $this->actingAs($user)->post('/generations', ['prompt' => 'x', 'size' => '1024x1024', 'quality' => 'low', 'reference_images' => [$url]])
        ->assertSessionHasNoErrors();
    ReferenceUpload::query()->update(['created_at' => now()->subDays(2)]);

    $this->artisan('pixelforge:prune-uploads')->assertSuccessful();

    expect(ReferenceUpload::sole()->used_at)->not->toBeNull();
});

it('deletes unused uploads after a day', function () {
    $user = uploader();
    $this->actingAs($user)->postJson('/reference-images', ['file' => realImage()])->assertCreated();
    $path = ReferenceUpload::sole()->path;
    ReferenceUpload::query()->update(['created_at' => now()->subHours(25)]);

    $this->artisan('pixelforge:prune-uploads')->assertSuccessful();

    expect(ReferenceUpload::count())->toBe(0);
    Storage::disk('r2')->assertMissing($path);
});

it('lets the owner remove an unused upload, and nobody else', function () {
    $owner = uploader();
    $id = $this->actingAs($owner)->postJson('/reference-images', ['file' => realImage()])->json('id');

    $this->actingAs(uploader())->deleteJson("/reference-images/{$id}")->assertNotFound();
    $this->actingAs($owner)->deleteJson("/reference-images/{$id}")->assertOk()->assertJsonPath('deleted', true);

    expect(ReferenceUpload::count())->toBe(0);
});
