<?php

namespace App\Domain\DryCleaning\Reports;

use App\Domain\DryCleaning\Support\DryCleanerShops;
use App\Domain\Reporting\Reports\ReportOptions;
use App\Domain\Reporting\Reports\ReportResult;
use App\Domain\Reporting\Support\TradingDay;
use App\Domain\Tenancy\Models\Branch;
use Illuminate\Database\Query\Builder;

/**
 * The shops a Dry cleaning report reads (D4, PORTAL-ADMIN §3.10): the shop picked in the top bar (a one-shop user's
 * own, always) when it is a dry cleaner, else every dry cleaner shop of the business. A picked shop that is not a dry
 * cleaner shows no dry cleaning figures at all (§1: "no … report … or word"). The till filter does not apply: dry
 * cleaning rows are the shop's, not one till's.
 */
final readonly class DryCleaningReportShops
{
    /**
     * @param  array<string, string>  $shops  id => name, the dry cleaner shops read
     */
    private function __construct(
        public string $companyId,
        public array $shops,
        public ?string $notDryCleaner,
        public bool $picked,
    ) {}

    public static function for(ReportOptions $options): self
    {
        $company = $options->companyId();
        $ids = DryCleanerShops::branchIds($company);
        $picked = $options->window->branchId;

        if ($picked !== null && ! in_array($picked, $ids, true)) {
            return new self($company, [], (string) (Branch::query()->whereKey($picked)->value('name') ?? 'This shop'), true);
        }

        $ids = $picked !== null ? [$picked] : $ids;
        $names = Branch::query()->withTrashed()->whereKey($ids)->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();

        return new self($company, $names, null, $picked !== null);
    }

    /** The report for a picked shop that is not a dry cleaner. */
    public function unavailable(): ?ReportResult
    {
        return $this->notDryCleaner === null ? null : new ReportResult([], [], null, [
            "{$this->notDryCleaner} is not a dry cleaner shop. Pick a dry cleaner shop, or All shops, in the top bar.",
        ], false, 'Not a dry cleaner shop');
    }

    /** More than one shop read: tables show a Shop column. */
    public function many(): bool
    {
        return ! $this->picked && count($this->shops) > 1;
    }

    public function name(?string $branchId): ?string
    {
        return $branchId !== null ? ($this->shops[$branchId] ?? null) : null;
    }

    /** Narrow a query on a till table (alias given) to the company and these shops. */
    public function apply(Builder $query, string $alias): Builder
    {
        return $query->where("{$alias}.company_id", $this->companyId)->whereIn("{$alias}.branch_id", array_keys($this->shops))->whereNull("{$alias}.deleted_at");
    }

    /**
     * The report's local days as a UTC window [start, end), as the till tables store times.
     *
     * @return array{0: string, 1: string}
     */
    public static function window(ReportOptions $options): array
    {
        $scope = $options->scope();

        return [
            TradingDay::window($scope->from->toDateString())[0]->format('Y-m-d H:i:s'),
            TradingDay::window($scope->to->toDateString())[1]->format('Y-m-d H:i:s'),
        ];
    }
}
