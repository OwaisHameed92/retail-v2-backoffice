<?php

namespace App\Domain\Agreements\Listeners;

use App\Domain\Agreements\Actions\SendAgreement;
use App\Domain\Tenancy\Events\TenantCreated;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A new business's owner is asked to sign the customer agreement (owner 2026-12-13), while AGREEMENTS_ENABLED is
 * on. It never stops the set-up: a problem is logged and staff can send it from the business page.
 */
final class SendAgreementOnSetUp
{
    public function __construct(private readonly SendAgreement $send) {}

    public function handle(TenantCreated $event): void
    {
        if (! config('agreements.enabled')) {
            return;
        }

        try {
            $this->send->handle($event->company, $event->owner);
        } catch (ValidationException $exception) {
            Log::warning('Customer agreement not sent on set-up', ['company_id' => $event->company->id, 'reason' => $exception->getMessage()]);
        }
    }
}
