<?php

/*
|--------------------------------------------------------------------------
| Customer agreement (owner 2026-12-13)
|--------------------------------------------------------------------------
|
| When a business is set up, its owner is emailed a link to read and sign the customer agreement (the terms page,
| resources/legal/terms.md, with this business's details). Signing never blocks anything: an unsigned agreement
| only gets reminders. Off until the owner has the final text (AGREEMENTS_ENABLED=true): while off nothing is sent
| by itself, though an admin can still send one from the business page.
|
*/

return [

    'enabled' => (bool) env('AGREEMENTS_ENABLED', false),

    // Reminders: the first this many days after the agreement was sent, then every `reminder_every_days`, at most
    // `max_reminders` in all.
    'reminder_after_days' => (int) env('AGREEMENTS_REMINDER_AFTER_DAYS', 3),
    'reminder_every_days' => (int) env('AGREEMENTS_REMINDER_EVERY_DAYS', 7),
    'max_reminders' => (int) env('AGREEMENTS_MAX_REMINDERS', 4),

    // The supplier named in the agreement. Shown where the terms say {{supplier_name}} and so on.
    'supplier' => [
        'name' => (string) env('LEGAL_ENTITY_NAME', 'Switch & Save Ltd'),
        'company_number' => (string) env('LEGAL_COMPANY_NUMBER', ''),
        'address' => (string) env('LEGAL_REGISTERED_ADDRESS', ''),
    ],

];
