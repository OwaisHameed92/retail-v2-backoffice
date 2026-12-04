<?php

namespace App\Domain\DryCleaning\Reports;

use Illuminate\Support\Str;

/**
 * The words the Dry cleaning reports print for the till's list values (samples/enums.json), the same as the Dry cleaning
 * screens (`components/app/drycleaning/format.tsx`). A value the portal does not know yet is shown as the till sent it.
 */
final class DryCleaningLabels
{
    public const STAGE = [
        'received' => 'Received', 'atPlant' => 'At plant', 'backFromPlant' => 'Back from plant', 'cleaning' => 'Cleaning',
        'qualityCheck' => 'Quality check', 'ready' => 'Ready', 'collected' => 'Collected',
    ];

    public const SERVICE = [
        'dryClean' => 'Dry clean', 'laundry' => 'Laundry', 'pressOnly' => 'Press only', 'wetClean' => 'Wet clean',
        'household' => 'Household', 'bridal' => 'Bridal', 'alteration' => 'Alterations', 'repair' => 'Repairs',
        'shoeRepair' => 'Shoe repair', 'other' => 'Other',
    ];

    public const TICKET_STATUS = ['inProgress' => 'In progress', 'ready' => 'Ready', 'collected' => 'Collected', 'cancelled' => 'Cancelled', 'disposed' => 'Disposed of'];

    public const CLAIM_KIND = ['damage' => 'Damage', 'loss' => 'Loss', 'notDone' => 'Not done', 'wrongItem' => 'Wrong item', 'other' => 'Other'];

    public const CLAIM_STATUS = ['open' => 'Open', 'offered' => 'Offer made', 'accepted' => 'Offer accepted', 'rejected' => 'Rejected', 'closed' => 'Closed'];

    public const CLAIM_REMEDY = ['reclean' => 'Re-clean', 'priceReduction' => 'Price reduction', 'refund' => 'Refund', 'compensation' => 'Compensation', 'rejected' => 'Rejected'];

    public const DISPOSAL_KIND = ['sold' => 'Sold', 'donated' => 'Given to charity', 'destroyed' => 'Destroyed', 'returnedLate' => 'Returned late'];

    public const INVOICE_STATUS = ['draft' => 'Draft', 'issued' => 'Issued', 'paid' => 'Paid', 'void' => 'Void'];

    public const UPCHARGE_KIND = ['perPiece' => '£ a piece', 'perTicket' => '£ a ticket', 'percent' => '% of the line'];

    public const PRICED_BY = ['piece' => 'Piece', 'kg' => 'Per kg', 'measure' => 'Per measure'];

    /**
     * @param  array<string, string>  $words
     */
    public static function of(array $words, mixed $value, string $blank = 'Not set'): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? $blank : ($words[$value] ?? Str::headline($value));
    }

    /** A service as stored on an upcharge (`DryClean`, PascalCase) or a piece (`dryClean`). */
    public static function service(mixed $value, string $blank = 'Not set'): string
    {
        return self::of(self::SERVICE, is_scalar($value) ? lcfirst(trim((string) $value)) : null, $blank);
    }
}
