<?php

namespace App\Domain\Agreements\Support;

use App\Domain\Agreements\Models\Agreement;
use App\Domain\Billing\Support\InvoicePdf;
use App\Domain\Mail\Contracts\RendersAttachment;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * The customer agreement as an A4 PDF (dompdf, resources/views/agreements/agreement-pdf.blade.php): the business
 * details, the exact text sent and, once signed, the signature record (name, time, IP, browser, text fingerprint).
 */
final class AgreementPdf implements RendersAttachment
{
    public const FILENAME = 'customer-agreement.pdf';

    public function render(Agreement $agreement): string
    {
        return Pdf::loadView('agreements.agreement-pdf', [
            'agreement' => $agreement,
            'html' => AgreementTerms::html($agreement->terms),
            'logo' => InvoicePdf::logo(),
        ])->setPaper('a4')->setOption([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'defaultFont' => 'DejaVu Sans',
            'isFontSubsettingEnabled' => true,
            'dpi' => 144,
        ])->output();
    }

    /** For AgreementSignedMail: the agreement id → PDF bytes, rendered in the queue worker. */
    public function renderAttachment(string $key): ?string
    {
        $agreement = Agreement::query()->find($key);

        return $agreement === null ? null : $this->render($agreement);
    }
}
