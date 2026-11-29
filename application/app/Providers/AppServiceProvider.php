<?php

namespace App\Providers;

use App\Domains\Agent\Events\AgentReviewedEvent;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Commission\Listeners\CalculateCommissionsListener;
use App\Domains\Investment\Events\InvestmentAllottedEvent;
use App\Domains\Investment\Models\Investment;
use App\Domains\KYC\Models\KycDocument;
use App\Models\User;
use App\Notifications\PlatformAlertNotification;
use App\Policies\KycDocumentPolicy;
use App\Domains\Investment\Models\Instalment;
use App\Policies\InstalmentPolicy;
use App\Support\SafeNotificationDispatcher;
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
        Gate::policy(Instalment::class, InstalmentPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(KycDocument::class, KycDocumentPolicy::class);

        // Super Admin bypass gate
        Gate::before(function ($user, $ability) {
            return $user->hasRole('super_admin') ? true : null;
        });

        // Register domain event listeners
        Event::listen(InvestmentAllottedEvent::class, CalculateCommissionsListener::class);

        Event::listen(InvestmentAllottedEvent::class, function (InvestmentAllottedEvent $event): void {
            $investment = $event->investment;
            $investor = $investment->user ?? User::find($investment->user_id);
            if ($investor === null) {
                return;
            }

            $propertyTitle = $investment->property?->title ?? 'your property';
            app(SafeNotificationDispatcher::class)->sendUnique($investor, new PlatformAlertNotification(
                title: 'Investment Allotted',
                message: "Your investment in {$propertyTitle} has been allotted.",
                category: 'investment',
                actionUrl: route('investor.portfolio'),
                dedupKey: "investment:{$investment->id}:allotted",
                entityType: Investment::class,
                entityId: $investment->id,
            ));
        });

        Event::listen(AgentReviewedEvent::class, function (AgentReviewedEvent $event): void {
            $profile = $event->agentProfile;
            $agentUser = $profile->user ?? User::find($profile->user_id);
            if ($agentUser === null) {
                return;
            }

            app(SafeNotificationDispatcher::class)->sendUnique($agentUser, new PlatformAlertNotification(
                title: 'Agent Application Reviewed',
                message: "Your agent profile status has been updated to {$event->newStatus->value}.",
                category: 'agent_review',
                actionUrl: route('agent.onboarding'),
                dedupKey: "agent:{$profile->id}:status:{$event->newStatus->value}",
                entityType: AgentProfile::class,
                entityId: $profile->id,
            ));
        });
    }
}
