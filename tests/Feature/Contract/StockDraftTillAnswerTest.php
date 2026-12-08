<?php

use App\Domain\StockDrafts\Enums\StockDraftKind;
use Tests\Support\ContractSchema;
use Tests\Support\ProposalSchema;

/*
 * The till team's answer to contract proposal pda-stock-drafts (2026-12-07, docs/contracts/proposals/pda-stock-drafts/
 * till-answer-2026-12-07): its samples match its own schemas and v1.4.1 pull-reply, its ownership lists the seven
 * documents as hubDrafted, and every enum value we send is one the till knows. Our real pulls are checked against
 * these schemas in every handheld test (StockDraftFixtures::drafted).
 */

const TILL_ENTITIES = ['StockAdjustmentDraft', 'StockTake', 'StockTakeLine', 'GoodsReceipt', 'GoodsReceiptLine', 'PurchaseReturn', 'PurchaseReturnLine'];

function tillAnswer(string $file): array
{
    return json_decode((string) file_get_contents(ProposalSchema::path('till-answer-2026-12-07/'.$file)), true, 512, JSON_THROW_ON_ERROR);
}

test('the till\'s samples match its own schemas, and its pull sample is a valid v1.4.1 pull reply', function () {
    $pull = tillAnswer('samples/pull-reply.handheld-stock.json');

    expect(ContractSchema::pullErrors($pull))->toBe([])->and($pull['hasMore'])->toBeFalse();

    foreach ($pull['changes'] as $change) {
        expect(ProposalSchema::tillErrors($change['payload'], $change['entity']))->toBe([], $change['entity']);
    }

    foreach (TILL_ENTITIES as $entity) {
        expect(ProposalSchema::tillErrors(tillAnswer("samples/entities/{$entity}.json"), $entity))->toBe([], $entity);
    }
});

test('the till lists the seven documents as hubDrafted, and knows every enum value we send', function () {
    $enums = tillAnswer('samples/enums.json');

    expect(array_keys(array_intersect_key(tillAnswer('samples/ownership.json')['hubDrafted'], array_flip(TILL_ENTITIES))))->toEqualCanonicalizing(TILL_ENTITIES)
        ->and($enums['StockAdjustmentDraftType'])->toContain('stockIncrease', 'stockDecrease', 'openingStock', 'stockCount')
        ->and($enums['StockAdjustmentReason'])->toContain('damaged', 'expired', 'theft', 'countCorrection', 'other')
        ->and($enums['StockAdjustmentDraftStatus'])->toBe(['pending', 'confirmed', 'rejected'])
        ->and($enums['StockTakeStatus'])->toContain('review', 'approved', 'cancelled')
        ->and($enums['StockTakeScope'])->toContain('productList')
        ->and($enums['GoodsReceiptStatus'])->toContain('draft', 'posted', 'cancelled')
        ->and($enums['PurchaseReturnStatus'])->toContain('draft', 'sent', 'credited', 'cancelled')
        ->and($enums['PurchaseReturnReason'])->toContain('other');

    foreach (['StockTakeOrigin', 'GoodsReceiptOrigin', 'PurchaseReturnOrigin'] as $origin) {
        expect($enums[$origin])->toContain('headOffice');
    }

    expect(array_map(fn (StockDraftKind $k) => $k->value, StockDraftKind::cases()))->toHaveCount(4);
});
