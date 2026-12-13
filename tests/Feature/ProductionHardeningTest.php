<?php

use App\Billing\Ledger;
use App\Enums\LedgerType;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

function registration(string $password, string $email = 'asksonuaa+hardening@gmail.com'): array
{
    return ['name' => 'New Person', 'email' => $email, 'password' => $password, 'password_confirmation' => $password, 'terms' => '1'];
}

it('refuses weak passwords at sign up', function (string $password, string $reason) {
    $this->post('/register', registration($password))->assertSessionHasErrors('password');

    expect(User::count())->toBe(0);
})->with([
    ['Short!1aA', 'under 12 characters'],
    ['alllowercase!1', 'no upper case'],
    ['ALLUPPERCASE!1', 'no lower case'],
    ['NoNumbersHere!', 'no number'],
]);

it('accepts a long browser generated password without symbols', function () {
    $this->post('/register', registration('xKq7Bnv3pLm9Tz2W'))->assertSessionHasNoErrors();

    expect(User::count())->toBe(1);
});

it('accepts a password that meets every rule', function () {
    $this->post('/register', registration('Str0ng!Passw0rd'))->assertSessionHasNoErrors();

    expect(User::count())->toBe(1);
});

it('limits sign ups to 5 per hour per IP', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/register', registration('Str0ng!Passw0rd', "asksonuaa+signup{$i}@gmail.com"));
        auth()->logout();
    }

    $this->post('/register', registration('Str0ng!Passw0rd', 'asksonuaa+signup6@gmail.com'))
        ->assertStatus(429)
        ->assertHeader('Retry-After');

    expect(User::count())->toBe(5);
});

it('limits password reset emails to 5 per hour per IP', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/forgot-password', ['email' => "asksonuaa+reset{$i}@gmail.com"]);
    }

    $this->post('/forgot-password', ['email' => 'asksonuaa+reset6@gmail.com'])->assertStatus(429);
});

it('locks out login after 5 wrong passwords', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $i) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertStatus(429);
    $this->assertGuest();
});

it('sends security headers', function () {
    $this->get('/login')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'self'; object-src 'none'; form-action 'self'");
});

it('rate limits creating generations per user', function () {
    fakePricing();
    Queue::fake();
    $user = User::factory()->create();
    app(Ledger::class)->addCredit($user, 50_000_000_000, LedgerType::Purchase, 'Test');
    $payload = ['prompt' => 'A red bicycle', 'size' => '1024x1024', 'quality' => 'low'];

    foreach (range(1, 10) as $i) {
        $this->actingAs($user)->post('/generations', $payload)->assertRedirect('/generate');
    }

    $this->actingAs($user)->post('/generations', $payload)->assertStatus(429);
    expect(Generation::count())->toBe(10);
});

it('caps generations per user per UTC day', function () {
    fakePricing();
    Queue::fake();
    config(['pixelforge.user_daily_limit' => 2]);
    $user = User::factory()->create();
    app(Ledger::class)->addCredit($user, 5_000_000_000, LedgerType::Purchase, 'Test');
    Generation::factory()->count(2)->for($user)->create();

    $this->actingAs($user)
        ->post('/generations', ['prompt' => 'One more', 'size' => '1024x1024', 'quality' => 'low'])
        ->assertSessionHasErrors('daily_limit');

    expect(Generation::count())->toBe(2)
        ->and(app(Ledger::class)->balance($user))->toBe(5_000_000_000);
});

it('caps fake credit purchases at the maximum balance', function () {
    config(['pixelforge.max_balance_dollars' => 30]);
    $user = User::factory()->create();
    app(Ledger::class)->addCredit($user, 10_000_000_000, LedgerType::Purchase, 'Test');

    $this->actingAs($user)->post('/credits', ['dollars' => 25])->assertSessionHasErrors('dollars');
    $this->actingAs($user)->post('/credits', ['dollars' => 10])->assertSessionHasNoErrors();

    expect(app(Ledger::class)->balance($user))->toBe(20_000_000_000);
});

it('requires accepting the terms and records when they were accepted', function () {
    $without = registration('Str0ng!Passw0rd');
    unset($without['terms']);

    $this->post('/register', $without)->assertSessionHasErrors('terms');
    expect(User::count())->toBe(0);

    $this->post('/register', registration('Str0ng!Passw0rd'))->assertSessionHasNoErrors();
    expect(User::sole()->terms_accepted_at)->not->toBeNull();
});
