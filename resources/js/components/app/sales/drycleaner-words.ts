/**
 * Dry cleaning till audit actions in plain words (dry cleaner pack 2026-12-02, README §5, PORTAL-ADMIN §3.12; D1).
 * Only dry cleaner shops send them. A test keeps this list equal to the pack's actions (DryCleanerLabelsTest), with the
 * four the request pack (2026-12-03, UPCOMING-CHANGES.md) adds.
 */
export const DRYCLEANER_AUDIT_ACTIONS: Record<string, string> = {
    // Shop type and settings
    DryCleaningTurnedOn: 'Dry cleaning turned on',
    DryCleaningSettingsSaved: 'Dry cleaning settings saved',
    // Tickets
    DryCleanReadyDateSet: 'Ticket ready date set',
    DryCleanReadyOverride: 'Ticket marked ready with pieces not ready',
    DryCleanReadyDateMoved: 'Ticket ready date moved later',
    DryCleanNoTicketRelease: 'Garments handed back without the ticket',
    // Uncollected goods
    DryCleanDisputeSet: 'Ticket marked disputed',
    DryCleanDisputeCleared: 'Ticket dispute cleared',
    DryCleanNoticePrepared: 'Uncollected goods notice prepared',
    DryCleanNoticeSent: 'Uncollected goods notice sent',
    DryCleanNoticeEmailed: 'Uncollected goods notice e-mailed',
    DryCleanGoodsDisposed: 'Uncollected goods disposed of',
    DryCleanReturnedLate: 'Disposed goods returned late',
    DryCleanOwedPaidOut: 'Money owed to the customer paid out',
    // Messages
    DryCleanMessageSent: 'Customer message sent',
    DryCleanMessageFailed: 'Customer message failed',
    // Claims
    DryCleanClaimOpened: 'Claim opened',
    DryCleanClaimUpdated: 'Claim updated',
    DryCleanClaimOffered: 'Claim offer made',
    DryCleanClaimReclean: 'Claim: re-clean booked',
    DryCleanClaimAccepted: 'Claim offer accepted',
    DryCleanClaimDeclined: 'Claim offer declined',
    DryCleanClaimRejected: 'Claim rejected',
    DryCleanClaimClosed: 'Claim closed',
    DryCleanClaimReopened: 'Claim reopened',
    DryCleanClaimPaid: 'Claim paid',
    DryCleanCompensationTableSaved: 'Compensation table saved',
    DryCleanCompensationExamplesLoaded: 'Example compensation table loaded',
    DryCleanPhotoRemoved: 'Garment photo removed',
    // Business accounts
    DryCleanAccountSaved: 'Business account saved',
    DryCleanAccountPriceListSaved: 'Account price list saved',
    DryCleanInvoiceIssued: 'Account invoice issued',
    DryCleanInvoiceSent: 'Account invoice sent',
    DryCleanInvoicePaid: 'Account invoice paid',
    DryCleanInvoiceVoided: 'Account invoice voided',
    // Alterations
    DryCleanAlterationPriceSet: 'Alteration price changed',
    DryCleanAlterationReAlter: 'Alteration sent back for re-alteration',
    DryCleanTailorArchived: 'Tailor archived',
    // Requests from the portal (pack 2026-12-03, REQUESTS.md; D5a)
    DryCleanPortalRequestApplied: 'Portal request done',
    DryCleanPortalRequestRefused: 'Portal request refused',
    DryCleanNoteChanged: 'Ticket or garment note changed',
    DryCleanRackSlotChanged: 'Rail slot changed',
};
