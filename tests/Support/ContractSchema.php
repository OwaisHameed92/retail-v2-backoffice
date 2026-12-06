<?php

namespace Tests\Support;

use App\Domain\Sync\Support\PullPayload;
use App\Domain\TillData\EntityRegistry;
use Opis\JsonSchema\CompliantValidator;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use stdClass;

/**
 * JSON Schema (draft 2020-12) validation against the EPOS contract (module 2.6; the till 0.1.85 pack since W1, a
 * superset of v1.4.1), with opis/json-schema in spec-compliant mode. Every schema is loaded by its path under
 * `docs/web-portal-api/`, so the licensing schemas' relative `$ref`s (`common.schema.json#/$defs/…`,
 * `../../schemas/error-reply.schema.json`) resolve across files.
 *
 *     ContractSchema::errors($data, 'schemas/push-reply.schema.json');            // [] when valid
 *     ContractSchema::errors($data, 'licensing/schemas/validate-reply.schema.json');
 *     ContractSchema::pullErrors($reply);   // pull-reply + every payload against schemas/entities/<entity>
 *
 * Data may be decoded arrays or objects; it is re-read as JSON objects so `{}` and `[]` stay apart.
 */
final class ContractSchema
{
    /** The current pack (till 0.1.85, W1): a superset of v1.4.1, so an older till's rows validate too. */
    public const ROOT = 'docs/contracts/portal-api-0.1.85/docs/web-portal-api';

    /**
     * The salon pack (W2, the till's unreleased `feat/salon-barber` branch): overlays ROOT. An entity schema it carries
     * (the 41 Salon* tables, and its supersets of CashMovement and Consent) is used instead of ROOT's; its own
     * `salon/schemas/*` are checked with salonErrors().
     */
    public const SALON = 'docs/contracts/salon-barber-2026-11-08/docs/web-portal-api';

    /**
     * The dry cleaner pack (D1, till 0.1.89+; the 2026-12-03 copy, D5a: plus DryCleanPortalRequest): overlays SALON.
     * Its 29 DryClean* entity schemas are used for those entities; dryCleanerErrors() checks against its own copy.
     */
    public const DRYCLEANER = 'docs/contracts/drycleaner-2026-12-03/docs/web-portal-api';

    private const PREFIX = 'https://contract.sspos.test/';

    private const SALON_PREFIX = 'https://contract-salon.sspos.test/';

    private const DRYCLEANER_PREFIX = 'https://contract-drycleaner.sspos.test/';

    private static ?CompliantValidator $validator = null;

    /** @var array<string, stdClass> entity => its schema with derived members optional */
    private static array $relaxed = [];

    /** @var array<string, true> md5 of pull changes that passed {@see changeErrors()} */
    private static array $validChanges = [];

    public static function dir(string $path = ''): string
    {
        // Not base_path(): datasets list the samples before the application boots.
        return dirname(__DIR__, 2).'/'.self::ROOT.($path === '' ? '' : '/'.$path);
    }

    public static function salonDir(string $path = ''): string
    {
        return dirname(__DIR__, 2).'/'.self::SALON.($path === '' ? '' : '/'.$path);
    }

    public static function dryCleanerDir(string $path = ''): string
    {
        return dirname(__DIR__, 2).'/'.self::DRYCLEANER.($path === '' ? '' : '/'.$path);
    }

    /**
     * Against the dry cleaner pack's own copy (`schemas/entities/DryCleanTicket.schema.json`).
     *
     * @return list<string>
     */
    public static function dryCleanerErrors(mixed $data, string $schema): array
    {
        if (! is_file(self::dryCleanerDir($schema))) {
            return ["dry cleaner schema {$schema} does not exist"];
        }

        $result = self::validator()->validate(self::objects($data), self::DRYCLEANER_PREFIX.$schema);

        return $result->isValid() ? [] : self::format($result->error());
    }

    /**
     * Against the salon pack's own copy (`salon/schemas/heartbeat.schema.json`, `schemas/entities/SalonTip.schema.json`).
     *
     * @return list<string>
     */
    public static function salonErrors(mixed $data, string $schema): array
    {
        if (! is_file(self::salonDir($schema))) {
            return ["salon schema {$schema} does not exist"];
        }

        $result = self::validator()->validate(self::objects($data), self::SALON_PREFIX.$schema);

        return $result->isValid() ? [] : self::format($result->error());
    }

    /**
     * @param  string  $schema  path under docs/web-portal-api, e.g. `schemas/hello-reply.schema.json`
     * @return list<string> errors, empty when valid
     */
    public static function errors(mixed $data, string $schema): array
    {
        if (! is_file(self::dir($schema))) {
            return ["schema {$schema} does not exist"];
        }

        $result = self::validator()->validate(self::objects($data), self::PREFIX.$schema);

        return $result->isValid() ? [] : self::format($result->error());
    }

