<?php

use App\Models\User;

/*
| Passkeys only work when the relying party ID matches the site's domain and the browser's origin
| is allowed. A wrong value here breaks every passkey in production, so it is pinned by tests.
| (A full sign in with a virtual authenticator was also checked by hand on the live site.)
*/

it('ties passkeys to the APP_URL domain and origin', function () {
    expect(config('passkeys.relying_party_id'))->toBe(parse_url(config('app.url'), PHP_URL_HOST))
        ->and(config('passkeys.allowed_origins'))->toBe([config('app.url')]);
});

it('offers sign in options for this domain that need user verification', function () {
    $this->getJson('/passkeys/login/options')
        ->assertOk()
        ->assertJsonPath('options.rpId', config('passkeys.relying_party_id'))
        ->assertJsonPath('options.userVerification', 'required');
});

it('creates discoverable passkeys named after the app', function () {
    $user = User::factory()->create(['email' => 'asksonuaa+passkey@gmail.com']);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->getJson('/user/passkeys/options')
        ->assertOk()
        ->assertJsonPath('options.rp.id', config('passkeys.relying_party_id'))
        ->assertJsonPath('options.rp.name', config('app.name'))
        ->assertJsonPath('options.user.name', 'asksonuaa+passkey@gmail.com')
        ->assertJsonPath('options.authenticatorSelection.residentKey', 'required')
        ->assertJsonPath('options.authenticatorSelection.userVerification', 'required');
});

it('asks for the password again before adding a passkey', function () {
    $this->actingAs(User::factory()->create())
        ->getJson('/user/passkeys/options')
        ->assertStatus(423);
});

it('publishes the well-known passkey endpoints', function () {
    $this->getJson('/.well-known/passkey-endpoints')
        ->assertOk()
        ->assertJsonStructure(['enroll', 'manage']);
});
