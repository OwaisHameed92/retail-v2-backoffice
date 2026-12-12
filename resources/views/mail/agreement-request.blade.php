<x-mail::message>
@if ($data->reminder > 0)
# Your customer agreement is waiting

Hi {{ $firstName }}, a quick reminder: the customer agreement for **{{ $data->businessName }}** is not signed yet. It takes two minutes.
@else
# Please sign your customer agreement

Hi {{ $firstName }}, welcome to Switch & Save. Before you get going, please read and sign the customer agreement for **{{ $data->businessName }}**. It sets out what we provide, how billing works, how we look after your data and what happens if you decide to leave.
@endif

<x-mail::button :url="$data->url">
Read and sign
</x-mail::button>

To sign, type your full name and tick the box. You get a PDF copy by email straight away.

Your tills and portal keep working while you read it. Questions about the agreement? Just reply to this email.

The Switch & Save team
</x-mail::message>
