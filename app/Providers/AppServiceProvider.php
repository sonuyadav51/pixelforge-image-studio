<?php

namespace App\Providers;

use App\Auth\GeneratePasskeyRegistrationOptions;
use App\Models\User;
use App\Pricing\Markup;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Markup::class, fn (): Markup => new Markup((int) config('pixelforge.markup_percent')));
        $this->app->bind(GenerateRegistrationOptions::class, GeneratePasskeyRegistrationOptions::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimits();

        Gate::define('view-admin-report', fn (User $user): bool => $user->is_admin);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // The same policy everywhere: 12 to 128 characters with upper and lower case letters and a
        // number. Symbols are allowed but not required: browser and Google generated passwords are
        // long and random but often have none, and NIST 800-63B favours length plus a breach check
        // over symbol rules. In production also refuse passwords found in known data breaches
        // (Have I Been Pwned, k-anonymity: only a hash prefix leaves the server).
        Password::defaults(function (): Password {
            $rule = Password::min(12)->max(128)->mixedCase()->letters()->numbers();

            return app()->isProduction() ? $rule->uncompromised() : $rule;
        });
    }

    /**
     * Named rate limiters. Keyed by user when signed in (fair per account), by IP otherwise.
     */
    protected function configureRateLimits(): void
    {
        $byUserOrIp = fn (Request $request): string => (string) ($request->user()->id ?? $request->ip());

        // Every web request: generous, so History polling (every 3 s) never hits it.
        RateLimiter::for('web', fn (Request $request) => Limit::perMinute(240)->by($byUserOrIp($request)));

        // Creating a generation costs real provider quota.
        RateLimiter::for('generate', fn (Request $request) => [
            Limit::perMinute(10)->by($byUserOrIp($request)),
            Limit::perHour(60)->by($byUserOrIp($request)),
        ]);

        // The live estimate is called as the user types (debounced).
        RateLimiter::for('estimate', fn (Request $request) => Limit::perMinute(120)->by($byUserOrIp($request)));

        // "Check now" calls Pixelforge (60 requests per minute for the whole account).
        RateLimiter::for('refresh', fn (Request $request) => Limit::perMinute(20)->by($byUserOrIp($request)));

        // Image uploads (each is decoded and re-encoded, so they cost CPU and storage).
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(10)->by($byUserOrIp($request)));

        RateLimiter::for('credits', fn (Request $request) => Limit::perMinute(5)->by($byUserOrIp($request)));

        // Pixelforge retries and duplicates on purpose; the signature check runs first and is cheap.
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(600)->by((string) $request->ip()));
    }
}
