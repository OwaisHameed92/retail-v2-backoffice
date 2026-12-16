<?php

namespace App\Domain\Handheld\Actions;

use App\Domain\Catalogue\Actions\ArchiveProduct;
use App\Domain\Catalogue\Actions\RestoreProduct;
use App\Domain\Handheld\Models\HandheldUser;
use App\Domain\Shared\Exceptions\ApiException;
use App\Domain\TillData\Models\Product;

/**
 * `POST /api/pda/products/{id}/archive` and `/restore` (owner 2026-12-16, docs/pda-api.md §2.4): the handheld's
 * "delete" is the portal's archive (ArchiveProduct): the row is never deleted, as past sales, stock and orders still
 * point at it; tills stop offering it at their next sync and it can be restored. Audited as the handheld user. Only
 * with `can_manage_products`. Archiving an archived product (or restoring an active one) changes nothing.
 */
final class SetHandheldProductArchived
{
    public function __construct(private readonly ArchiveProduct $archive, private readonly RestoreProduct $restore) {}

    /**
     * @return bool whether anything changed
     *
     * @throws ApiException
     */
    public function handle(HandheldUser $user, Product $product, bool $archived): bool
    {
        SaveHandheldProduct::allowed($user);

        $before = (int) $product->row_version;
        $archived ? $this->archive->handle($product) : $this->restore->handle($product);

        return (int) $product->row_version !== $before;
    }
}
