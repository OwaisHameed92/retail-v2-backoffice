<x-mail::message>
@if ($data->staffCopy)
# Agreement signed: {{ $data->businessName }}

**{{ $data->signedName }}** signed the customer agreement for **{{ $data->businessName }}** on {{ $signedOn }}. The signed copy is attached and kept on the business page.
@else
# Thank you for signing

Hi {{ $firstName }}, thank you. **{{ $data->signedName }}** signed the customer agreement for **{{ $data->businessName }}** on {{ $signedOn }}.

Your signed copy is attached as a PDF. Please keep it for your records.

Questions about the agreement? Just reply to this email.

The Switch & Save team
@endif
</x-mail::message>
