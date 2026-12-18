<?php

namespace App\Http\Requests\App;

/**
 * Starting a product CSV import: the shops its new products are sold in, as the products list's "Shops" action.
 * Without `every` (a one-shop business, or an older page) it is every shop, as before.
 */
class ProductImportApplyRequest extends ProductShopsRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('every')) {
            $this->merge(['every' => true]);
        }
    }
}
