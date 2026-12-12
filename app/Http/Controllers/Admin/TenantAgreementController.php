<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agreements\Actions\SendAgreement;
use App\Domain\Agreements\Models\Agreement;
use App\Domain\Agreements\Support\AgreementPdf;
use App\Domain\Tenancy\Models\Company;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * The business page's customer agreement (owner 2026-12-13, Emails tab, billing.manage): send it (or send it again
 * with a new link while unsigned), and download the latest agreement as a PDF (signed or not).
 */
class TenantAgreementController extends Controller
{
    public function send(Company $company, SendAgreement $send): RedirectResponse
    {
        $agreement = $send->handle($company);

        return back()->with('success', "Customer agreement sent to {$agreement->email}.");
    }

    public function pdf(Company $company, AgreementPdf $pdf): Response
    {
        $agreement = Agreement::query()->where('company_id', $company->id)->orderByRaw('signed_at is null')->latest('sent_at')->firstOrFail();

        return response($pdf->render($agreement), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.AgreementPdf::FILENAME.'"',
        ]);
    }
}
