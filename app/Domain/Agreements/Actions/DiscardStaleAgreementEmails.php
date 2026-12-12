<?php

namespace App\Domain\Agreements\Actions;

use App\Domain\Mail\Actions\DiscardHeldEmail;
use App\Domain\Mail\Mailables\AgreementRequestMail;
use App\Domain\Mail\Models\HeldEmail;

/**
 * A new agreement link (sent again, or a reminder) makes every earlier link stop working, so an agreement email still
 * held for an admin (P11) would only open "This link no longer works": discard it (logged and audited as any discard).
 */
final class DiscardStaleAgreementEmails
{
    public function __construct(private readonly DiscardHeldEmail $discard) {}

    /** @return int emails discarded */
    public function handle(string $companyId): int
    {
        $held = HeldEmail::query()->waiting()->where('company_id', $companyId)
            ->where('template', AgreementRequestMail::templateKey())->get();

        foreach ($held as $email) {
            $this->discard->handle($email);
        }

        return $held->count();
    }
}
