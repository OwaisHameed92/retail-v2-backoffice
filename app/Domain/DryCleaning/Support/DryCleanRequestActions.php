<?php

namespace App\Domain\DryCleaning\Support;

use App\Domain\TillData\Enums\DryCleanPortalAction;
use App\Domain\TillData\Enums\DryCleanPortalRequestStatus;

/**
 * The words the Requests list shows for a request's action and status (D5a; groups from
 * drycleaner/samples/requests/channel.json), and the actions only the owner may ask for.
 */
final class DryCleanRequestActions
{
    /** The law on uncollected goods: disposing of a customer's garments is the owner's call (D5 decision). */
    public const OWNER_ONLY = [DryCleanPortalAction::UncollectedDispose];

    public static function label(?DryCleanPortalAction $action): string
    {
        return match ($action) {
            DryCleanPortalAction::TicketCollectionDate => 'Change collection date',
            DryCleanPortalAction::TicketNote => 'Ticket note',
            DryCleanPortalAction::PieceNote => 'Garment note',
            DryCleanPortalAction::TicketReady => 'Mark ready',
            DryCleanPortalAction::PieceStage => 'Move garment stage',
            DryCleanPortalAction::TicketRackSlot => 'Rail slot',
            DryCleanPortalAction::TicketResendReady => 'Resend ready message',
            DryCleanPortalAction::TicketDispute => 'Dispute',
            DryCleanPortalAction::PlantSave => 'Save plant',
            DryCleanPortalAction::PlantArchive => 'Archive plant',
            DryCleanPortalAction::TailorSave => 'Save tailor',
            DryCleanPortalAction::TailorArchive => 'Archive tailor',
            DryCleanPortalAction::InvoiceMake => 'Make invoice',
            DryCleanPortalAction::InvoiceIssue => 'Issue invoice',
            DryCleanPortalAction::InvoiceEmail => 'E-mail invoice',
            DryCleanPortalAction::InvoiceVoid => 'Void invoice',
            DryCleanPortalAction::InvoicePaid => 'Mark invoice paid',
            DryCleanPortalAction::ClaimOpen => 'Open claim',
            DryCleanPortalAction::ClaimStep => 'Claim step',
            DryCleanPortalAction::ClaimOffer => 'Claim offer',
            DryCleanPortalAction::ClaimClose => 'Close claim',
            DryCleanPortalAction::UncollectedContact => 'Record contact',
            DryCleanPortalAction::UncollectedNotice => 'Uncollected notice',
            DryCleanPortalAction::UncollectedDispose => 'Dispose of goods',
            DryCleanPortalAction::AlterationStatus => 'Alteration status',
            DryCleanPortalAction::AlterationTailor => 'Alteration tailor',
            DryCleanPortalAction::AlterationFitting => 'Alteration fitting',
            DryCleanPortalAction::SendOutCreate => 'Send out',
            DryCleanPortalAction::SendOutReceive => 'Receive send-out',
            null => 'Unknown',
        };
    }

    /** a–f, as the pack groups them. */
    public static function group(?DryCleanPortalAction $action): string
    {
        return match ($action) {
            DryCleanPortalAction::TicketCollectionDate, DryCleanPortalAction::TicketNote, DryCleanPortalAction::PieceNote,
            DryCleanPortalAction::TicketReady, DryCleanPortalAction::PieceStage, DryCleanPortalAction::TicketRackSlot,
            DryCleanPortalAction::TicketResendReady, DryCleanPortalAction::TicketDispute => 'Tickets',
            DryCleanPortalAction::PlantSave, DryCleanPortalAction::PlantArchive, DryCleanPortalAction::TailorSave,
            DryCleanPortalAction::TailorArchive => 'Plants and tailors',
            DryCleanPortalAction::InvoiceMake, DryCleanPortalAction::InvoiceIssue, DryCleanPortalAction::InvoiceEmail,
            DryCleanPortalAction::InvoiceVoid, DryCleanPortalAction::InvoicePaid => 'Invoices',
            DryCleanPortalAction::ClaimOpen, DryCleanPortalAction::ClaimStep, DryCleanPortalAction::ClaimOffer,
            DryCleanPortalAction::ClaimClose => 'Claims',
            DryCleanPortalAction::UncollectedContact, DryCleanPortalAction::UncollectedNotice,
            DryCleanPortalAction::UncollectedDispose => 'Uncollected',
            DryCleanPortalAction::AlterationStatus, DryCleanPortalAction::AlterationTailor, DryCleanPortalAction::AlterationFitting,
            DryCleanPortalAction::SendOutCreate, DryCleanPortalAction::SendOutReceive => 'Alterations and send-out',
            null => '',
        };
    }

    public static function statusLabel(?DryCleanPortalRequestStatus $status): string
    {
        return match ($status) {
            DryCleanPortalRequestStatus::Pending => 'Waiting for the shop',
            DryCleanPortalRequestStatus::Applied => 'Done',
            DryCleanPortalRequestStatus::Refused => 'Refused',
            DryCleanPortalRequestStatus::Cancelled => 'Cancelled',
            null => 'Unknown',
        };
    }
}
