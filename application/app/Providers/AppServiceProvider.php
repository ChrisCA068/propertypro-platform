<?php

namespace App\Providers;

use App\Domains\Commission\Listeners\CalculateCommissionsListener;
use App\Domains\Investment\Events\InvestmentAllottedEvent;
use App\Domains\KYC\Models\KycDocument;
use App\Models\User;
use App\Policies\KycDocumentPolicy;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Configure strict, configurable password validation
        Password::defaults(function () {
            $rules = Password::min(config('propertypro.auth.password_min_length', 8));

            if (! $this->app->environment('testing')) {
                $rules->letters()
                    ->mixedCase()
                    ->numbers()
                    ->symbols();

                if (config('propertypro.auth.check_uncompromised_passwords', false)) {
                    $rules->uncompromised();
                }
            }

            return $rules;
        });

        // Register domain policies
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(KycDocument::class, KycDocumentPolicy::class);

        // Super Admin bypass gate
        Gate::before(function ($user, $ability) {
            return $user->hasRole('super_admin') ? true : null;
        });

        // Register domain event listeners
        Event::listen(InvestmentAllottedEvent::class, CalculateCommissionsListener::class);
    }
}
