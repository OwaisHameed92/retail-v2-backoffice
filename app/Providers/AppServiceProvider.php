<?php

namespace App\Providers;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\Admin;
use App\Domain\Agreements\Listeners\SendAgreementOnSetUp;
use App\Domain\Billing\Events\SetupFeePaymentRecorded;
use App\Domain\Billing\GoCardless\Contracts\GoCardlessClient;
use App\Domain\Billing\GoCardless\Listeners\SyncDirectDebitOnTillChange;
use App\Domain\Billing\GoCardless\Support\DemoSafeGoCardlessClient;
use App\Domain\Billing\GoCardless\Support\NoDirectDebitClient;
use App\Domain\Billing\GoCardless\Support\SdkGoCardlessClient;
use App\Domain\Billing\Support\ManualCollection;
use App\Domain\Handheld\Support\HandheldRateLimits;
use App\Domain\Licensing\Events\LicenceActivated;
use App\Domain\Licensing\Listeners\IssueLicenceForNewTill;
use App\Domain\Licensing\Listeners\SendWelcomeEmailWithKeys;
use App\Domain\Licensing\Listeners\SuspendLicenceOfDeactivatedTill;
use App\Domain\Licensing\Listeners\UnsuspendLicenceOfReactivatedTill;
use App\Domain\OnlineStore\Events\OnlineOrderPlaced;
use App\Domain\OnlineStore\Events\OnlineOrderStatusChanged;
use App\Domain\OnlineStore\Listeners\SendNewOnlineOrderMessages;
use App\Domain\OnlineStore\Listeners\SendOnlineOrderStatusMail;
use App\Domain\OnlineStore\Support\StoreRateLimits;
use App\Domain\Operations\Support\ScheduledTaskRecorder;
use App\Domain\Partners\Listeners\PartnerWebhookListeners;
use App\Domain\Partners\Support\PartnerRateLimit;
use App\Domain\Salon\Support\SalonCalendarRateLimit;
use App\Domain\Salon\Support\SalonPublicRateLimits;
use App\Domain\Shared\Country\Country;
use App\Domain\Tenancy\Events\BranchAdded;
use App\Domain\Tenancy\Events\BranchDeactivated;
use App\Domain\Tenancy\Events\BranchReactivated;
use App\Domain\Tenancy\Events\CompanyCancelled;
use App\Domain\Tenancy\Events\RegisterAdded;
use App\Domain\Tenancy\Events\RegisterDeactivated;
use App\Domain\Tenancy\Events\RegisterReactivated;
use App\Domain\Tenancy\Events\TenantCreated;
use App\Http\Support\Store\StorePages;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Auth;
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
        // GoCardless Direct Debit (module 1.12). Tests bind FakeGoCardlessClient::install(). Demo businesses
        // (demo:billing) are never sent to GoCardless: DemoSafeGoCardlessClient refuses their calls.
        // Pakistan plan P5: an instance that collects fees by hand never talks to GoCardless, whatever token is set.
        $this->app->singleton(GoCardlessClient::class, fn () => ManualCollection::active()
            ? new NoDirectDebitClient
            : new DemoSafeGoCardlessClient(new SdkGoCardlessClient));

        // Pakistan plan P0: this instance's country profile (COUNTRY=GB|PK, default GB).
        $this->app->singleton(Country::class, fn () => Country::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Admin role abilities (AdminRole) usable as can:tenants.manage etc. Other abilities fall through to policies.
        Gate::before(function (mixed $user, string $ability): ?bool {
            if ($user instanceof Admin && in_array($ability, AdminRole::allAbilities(), true)) {
                return $user->hasAbility($ability);
            }

            return null;
        });

        // Customer passwords (security review L6): at least 10 characters, and never one known from a data breach
        // (Have I Been Pwned, k-anonymity; checked in production only, so tests and local work stay offline).
        Password::defaults(fn () => app()->isProduction() ? Password::min(10)->uncompromised() : Password::min(10));

        // Mail templates (audit SEC-3): a `{{ }}` value never becomes Markdown, so a business, shop or person name
        // typed as `[text](https://…)` or `![](https://…)` shows literally instead of making a link or tracking image.
        Markdown::withSecuredEncoding();

        // Licences follow the tills (module 1.3). Synchronous: they run inside the tenancy actions' transactions.
        Event::listen(RegisterAdded::class, IssueLicenceForNewTill::class);
        Event::listen(RegisterDeactivated::class, SuspendLicenceOfDeactivatedTill::class);
        Event::listen(RegisterReactivated::class, UnsuspendLicenceOfReactivatedTill::class);
        Event::listen(TenantCreated::class, SendWelcomeEmailWithKeys::class);
        // Owner 2026-12-13: the new owner is asked to sign the customer agreement (while AGREEMENTS_ENABLED is on).
        Event::listen(TenantCreated::class, SendAgreementOnSetUp::class);

        // Direct Debit follows the live tills (module 1.12). Queued, after the till's transaction commits.
        Event::listen([RegisterAdded::class, RegisterDeactivated::class, RegisterReactivated::class, BranchAdded::class, BranchDeactivated::class, BranchReactivated::class], SyncDirectDebitOnTillChange::class);

        // Partner onboarding API: webhooks that follow a partner-made business (setup fee paid, first till, cancelled).
        Event::listen(SetupFeePaymentRecorded::class, [PartnerWebhookListeners::class, 'setupFeePaid']);
        Event::listen(LicenceActivated::class, [PartnerWebhookListeners::class, 'firstTillActivated']);
        Event::listen(CompanyCancelled::class, [PartnerWebhookListeners::class, 'companyCancelled']);
        PartnerRateLimit::register();

        // Online store (OS-4): the shop's new order email and bell entries, and the customer's order emails. Queued.
        Event::listen(OnlineOrderPlaced::class, SendNewOnlineOrderMessages::class);
        Event::listen(OnlineOrderStatusChanged::class, SendOnlineOrderStatusMail::class);

        // Handheld (PDA) API: its named limiters, and the `handheld` guard whose user AuthenticateHandheldToken sets
        // for the call (so RecordAudit names the handheld user). It never signs anyone in by itself.
        HandheldRateLimits::register();

        // Salon W3b: the staff calendar feed's per-IP limiter.
        SalonCalendarRateLimit::register();

        // Public online store (OS-2): its named limiters, answering 429 with the store's own page.
        StoreRateLimits::register(StorePages::tooMany(...));

        // Salon public pages (W3a): booking page, manage link and queue join limiters.
        SalonPublicRateLimits::register();

        // Admin "Sync & jobs": every scheduled task run (start, result, duration) from the scheduler's events.
        ScheduledTaskRecorder::register();
        Auth::viaRequest('handheld-token', fn () => null);
    }
}
