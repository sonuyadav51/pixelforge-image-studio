<?php

namespace App\Actions\Fortify;

use App\Actions\DeleteAccount;
use App\Billing\Ledger;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\LedgerType;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /** New users start with $2 of free credit (in nanodollars), enough for a few images. */
    public const WELCOME_CREDIT = 2_000_000_000;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'Please accept the Terms of Service and Privacy Policy to create an account.',
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
        $user->forceFill(['terms_accepted_at' => now()])->save();

        // No second welcome credit for an email that already had an account and deleted it.
        $returning = User::onlyTrashed()->where('deleted_email_hash', DeleteAccount::emailHash($input['email']))->exists();
        if (! $returning) {
            app(Ledger::class)->addCredit($user, self::WELCOME_CREDIT, LedgerType::Welcome, 'Welcome credit');
        }

        return $user;
    }
}
