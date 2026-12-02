<?php

namespace Tests\Feature\Sync;

use App\Domain\TillData\EntityRegistry;
use App\Domain\TillData\Sync\SyncRowIds;
use Tests\Feature\TillData\TillFixtures;

/**
 * Dry cleaner pack rows (D1, docs/contracts/drycleaner-2026-12-02) as a Leeds till pushes them: every required member
 * of the DryClean* schemas (built on PullTestHelpers::payload), the shop's own branchId, the pack's samples
 * (`drycleaner/samples/`), and keyed Setting / RolePermission rows.
 */
final class DryCleanerRows
{
    /** @return list<string> every stored DryClean* entity (the 28 of the pack) */
    public static function entities(): array
    {
        return array_values(array_filter(EntityRegistry::names(), fn (string $e) => str_starts_with($e, 'DryClean')));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function payload(string $entity, string $id, array $overrides = [], string $branch = TillFixtures::LEEDS): array
    {
        $scope = EntityRegistry::get($entity)->hasScopeColumn('branch_id') ? ['branchId' => $branch] : [];

        return PullTestHelpers::payload($entity, $id, [...$scope, 'isDeleted' => false, 'domainEvents' => [], ...$overrides]);
    }

    /**
     * @param  array<string, mixed>  $overrides  payload members
     * @param  array<string, mixed>  $envelope  envelope members
     * @return array<string, mixed>
     */
    public static function envelope(string $entity, string $id, int $seq, array $overrides = [], array $envelope = [], string $branch = TillFixtures::LEEDS): array
    {
        return [...TillFixtures::envelope($entity, self::payload($entity, $id, $overrides, $branch), $seq), ...$envelope];
    }

    /** A ULID-shaped id for test row $n of an entity. */
    public static function id(string $entity, int $n = 1): string
    {
        return '01KBDA'.strtoupper(substr(md5($entity), 0, 12)).str_pad((string) $n, 8, '0', STR_PAD_LEFT);
    }

    /**
     * A file of the pack's `drycleaner/samples/` folder, decoded.
     *
     * @return array<mixed>
     */
    public static function sample(string $file): array
    {
        return json_decode((string) file_get_contents(base_path(TillFixtures::DRYCLEANER."/drycleaner/samples/{$file}")), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * A Setting row (keyed, §10.3) of a shop, as its till pushes it.
     *
     * @return array<string, mixed>
     */
    public static function setting(string $key, string $value, int $seq, string $scope = 'branch', string $branch = TillFixtures::LEEDS): array
    {
        $scopeId = $scope === 'company' ? TillFixtures::COMPANY : $branch;
        $payload = ['scope' => $scope, 'scopeId' => $scopeId, 'key' => $key, 'value' => $value, 'updatedAt' => '2026-12-01T09:00:00Z'];

        return [
            'seq' => $seq, 'entity' => 'Setting', 'entityId' => SyncRowIds::setting($scope, $scopeId, $key),
            'op' => 'I', 'version' => $seq, 'companyId' => TillFixtures::COMPANY, 'branchId' => $branch, 'registerId' => '',
            'at' => $payload['updatedAt'], 'payload' => $payload, 'key' => "Setting:{$key}:{$seq}",
        ];
    }

    /**
     * A RolePermission grant (keyed, §10.3).
     *
     * @return array<string, mixed>
     */
    public static function right(string $roleId, string $key, int $seq, string $branch = TillFixtures::LEEDS): array
    {
        return [
            'seq' => $seq, 'entity' => 'RolePermission', 'entityId' => SyncRowIds::rolePermission($roleId, $key), 'op' => 'I', 'version' => $seq,
            'companyId' => TillFixtures::COMPANY, 'branchId' => $branch, 'registerId' => '', 'at' => '2026-12-01T09:00:00Z',
            'payload' => ['roleId' => $roleId, 'permissionKey' => $key], 'key' => "RolePermission:{$seq}",
        ];
    }

    /** Turns a shop into a dry cleaner the way its till's wizard does (README §2). */
    public static function switchOn(int $seq, string $branch = TillFixtures::LEEDS): array
    {
        return self::setting('vertical.drycleaner', 'true', $seq, 'branch', $branch);
    }
}
