<?php

namespace App\Http\Requests\Api\Pda;

use App\Domain\Shared\Country\LocalText;
use App\Domain\Shared\Country\MoneyFormat;
use App\Domain\Shared\Country\TillProfile;
use App\Domain\TillData\Enums\AgeRule;
use App\Domain\TillData\Enums\UnitType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /api/pda/products` (add) and `PUT /api/pda/products/{id}` (edit the details) — docs/pda-api.md §2.4. Formats
 * only, with the product form's limits; SaveHandheldProduct checks the business's data (department, category, VAT
 * rate, barcodes on other products, a product code already used).
 *
 * Add: `product_name`, `department_id`, `category_id` and `retail` are required; `barcodes` is the list of barcodes
 * (the first is the main one). Edit: send only what changes; prices go through the price / cost calls, and barcodes
 * through `add_barcodes` / `remove_barcodes` (so a case or pack barcode the app does not show is never lost).
 * Strings are trimmed; an empty string is "none". Money: a JSON number or a string, never an exponent.
 */
class PdaProductRequest extends FormRequest
{
    private const COST = 'regex:/^\d{1,8}(\.\d{1,4})?$/';

    private const BARCODE = ['string', 'max:50', 'regex:/^[0-9A-Za-z\-]+$/', 'distinct:ignore_case'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach ($this->all() as $key => $value) {
            $clean[$key] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }

        foreach (['barcodes', 'add_barcodes', 'remove_barcodes'] as $list) {
            if (is_array($clean[$list] ?? null)) {
                $clean[$list] = array_map(fn ($b) => is_string($b) ? trim($b) : $b, $clean[$list]);
            }
        }

        $this->replace($clean);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $adding = $this->isMethod('post');
        $required = $adding ? 'required' : 'sometimes';

        return [
            'product_name' => [$required, 'string', 'max:255'],
            'product_code' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'department_id' => [$required, 'string', 'size:26'],
            'category_id' => [$required, 'string', 'size:26'],
            'sub_category_id' => ['nullable', 'string', 'size:26'],
            'vat_rate_id' => [$adding ? 'nullable' : 'sometimes', 'string', 'size:26'],
            'unit_type' => [$adding ? 'nullable' : 'sometimes', Rule::enum(UnitType::class)],
            'unit_code' => [$adding ? 'nullable' : 'sometimes', 'string', 'max:20'],
            'is_weighed' => ['sometimes', 'boolean'],
            'age_rule' => [$adding ? 'nullable' : 'sometimes', Rule::enum(AgeRule::class)],
            'track_stock' => ['sometimes', 'boolean'],
            ...($adding ? [
                'retail' => ['required', TillProfile::priceRule()],
                'cost' => ['nullable', self::COST],
                'barcodes' => ['nullable', 'array', 'max:20'],
                'barcodes.*' => ['required', ...self::BARCODE],
            ] : [
                'retail' => ['prohibited'],
                'cost' => ['prohibited'],
                'barcodes' => ['prohibited'],
                'add_barcodes' => ['nullable', 'array', 'max:20'],
                'add_barcodes.*' => ['required', ...self::BARCODE],
                'remove_barcodes' => ['nullable', 'array', 'max:20'],
                'remove_barcodes.*' => ['required', 'string', 'max:50'],
            ]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'retail.regex' => LocalText::currency('Enter a price in pounds, like 1.25, up to '.MoneyFormat::format(TillProfile::priceMax()).'.'),
            'cost.regex' => LocalText::currency('Enter the cost in pounds, with up to 4 decimal places, like 0.9800.'),
            'retail.prohibited' => 'Change the price with PUT /api/pda/products/{id}/price.',
            'cost.prohibited' => 'Change the cost with PUT /api/pda/products/{id}/cost.',
            'barcodes.prohibited' => 'Use add_barcodes and remove_barcodes to change a product\'s barcodes.',
            'barcodes.*.regex' => 'A barcode is letters, digits and dashes only.',
            'barcodes.*.distinct' => 'This barcode is listed twice.',
            'add_barcodes.*.regex' => 'A barcode is letters, digits and dashes only.',
            'add_barcodes.*.distinct' => 'This barcode is listed twice.',
            'department_id.required' => 'Choose a department.',
            'category_id.required' => 'Choose a category.',
        ];
    }

    /**
     * The validated input, as the request named it.
     *
     * @return array<string, mixed>
     */
    public function product(): array
    {
        $data = $this->validated();

        foreach (['retail', 'cost'] as $money) {
            if (isset($data[$money])) {
                $data[$money] = (string) $data[$money];
            }
        }

        foreach (['barcodes', 'add_barcodes', 'remove_barcodes'] as $list) {
            if (isset($data[$list])) {
                $data[$list] = array_values(array_map('strval', $data[$list]));
            }
        }

        return $data;
    }
}
