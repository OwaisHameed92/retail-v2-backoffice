<?php

namespace App\Domain\DryCleaning\Concerns;

use App\Domain\DryCleaning\Exceptions\DryCleanRequestRefused;
use App\Domain\DryCleaning\Support\DryCleanRequestFields;
use Illuminate\Database\Eloquent\Model;

/**
 * The portal's side of the `DryCleanPortalRequest` field ownership (DryCleanRequestFields; D5a). Every portal save of
 * the model goes through these checks; the sync applier writes till rows without Eloquent, so a till's answer is never
 * stopped here.
 *
 * A portal save is refused (DryCleanRequestRefused) when it:
 * - sets an answer status (applied / refused) or any status the contract does not give the portal;
 * - sets one of the till's answer members (resultCode, resultMessage, resultId, appliedAt);
 * - has no shop, or moves the request to another shop;
 * - changes anything but the status of a request already sent (REQUESTS.md: withdraw by sending it `cancelled`; to
 *   ask for something else, send a new request);
 * - changes a request that is no longer pending (the till answered it, or it was cancelled): "once the till has
 *   answered, your later change to that request is refused".
 *
 * A request is never deleted: it is cancelled, and the list keeps it.
 *
 * @mixin Model
 */
trait DryCleanPortalRequestRules
{
    /** Bookkeeping columns a save may change without being a content change. */
    private const BOOKKEEPING = [
        'hub_version', 'hub_edited_at', 'hub_hash', 'origin_branch_id', 'updated_at', 'created_at', 'row_version',
        'synced_at', 'sync_seq', 'portal_received_at',
    ];

    public static function bootDryCleanPortalRequestRules(): void
    {
        static::saving(function (Model $model): void {
            if ($model->exists && $model->isDirty('hub_version') && $model->getAttribute('hub_version') !== null) {
                return; // a pull version being stamped, not a portal change
            }

            self::checkPortalSave($model);
        });

        static::deleting(function (): void {
            throw new DryCleanRequestRefused('A request is never deleted; cancel it while it is still waiting for the shop.');
        });
    }

    private static function checkPortalSave(Model $model): void
    {
        $status = $model->getAttribute('status');
        $status = $status instanceof \BackedEnum ? $status->value : $status;

        if (! in_array($status, DryCleanRequestFields::PORTAL_STATUSES, true)) {
            throw new DryCleanRequestRefused('The portal may only send a request or cancel it; the shop\'s till applies or refuses it.');
        }

        $branch = (string) $model->getAttribute('branch_id');

        if ($branch === '' || ($model->exists && $branch !== (string) $model->getRawOriginal('branch_id'))) {
            throw new DryCleanRequestRefused('A request belongs to one shop and never moves to another.');
        }

        foreach (DryCleanRequestFields::TILL_COLUMNS as $column) {
            $value = $model->getAttribute($column);
            $set = $model->exists ? $model->isDirty($column) : ($value !== null && $value !== '');

            if ($set) {
                throw new DryCleanRequestRefused("Only the shop's till writes {$column} on a request.");
            }
        }

        if (! $model->exists) {
            return;
        }

        $changed = array_diff(array_keys($model->getDirty()), self::BOOKKEEPING);

        if ($changed === []) {
            return;
        }

        if ($model->getRawOriginal('status') !== DryCleanRequestFields::OPEN_STATUS) {
            throw new DryCleanRequestRefused('The shop has already answered this request (or it was cancelled); send a new request instead.');
        }

        if (array_diff($changed, ['status']) !== []) {
            throw new DryCleanRequestRefused('A request cannot be changed once sent; cancel it and send a new one.');
        }
    }
}
