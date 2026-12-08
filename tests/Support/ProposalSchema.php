<?php

namespace Tests\Support;

use Opis\JsonSchema\CompliantValidator;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;

/**
 * JSON Schema validation against contract proposal `docs/contracts/proposals/pda-stock-drafts` (draft 2020-12, opis in
 * spec-compliant mode), or another proposal folder with `errorsIn()` (product-images). The proposal's drafted-entity schemas `$ref` the v1.4.1 entity schemas by relative path, so
 * the whole `docs/contracts` folder is registered under one prefix.
 *
 *     ProposalSchema::payloadErrors($change['payload'], 'StockTake');   // [] when valid
 */
final class ProposalSchema
{
    private const PREFIX = 'https://contracts.sspos.test/';

    public const DIR = 'proposals/pda-stock-drafts';

    /** The till team's answer to the proposal (2026-12-07): their schemas, enums, ownership and samples. */
    public const TILL_ANSWER = self::DIR.'/till-answer-2026-12-07';

    private static ?CompliantValidator $validator = null;

    public static function path(string $file = ''): string
    {
        return dirname(__DIR__, 2).'/docs/contracts/'.self::DIR.($file === '' ? '' : '/'.$file);
    }

    /** The proposal schema a pulled entity's payload must match. */
    public static function schemaFor(string $entity): string
    {
        return $entity === 'StockAdjustmentDraft' ? 'schemas/StockAdjustmentDraft.schema.json' : "schemas/{$entity}.hubDrafted.schema.json";
    }

    /**
     * @return list<string>
     */
    public static function payloadErrors(mixed $payload, string $entity): array
    {
        return self::errors($payload, self::schemaFor($entity));
    }

    /**
     * The till's own schema (its answer pack) for a pulled entity's payload.
     *
     * @return list<string>
     */
    public static function tillErrors(mixed $payload, string $entity): array
    {
        // Their schemas carry the same `$id` as the v1.4.1 ones, so each gets a validator of its own.
        $file = dirname(__DIR__, 2).'/docs/contracts/'.self::TILL_ANSWER."/schemas/entities/{$entity}.schema.json";

        if (! is_file($file)) {
            return ["till schema {$entity} does not exist"];
        }

        $validator = (new CompliantValidator)->setMaxErrors(20)->setStopAtFirstError(false);
        $result = $validator->validate(ContractSchema::objects($payload), (string) file_get_contents($file));

        return $result->isValid() ? [] : self::format($result->error());
    }

    /**
     * @param  string  $schema  path under the proposal folder
     * @return list<string>
     */
    public static function errors(mixed $data, string $schema): array
    {
        return self::errorsIn(self::DIR, $data, $schema);
    }

    /**
     * The same against another proposal folder (e.g. `proposals/product-images`).
     *
     * @param  string  $schema  path under that folder
     * @return list<string>
     */
    public static function errorsIn(string $dir, mixed $data, string $schema): array
    {
        if (! is_file(dirname(__DIR__, 2).'/docs/contracts/'.$dir.'/'.$schema)) {
            return ["schema {$dir}/{$schema} does not exist"];
        }

        $result = self::validator()->validate(ContractSchema::objects($data), self::PREFIX.$dir.'/'.$schema);

        return $result->isValid() ? [] : self::format($result->error());
    }

    /**
     * @return list<string>
     */
    private static function format(ValidationError $error): array
    {
        $errors = [];

        foreach ((new ErrorFormatter)->format($error, true) as $path => $messages) {
            foreach ((array) $messages as $message) {
                $errors[] = $path.': '.$message;
            }
        }

        return $errors;
    }

    private static function validator(): CompliantValidator
    {
        if (self::$validator === null) {
            self::$validator = new CompliantValidator;
            self::$validator->setMaxErrors(20)->setStopAtFirstError(false);
            self::$validator->resolver()?->registerPrefix(self::PREFIX, dirname(__DIR__, 2).'/docs/contracts/');
        }

        return self::$validator;
    }
}
