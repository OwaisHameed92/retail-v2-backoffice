<?php

namespace App\Domain\Mail\Mailables;

use App\Domain\Agreements\Support\AgreementPdf;
use App\Domain\Mail\Data\AgreementSignedData;
use App\Domain\Mail\Support\MailFormat;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;

/**
 * The signed customer agreement as a PDF (owner 2026-12-13), to the person who signed and a copy to our staff
 * address. Always sent (no category): it is the record of what they signed. The PDF is rendered in the queue worker.
 */
final class AgreementSignedMail extends BrandedMailable
{
    public function __construct(public AgreementSignedData $data) {}

    public static function templateKey(): string
    {
        return 'agreement-signed';
    }

    public static function templateLabel(): string
    {
        return 'Customer agreement signed';
    }

    public static function templateDescription(): string
    {
        return 'Sent when the owner signs the customer agreement, with the signed PDF attached; our staff address gets a copy.';
    }

    public static function sample(): static
    {
        return new self(new AgreementSignedData(
            businessName: 'Khan Mini Mart',
            recipientName: 'Aisha Khan',
            signedName: 'Aisha Khan',
            signedAt: now(),
            agreementId: 'sample',
        ));
    }

    public function subjectLine(): string
    {
        return $this->data->staffCopy
            ? "Agreement signed: {$this->data->businessName}"
            : 'Your signed customer agreement';
    }

    public function companyId(): ?string
    {
        return $this->data->companyId;
    }

    public function logMeta(): array
    {
        return ['business' => $this->data->businessName, 'signed_by' => $this->data->signedName, 'staff_copy' => $this->data->staffCopy];
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.agreement-signed', with: [
            'firstName' => MailFormat::firstName($this->data->recipientName),
            'signedOn' => MailFormat::date($this->data->signedAt),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $bytes = app(AgreementPdf::class)->renderAttachment($this->data->agreementId);

        return $bytes === null ? [] : [
            Attachment::fromData(fn () => $bytes, AgreementPdf::FILENAME)->withMime('application/pdf'),
        ];
    }
}
