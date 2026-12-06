<?php

namespace App\Domain\DryCleaning\Support;

use App\Domain\TillData\Registry\EntityDefinition;

/**
 * Who writes which member of a `DryCleanPortalRequest` row (dry cleaner pack 2026-12-03, drycleaner/REQUESTS.md; D5a).
 * The row is hub-owned and one shop's: the portal makes one per change a portal user asks for and sends it in that
 * shop's pull; the shop's main till does the work with its own rules and answers on the same row, pushing it back with
 * the rows it changed.
 *
 * - The portal writes the request: id, reference (`PR-000123`), action, targetId, payloadJson, basedOnRowVersion,
 *   requestedBy, requestedByUserId (always null here: the portal checks its own rights), requestedAt, and `status`
 *   pending / cancelled.
 * - The till writes the answer: resultCode, resultMessage, resultId, appliedAt, and `status` applied / refused.
 * - Once the till has answered (or the request was cancelled) the row is final: the till's version wins, and a later
 *   portal change is refused (DryCleanPortalRequestRules); the till would refuse it too and flag it. To ask again,
 *   send a new request.
 *
 * Columns are the portal's snake_case names.
 */
final class DryCleanRequestFields
{
    public const ENTITY = 'DryCleanPortalRequest';

    /** Statuses only the till sets: its answer. */
    public const TILL_STATUSES = ['applied', 'refused'];

    /** Statuses the portal may set. */
    public const PORTAL_STATUSES = ['pending', 'cancelled'];

    /** The till's answer members. */
    public const TILL_COLUMNS = ['result_code', 'result_message', 'result_id', 'applied_at'];

    /** The only status in which the portal may still withdraw its request. */
    public const OPEN_STATUS = 'pending';

    /** `payloadJson` is a JSON string of at most this many characters (REQUESTS.md §1). */
    public const PAYLOAD_MAX = 4000;

    /** `requestedBy` length (REQUESTS.md §1). */
    public const REQUESTED_BY_MAX = 120;

    public static function applies(EntityDefinition $def): bool
    {
        return $def->entity === self::ENTITY;
    }

    /** The row carries the till's answer (applied / refused). */
    public static function isAnswer(mixed $status): bool
    {
        return in_array($status, self::TILL_STATUSES, true);
    }

    /**
     * A till's push of the row that carries its answer: always taken, even over a portal cancel made after the till
     * read the request (REQUESTS.md §2 "Take the till's version"; the work is done and its rows came up in the same
     * push). EntityWriter skips its hub-conflict check for it. Any other till change of the row follows the ordinary
     * hub rules.
     *
     * @param  array<string, mixed>|null  $row  the mapped incoming row
     */
    public static function takesTillAnswer(EntityDefinition $def, ?array $row): bool
    {
        return self::applies($def) && $row !== null && self::isAnswer($row['status'] ?? null);
    }
}
