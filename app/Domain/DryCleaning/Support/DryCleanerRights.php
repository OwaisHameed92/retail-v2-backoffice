<?php

namespace App\Domain\DryCleaning\Support;

/**
 * Words for the nine dry cleaning till rights (dry cleaner pack 2026-12-02, README §5, PORTAL-ADMIN §3.11,
 * `drycleaner/samples/rights.json`; D1). Only dry cleaner tills send `drycleaner.*` rights, so the role editor
 * (TillPermissionCatalogue) labels them when a till sent them and never offers them to any other business; a shop that
 * is not a dry cleaner never gets one in its pull (DryCleanerPull). A test keeps the keys equal to rights.json.
 */
final class DryCleanerRights
{
    /** @var array<string, array{0: string, 1: string}> key => [label, help] */
    public const WORDS = [
        'drycleaner.counter' => ['Take garments in', 'Take garments in and write tickets.'],
        'drycleaner.collect' => ['Hand garments back', 'Hand garments back and take the money.'],
        'drycleaner.production' => ['Run production', 'Move pieces through the stages, send work out to a plant, set rail slots.'],
        'drycleaner.uncollected' => ['Uncollected goods', 'See the uncollected list and send reminders and notices.'],
        'drycleaner.dispose' => ['Dispose of uncollected goods', 'Sell, give away or destroy uncollected goods after the notices. Owner only unless the owner grants it.'],
        'drycleaner.claims' => ['Claims', 'Deal with damage, loss and not-done claims.'],
        'drycleaner.price_list' => ['Price list', 'Change the dry cleaning price list, upcharges and express prices.'],
        'drycleaner.accounts' => ['Business accounts', 'Set up hotel, business and agent accounts and their invoices.'],
        'drycleaner.settings' => ['Dry cleaning settings', 'Change the dry cleaner\'s own settings.'],
    ];
}
