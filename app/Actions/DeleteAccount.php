<?php

namespace App\Actions;

use App\Models\ReferenceUpload;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * "Delete my account": removes everything personal but keeps the money records.
 *
 * Generations and ledger rows stay (amounts, tokens, dates), so the admin report still matches
 * Pixelforge's GET /v1/usage and in-flight webhooks still find their generation. Personal data
 * goes: name, email, password, passkeys, two-factor secrets, sessions, prompts, reference URLs
 * and stored images. A hash of the email is kept only so re-registering does not earn the
 * welcome credit again.
 */
final class DeleteAccount
{
    public function handle(User $user): void
    {
        $paths = $user->generations()->whereNotNull('image_path')->pluck('image_path')->all();
        $uploads = ReferenceUpload::query()->where('user_id', $user->id)->get(['id', 'disk', 'path']);

        DB::transaction(function () use ($user): void {
            $user->generations()->update([
                'prompt' => '[deleted]',
                'reference_images' => '[]',
                'image_url' => null,
                'image_path' => null,
            ]);

            ReferenceUpload::query()->where('user_id', $user->id)->delete();
            DB::table('passkeys')->where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();

            $user->forceFill([
                'name' => 'Deleted user',
                'email' => "deleted-{$user->id}-".Str::random(8).'@deleted.invalid',
                'deleted_email_hash' => self::emailHash($user->email),
                'password' => Str::random(64),
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'is_admin' => false,
            ])->save();

            // Soft delete: the account can no longer sign in, the money records keep their owner id.
            $user->delete();
        });

        Storage::disk('local')->delete($paths);
        $uploads->each(fn (ReferenceUpload $upload) => Storage::disk($upload->disk)->delete($upload->path));
    }

    public static function emailHash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }
}
