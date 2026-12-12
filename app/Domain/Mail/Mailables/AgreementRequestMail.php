<?php

namespace App\Domain\Mail\Mailables;

use App\Domain\Mail\Data\AgreementRequestData;
use App\Domain\Mail\Enums\EmailCategory;
use App\Domain\Mail\Support\MailFormat;
use Illuminate\Mail\Mailables\Content;

/**
 * Asks the owner to read and sign the customer agreement (owner 2026-12-13): sent when the business is set up, or
 * from the business page, and again as a reminder while it is unsigned. Nothing is blocked while it is unsigned.
 */
final class AgreementRequestMail extends BrandedMailable
{
    public function __construct(public AgreementRequestData $data) {}

    public static function templateKey(): string
    {
        return 'agreement-request';
    }

    public static function templateLabel(): string
    {
        return 'Customer agreement to sign';
    }

    public static function templateDescription(): string
    {
        return 'Sent when a business is set up (or from its page), and as a reminder while unsigned: a link to read and sign the customer agreement.';
    }

    public static function sample(): static
    {
        return new self(new AgreementRequestData(
            businessName: 'Khan Mini Mart',
            recipientName: 'Aisha Khan',
            url: rtrim((string) config('sspos.portal_url'), '/').'/agreement/sample',
        ));
    }

    public function emailCategory(): EmailCategory
    {
        return $this->data->reminder > 0 ? EmailCategory::Reminders : EmailCategory::Welcome;
    }

    public function subjectLine(): string
    {
        return $this->data->reminder > 0
            ? 'Reminder: please sign your customer agreement'
            : 'Please sign your customer agreement';
    }

    public function companyId(): ?string
    {
        return $this->data->companyId;
    }

    public function logMeta(): array
    {
        return ['business' => $this->data->businessName, 'reminder' => $this->data->reminder];
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.agreement-request', with: [
            'firstName' => MailFormat::firstName($this->data->recipientName),
        ]);
    }
}
