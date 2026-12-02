<?php

namespace App\Domain\TillData\Generator;

use RuntimeException;

/**
 * The contract folders the generator reads (definitions.php `contract` plus its `overlays`, in order).
 *
 * An overlay is a pack that only adds to the released contract (W2: the salon pack from the till's
 * `feat/salon-barber` branch; D1: the dry cleaner pack of till 0.1.89+). Its files win over the contract's and over
 * earlier overlays': a schema or sample it carries replaces the earlier copy (the shared files it changed are
 * supersets), and every file it lacks is read from the overlay before it, then the contract.
 */
final class ContractFiles
{
    /** @var list<string> */
    private readonly array $overlays;

    /**
     * @param  list<string>|string|null  $overlays  folders relative to the project, oldest first (the last one wins)
     */
    public function __construct(private readonly string $basePath, private readonly string $contract, array|string|null $overlays = null)
    {
        $this->overlays = array_values(array_filter((array) $overlays));
    }

    /** The folder a file is read from (relative to the project): the latest overlay's copy when one has it. */
    public function sourceOf(string $relative): string
    {
        foreach (array_reverse($this->overlays) as $overlay) {
            if (is_file($this->basePath.'/'.$overlay.'/'.$relative)) {
                return $overlay;
            }
        }

        return $this->contract;
    }

    /** The folder an entity's schema is read from. */
    public function schemaSource(string $entity): string
    {
        return $this->sourceOf("schemas/entities/{$entity}.schema.json");
    }

    /** What the generated files say they came from: the contract, plus each overlay. */
    public function label(): string
    {
        return implode("\n * + ", [$this->contract, ...$this->overlays]);
    }

    /**
     * Entity name => schema file path, sorted by name; the latest overlay's schema wins.
     *
     * @return array<string, string>
     */
    public function entitySchemas(): array
    {
        $files = [];

        foreach ([$this->contract, ...$this->overlays] as $folder) {
            foreach (glob($this->basePath.'/'.$folder.'/schemas/entities/*.schema.json') ?: [] as $file) {
                $files[basename($file, '.schema.json')] = 'schemas/entities/'.basename($file);
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * @return array<string, mixed>
     */
    public function json(string $relative): array
    {
        $path = $this->basePath.'/'.$this->sourceOf($relative).'/'.$relative;
        $json = is_file($path) ? file_get_contents($path) : false;

        if ($json === false) {
            throw new RuntimeException("Cannot read {$path}.");
        }

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}
