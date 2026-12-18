<?php

namespace App\Http\Requests\App;

use App\Http\Requests\App\Setup\CompanyWideWriteRequest;

/**
 * The products list's "Shops" action (owner 2026-12-18): `every` true = every shop, else `shop_ids` (one or more of
 * the business's shops; SetProductShops checks they are). The list's filters come in the query string.
 */
class ProductShopsRequest extends CompanyWideWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'every' => ['required', 'boolean'],
            'shop_ids' => ['exclude_if:every,true', 'required', 'array', 'min:1', 'max:200'],
            'shop_ids.*' => ['string', 'size:26', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['shop_ids.required' => 'Choose at least one shop, or "Every shop".', 'shop_ids.min' => 'Choose at least one shop, or "Every shop".'];
    }

    /**
     * @return list<string>|null null = every shop
     */
    public function shopIds(): ?array
    {
        return $this->boolean('every') ? null : array_values(array_map('strval', (array) $this->validated('shop_ids', [])));
    }
}
