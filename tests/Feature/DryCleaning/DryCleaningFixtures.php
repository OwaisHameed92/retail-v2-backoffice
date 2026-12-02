<?php

namespace Tests\Feature\DryCleaning;

use App\Domain\Shared\Support\Ulid;
use App\Domain\Tenancy\Enums\BusinessType;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Sync\SyncRowIds;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Dry Cleaner D2 test rows, written straight into the tables a dry cleaner's till push fills (till_settings for the
 * shop's switch, customer_orders, dry_clean_*). "Now" is Wednesday 2 Dec 2026 10:00 UTC (GMT, so London = UTC).
 */
final class DryCleaningFixtures
{
    public const NOW = '2026-12-02 10:00:00';

    /** @return array{0: Company, 1: Branch, 2: Branch, 3: Branch} a business: Leeds and York dry cleaners, Bradford a grocery */
    public static function business(string $name = 'Wilthorpe Cleaners'): array
    {
        $company = Company::factory()->create(['name' => $name, 'business_type' => BusinessType::DryCleaner]);
        $code = fn (string $s) => strtoupper(substr(md5($name.$s), 0, 3));
        $leeds = Branch::factory()->forCompany($company)->create(['name' => 'Leeds', 'code' => $code('L')]);
        $york = Branch::factory()->forCompany($company)->create(['name' => 'York', 'code' => $code('Y')]);
        $bradford = Branch::factory()->forCompany($company)->create(['name' => 'Bradford', 'code' => $code('B')]);
        self::setting($company, $leeds, 'vertical.drycleaner', 'true');
        self::setting($company, $york, 'vertical.drycleaner', 'true');

        return [$company, $leeds, $york, $bradford];
    }

    public static function setting(Company $company, Branch $shop, string $key, string $value): void
    {
        DB::table('till_settings')->insert([
            'id' => SyncRowIds::setting('branch', $shop->id, $key), 'company_id' => $company->id, 'scope' => 'branch', 'scope_id' => $shop->id,
            'setting_key' => $key, 'value' => $value, 'row_version' => 1, 'created_at' => '2026-11-01 09:00:00', 'updated_at' => '2026-11-01 09:00:00',
        ]);
    }

    public static function member(Company $company, CompanyRole $role, ?Branch $shop = null): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user->id, ['role' => $role->value, 'is_active' => true, 'branch_id' => $shop?->id]);

        return $user;
    }

    /**
     * A ticket and its customer order (same id). `$total` / `$paid` are the order's money.
     *
     * @param  array<string, mixed>  $columns
     */
    public static function ticket(Company $company, Branch $shop, int $no, array $columns = [], string $total = '20.00', string $paid = '0.00'): string
    {
        $id = Ulid::new();
        DB::table('customer_orders')->insert([
            'id' => $id, 'company_id' => $company->id, 'branch_id' => $shop->id, 'reference' => "DC{$shop->code}{$no}", 'token' => (string) $no,
            'status' => 'ordered', 'goods_total' => $total, 'paid_total' => $paid, 'source' => 'till', 'external_provider' => 'drycleaning',
            'row_version' => 1, 'created_at' => '2026-11-30 09:00:00', 'updated_at' => '2026-11-30 09:00:00',
        ]);
        DB::table('dry_clean_tickets')->insert([
            'id' => $id, 'company_id' => $company->id, 'branch_id' => $shop->id, 'customer_order_id' => $id, 'customer_name' => 'Sample Customer',
            'customer_phone' => '07700 900101', 'ticket_no' => $no, 'barcode' => "DC{$shop->code}{$no}", 'status' => 'inProgress',
            'dropped_at' => '2026-11-30 09:00:00', 'ready_at' => '2026-12-03 17:00:00', 'pieces_count' => 1, 'is_open' => true,
            'row_version' => 1, 'created_at' => '2026-11-30 09:00:00', 'updated_at' => '2026-11-30 09:00:00', ...$columns,
        ]);

        return $id;
    }

    /** @param array<string, mixed> $columns */
    public static function row(string $table, Company $company, Branch $shop, array $columns): string
    {
        $id = Ulid::new();
        DB::table($table)->insert([
            'id' => $id, 'company_id' => $company->id, 'branch_id' => $shop->id, 'row_version' => 1,
            'created_at' => '2026-11-30 09:00:00', 'updated_at' => '2026-11-30 09:00:00', ...$columns,
        ]);

        return $id;
    }

    /** @param array<string, mixed> $columns */
    public static function piece(Company $company, Branch $shop, string $ticket, int $no, array $columns = []): string
    {
        return self::row('dry_clean_pieces', $company, $shop, [
            'ticket_id' => $ticket, 'piece_no' => $no, 'item_no' => $no, 'piece_in_item' => 1, 'pieces_in_item' => 1, 'description' => 'Shirt',
            'service' => 'laundry', 'price' => '3.50', 'stage' => 'received', 'tag_barcode' => "TAG{$no}-{$ticket}", ...$columns,
        ]);
    }
}
