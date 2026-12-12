<?php

namespace App\Http\Controllers;

use App\Domain\Agreements\Actions\SignAgreement;
use App\Domain\Agreements\Models\Agreement;
use App\Domain\Agreements\Support\AgreementPdf;
use App\Domain\Agreements\Support\AgreementTerms;
use App\Domain\Shared\Country\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public customer agreement page (owner 2026-12-13), opened from the emailed link: the business details, the
 * exact text sent, and the form to sign (typed full name + "I agree"). After signing it shows who signed and when,
 * and the PDF. An unknown or replaced link shows a short "this link no longer works" page.
 */
class AgreementController extends Controller
{
    public function show(string $token): Response
    {
        $agreement = Agreement::findByToken($token);

        return Inertia::render('agreement/show', [
            'token' => $token,
            'supportEmail' => (string) config('sspos.support_email'),
            'agreement' => $agreement === null ? null : [
                'name' => $agreement->name,
                'details' => collect($agreement->details)->map(fn (string $value, string $label) => ['label' => $label, 'value' => $value])->values(),
                'html' => AgreementTerms::html($agreement->terms),
                'signedAt' => $agreement->signed_at?->copy()->setTimezone(Country::zone())->format('j F Y, H:i'),
                'signedName' => $agreement->signed_name,
            ],
        ]);
    }

    public function sign(Request $request, string $token, SignAgreement $sign): RedirectResponse
    {
        $agreement = Agreement::findByToken($token);
        abort_if($agreement === null, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'agree' => ['accepted'],
        ], [
            'name.required' => 'Type your full name to sign.',
            'agree.accepted' => 'Tick the box to confirm you have read and agree to the terms.',
        ]);

        $sign->handle($agreement, (string) $data['name'], $request->ip(), $request->userAgent());

        return redirect()->route('agreement.show', $token);
    }

    public function pdf(string $token, AgreementPdf $pdf): HttpResponse
    {
        $agreement = Agreement::findByToken($token);
        abort_if($agreement === null, 404);

        return response($pdf->render($agreement), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.AgreementPdf::FILENAME.'"',
        ]);
    }
}
