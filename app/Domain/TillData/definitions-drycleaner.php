<?php

/*
|--------------------------------------------------------------------------
| Till entity store: the Dry Cleaner entities' overrides (D1), merged into definitions.php
|--------------------------------------------------------------------------
|
| Dry cleaner pack 2026-12-02 (docs/contracts/drycleaner-2026-12-02, till 0.1.89+; docs/drycleaner.md).
|
| `entities`: same keys as definitions.php `entities`. Every branch-owned dry cleaning row carries its own branchId,
| so a `parent` here only adds the relation and the parent-key index. The company-wide hub rows (price-list details,
| upcharges, customers' preferences, the compensation table, account price lists and accounts) have no branch.
| Indexes are for the screens and reports D2–D4 add: by shop and status / time, by ticket, by customer.
|
| `enumNames`: every dry cleaning list named as the pack's `drycleaner/samples/enums.json` names it (it has no
| `samples/enums.json` of its own, so the generator cannot match them by value).
|
*/

use App\Domain\DryCleaning\Concerns\DryCleanPortalRequestRules;

return [
    'entities' => [
        // Hub-owned (the portal may write them; pulled like Product, to dry cleaner shops only: DryCleaning\Support\DryCleanerPull).
        'DryCleanItemDetail' => ['parent' => ['Product', 'productId'], 'scope' => 'company'],
        'DryCleanCustomerPrefs' => ['indexes' => [['company_id', 'customer_id']]],
        'DryCleanAccountPrice' => [
            'parent' => ['DryCleanAccountPriceList', 'priceListId'],
            'scope' => 'company',
            'indexes' => [['company_id', 'product_id']],
        ],
        'DryCleanAccount' => ['indexes' => [['company_id', 'customer_id']]],

        // Branch-owned (pushed by the shop's main till, read-only on the portal).
        'DryCleanTicket' => [
            'indexes' => [
                ['company_id', 'branch_id', 'status'], ['company_id', 'branch_id', 'ready_at'],
                ['company_id', 'customer_id'], ['company_id', 'barcode'], ['company_id', 'branch_id', 'ticket_no'],
            ],
        ],
        'DryCleanPiece' => [
            'parent' => ['DryCleanTicket', 'ticketId'],
            'scope' => 'branch',
            'indexes' => [['company_id', 'branch_id', 'stage'], ['company_id', 'tag_barcode']],
        ],
        // Stage history, written once (README §3b): a later change is kept out and recorded as a conflict.
        'DryCleanPieceEvent' => [
            'parent' => ['DryCleanPiece', 'pieceId'],
            'scope' => 'branch',
            'indexes' => [['company_id', 'branch_id', 'at'], ['ticket_id']],
            'immutable' => ['always' => true, 'mutable' => []],
        ],
        'DryCleanNotice' => ['indexes' => [['ticket_id'], ['company_id', 'branch_id', 'sent_at']]],
        'DryCleanTraceEntry' => ['indexes' => [['ticket_id']]],
        'DryCleanDisposal' => ['indexes' => [['ticket_id'], ['company_id', 'branch_id', 'at']]],
        'DryCleanMessage' => ['indexes' => [['ticket_id'], ['company_id', 'branch_id', 'due_at']]],
        'DryCleanClaim' => ['indexes' => [['ticket_id'], ['company_id', 'branch_id', 'status'], ['company_id', 'branch_id', 'opened_at']]],
        'DryCleanClaimEvent' => ['parent' => ['DryCleanClaim', 'claimId'], 'scope' => 'branch'],
        'DryCleanPhoto' => ['indexes' => [['ticket_id'], ['claim_id']]],
        'DryCleanAccountInvoice' => ['indexes' => [['company_id', 'branch_id', 'issued_at'], ['company_id', 'customer_id']]],
        'DryCleanAccountInvoiceLine' => [
            'parent' => ['DryCleanAccountInvoice', 'invoiceId'],
            'scope' => 'branch',
            'indexes' => [['ticket_id']],
        ],
        'DryCleanAlteration' => ['indexes' => [['ticket_id'], ['company_id', 'branch_id', 'status']]],
        'DryCleanFitting' => ['parent' => ['DryCleanAlteration', 'alterationId'], 'scope' => 'branch'],
        'DryCleanSendOut' => ['indexes' => [['company_id', 'branch_id', 'sent_at']]],
        'DryCleanSendOutLine' => ['parent' => ['DryCleanSendOut', 'sendOutId'], 'scope' => 'branch', 'indexes' => [['piece_id']]],
        'DryCleanRackAudit' => ['indexes' => [['company_id', 'branch_id', 'at']]],
        'DryCleanRackAuditLine' => ['parent' => ['DryCleanRackAudit', 'auditId'], 'scope' => 'branch', 'indexes' => [['ticket_id']]],

        // Hub-owned, one shop's (D5a): the portal's request to that shop's main till; the till answers on it.
        'DryCleanPortalRequest' => [
            'traits' => [DryCleanPortalRequestRules::class],
            'indexes' => [
                ['company_id', 'branch_id', 'status'], ['company_id', 'branch_id', 'requested_at'],
                ['company_id', 'reference'], ['company_id', 'target_id'],
            ],
        ],
    ],

    'enumNames' => [
        'DryCleanAccount.kind' => 'DryCleanAccountKind',
        'DryCleanAccountInvoice.status' => 'DryCleanAccountInvoiceStatus',
        'DryCleanAlteration.kind' => 'DryCleanAlterationKind',
        'DryCleanAlteration.unit' => 'DryCleanMeasureUnit',
        'DryCleanAlteration.status' => 'DryCleanAlterationStatus',
        'DryCleanClaim.kind' => 'DryCleanClaimKind',
        'DryCleanClaim.remedy' => 'DryCleanClaimRemedy',
        'DryCleanClaim.status' => 'DryCleanClaimStatus',
        'DryCleanClaimEvent.kind' => 'DryCleanClaimEventKind',
        'DryCleanCustomerPrefs.starch' => 'DryCleanStarch',
        'DryCleanCustomerPrefs.finish' => 'DryCleanFinish',
        'DryCleanCustomerPrefs.crease' => 'DryCleanCrease',
        'DryCleanDisposal.kind' => 'DryCleanDisposalKind',
        'DryCleanFitting.outcome' => 'DryCleanFittingOutcome',
        'DryCleanItemDetail.service' => 'DryCleanService',
        'DryCleanItemDetail.pricedBy' => 'DryCleanPricedBy',
        'DryCleanMessage.channel' => 'DryCleanMessageChannel',
        'DryCleanMessage.status' => 'DryCleanMessageStatus',
        'DryCleanNotice.kind' => 'DryCleanNoticeKind',
        'DryCleanNotice.method' => 'DryCleanNoticeMethod',
        'DryCleanPhoto.kind' => 'DryCleanPhotoKind',
        'DryCleanPiece.service' => 'DryCleanService',
        'DryCleanPiece.stage' => 'DryCleanStage',
        'DryCleanPieceEvent.fromStage' => 'DryCleanStage',
        'DryCleanPieceEvent.toStage' => 'DryCleanStage',
        'DryCleanTicket.status' => 'DryCleanTicketStatus',
        'DryCleanTraceEntry.kind' => 'DryCleanTraceKind',
        'DryCleanUpcharge.kind' => 'DryCleanUpchargeKind',
        // Requests (D5a, pack 2026-12-03).
        'DryCleanPortalRequest.action' => 'DryCleanPortalAction',
        'DryCleanPortalRequest.status' => 'DryCleanPortalRequestStatus',
    ],
];
