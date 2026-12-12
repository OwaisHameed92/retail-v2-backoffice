<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Customer agreement – {{ $agreement->details['Business'] ?? '' }}</title>
<style>
    @page { margin: 34px 42px 54px 42px; }
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; line-height: 1.5; color: #0f172a; margin: 0; }
    .muted { color: #64748b; }
    table { border-collapse: collapse; width: 100%; }
    .logo { height: 30px; }
    .title { font-size: 20px; font-weight: bold; margin: 0; }
    .rule { height: 3px; background: #015cfc; margin: 14px 0 16px 0; }
    .label { font-size: 7.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6px; color: #64748b; margin-bottom: 4px; }
    .facts td { padding: 2px 0; vertical-align: top; }
    .facts .k { color: #64748b; width: 120px; }
    .terms h1 { font-size: 14px; margin: 14px 0 6px 0; }
    .terms h2 { font-size: 11.5px; margin: 14px 0 4px 0; }
    .terms h3 { font-size: 10px; margin: 10px 0 3px 0; }
    .terms p { margin: 0 0 6px 0; }
    .terms ul, .terms ol { margin: 0 0 6px 0; padding-left: 18px; }
    .terms li { margin-bottom: 2px; }
    .terms blockquote { margin: 0 0 8px 0; padding: 6px 10px; background: #fff8e6; border-left: 3px solid #f59e0b; }
    .signature { margin-top: 22px; padding: 12px 14px; border: 1px solid #cbd5e1; border-radius: 6px; page-break-inside: avoid; }
    .signed-name { font-size: 16px; font-style: italic; margin: 2px 0 6px 0; }
    .unsigned { color: #b42318; font-weight: bold; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 8px; word-break: break-all; }
</style>
</head>
<body>
<table>
    <tr>
        <td>@if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif</td>
        <td style="text-align: right;" class="muted">Agreement {{ $agreement->id }}</td>
    </tr>
</table>
<div class="rule"></div>
<p class="title">Customer agreement</p>

<div style="margin-top: 12px;">
    <div class="label">Agreement details</div>
    <table class="facts">
        @foreach ($agreement->details as $label => $value)
            <tr><td class="k">{{ $label }}</td><td>{{ $value }}</td></tr>
        @endforeach
    </table>
</div>

<div class="terms">{!! $html !!}</div>

<div class="signature">
    <div class="label">Signature</div>
    @if ($agreement->signed_at)
        <p class="signed-name">{{ $agreement->signed_name }}</p>
        <table class="facts">
            <tr><td class="k">Signed</td><td>{{ $agreement->signed_at->copy()->setTimezone(\App\Domain\Shared\Country\Country::zone())->format('j F Y, H:i:s T') }}</td></tr>
            <tr><td class="k">Signed by email</td><td>{{ $agreement->email }}</td></tr>
            <tr><td class="k">IP address</td><td>{{ $agreement->signed_ip }}</td></tr>
            <tr><td class="k">Browser</td><td>{{ $agreement->signed_user_agent }}</td></tr>
            <tr><td class="k">Text fingerprint</td><td class="mono">SHA-256 {{ $agreement->terms_hash }}</td></tr>
        </table>
        <p class="muted" style="margin-top: 8px;">Signed electronically: the signer typed their name and confirmed they had read and agreed to the terms above.</p>
    @else
        <p class="unsigned">Not signed yet.</p>
    @endif
</div>
</body>
</html>