    /**
     * A pull reply: the envelope schema, then each row's payload against its entity schema (§5, §13).
     *
     * @return list<string>
     */
    public static function pullErrors(mixed $reply): array
    {
        $reply = self::objects($reply);
        $errors = self::errors($reply, 'schemas/pull-reply.schema.json');

        foreach ($reply instanceof stdClass && is_array($reply->changes ?? null) ? $reply->changes : [] as $i => $change) {
            // The same row in a later page or a repeated pull was already checked: the result cannot differ.
            $key = md5((string) json_encode($change, JSON_PRESERVE_ZERO_FRACTION));

            if (! isset(self::$validChanges[$key])) {
                $changeErrors = self::changeErrors($change, "changes[{$i}]", derivedOptional: true);
                $errors = [...$errors, ...$changeErrors];

                if ($changeErrors === []) {
                    self::$validChanges = count(self::$validChanges) >= 50_000 ? [] : self::$validChanges;
                    self::$validChanges[$key] = true;
                }
            }

            // ANSWERS-2026-09-30-portal point 1: a keyed row always carries its payload, `D` included (the till
            // finds its row by the payload's keys).
            if ($change instanceof stdClass && in_array($change->entity ?? null, ['Setting', 'RolePermission'], true) && ! (($change->payload ?? null) instanceof stdClass)) {
                $errors[] = "changes[{$i}]: {$change->entity} ".($change->op ?? '?').' without a payload';
            }
        }

        return $errors;
    }

    /**
     * One envelope (both directions): sync-change, and its payload against the entity's schema when it has one.
     *
     * @return list<string>
     */
    public static function changeErrors(mixed $change, string $at = 'change', bool $derivedOptional = false): array
    {
        $change = self::objects($change);
        $errors = array_map(fn ($e) => "{$at}: {$e}", self::errors($change, 'schemas/sync-change.schema.json'));
        $entity = $change instanceof stdClass && is_string($change->entity ?? null) ? $change->entity : null;

        // §12: a WebOrder (portal → till message, no table) has its own schema.
        if ($entity === 'WebOrder' && ($change->payload ?? null) !== null) {
            foreach (self::errors($change->payload, 'schemas/web-order.schema.json') as $error) {
                $errors[] = "{$at} WebOrder payload: {$error}";
            }
        } elseif ($entity !== null && ($change->payload ?? null) !== null && preg_match('/^[A-Za-z]+$/', $entity) === 1
            && self::entitySchemaFile($entity) !== null) {
            $payloadErrors = match (true) {
                $derivedOptional => self::withoutDerivedErrors($change->payload, $entity),
                is_file(self::dryCleanerDir("schemas/entities/{$entity}.schema.json")) => self::dryCleanerErrors($change->payload, "schemas/entities/{$entity}.schema.json"),
                is_file(self::salonDir("schemas/entities/{$entity}.schema.json")) => self::salonErrors($change->payload, "schemas/entities/{$entity}.schema.json"),
                default => self::errors($change->payload, "schemas/entities/{$entity}.schema.json"),
            };

            foreach ($payloadErrors as $error) {
                $errors[] = "{$at} {$entity} payload: {$error}";
            }
        }

        return $errors;
    }

    /**
     * A payload the portal sends: the entity schema with the members the till computes (Money objects, navigation
     * collections, status flags: EntityRegistry `derived`) made optional, because contract §6 says derived members
     * "may appear; the till ignores them when reading" and the portal does not store them (docs/DECISIONS.md).
     * Every member that is sent is still checked against its schema.
     *
     * @return list<string>
     */
    public static function withoutDerivedErrors(mixed $payload, string $entity): array
    {
        if (! isset(self::$relaxed[$entity])) {
            $schema = json_decode((string) file_get_contents((string) self::entitySchemaFile($entity)), false, 512, JSON_THROW_ON_ERROR);
            // Members the portal leaves out (ANSWERS-2026-09-29-b A.1, 2026-10-06 Q1/Q3: a missing member keeps the till's value).
            $derived = [...(EntityRegistry::has($entity) ? EntityRegistry::get($entity)->derived : []), ...PullPayload::omittable($entity)];
            unset($schema->{'$id'});
            $schema->required = array_values(array_diff($schema->required ?? [], $derived));
            self::$relaxed[$entity] = $schema;
        }

        $result = self::validator()->validate(self::objects($payload), self::$relaxed[$entity]);

        return $result->isValid() ? [] : self::format($result->error());
    }

    /** An entity's schema file: the dry cleaner pack's, else the salon pack's, else ROOT's; null when none has it. */
    public static function entitySchemaFile(string $entity): ?string
    {
        foreach ([self::dryCleanerDir("schemas/entities/{$entity}.schema.json"), self::salonDir("schemas/entities/{$entity}.schema.json"), self::dir("schemas/entities/{$entity}.schema.json")] as $file) {
            if (is_file($file)) {
                return $file;
            }
        }

        return null;
    }

    /** Decoded JSON as objects (json_decode($json) style), whatever shape it came in. */
    public static function objects(mixed $data): mixed
    {
        if ($data instanceof stdClass || is_scalar($data) || $data === null) {
            return $data;
        }

        return json_decode((string) json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), false, 512, JSON_THROW_ON_ERROR);
    }

    private static function validator(): CompliantValidator
    {
        if (self::$validator === null) {
            self::$validator = new CompliantValidator;
            self::$validator->setMaxErrors(20)->setStopAtFirstError(false);
            self::$validator->resolver()?->registerPrefix(self::PREFIX, self::dir());
            self::$validator->resolver()?->registerPrefix(self::SALON_PREFIX, self::salonDir());
            self::$validator->resolver()?->registerPrefix(self::DRYCLEANER_PREFIX, self::dryCleanerDir());
        }

        return self::$validator;
    }

    /**
     * @return list<string>
     */
    private static function format(?ValidationError $error): array
    {
        if ($error === null) {
            return ['invalid'];
        }

        $errors = [];

        foreach ((new ErrorFormatter)->format($error, true) as $path => $messages) {
            foreach ((array) $messages as $message) {
                $errors[] = '$'.($path === '/' ? '' : str_replace('/', '.', (string) $path)).': '.$message;
            }
        }

        return $errors;
    }
}
