<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory;

use Afiqiqmal\MalaysiaStatutory\Exceptions\RatesUnavailableException;

/**
 * The rate tables of one scheme that are in force on a date, read from data/{scheme}/{first day}/{table}.csv.
 *
 * @internal
 */
final class Rates
{
    /** @var array<string, list<array<string, string>>> rows by file, read once per process */
    private static array $files = [];

    private function __construct(private readonly string $folder, public readonly string $from) {}

    /**
     * @param string $date Y-m-d
     */
    public static function of(string $scheme, string $date): self
    {
        $folder = dirname(__DIR__) . "/data/{$scheme}";
        $versions = array_values(array_filter(scandir($folder) ?: [], fn (string $name): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $name) === 1));
        $started = array_filter($versions, fn (string $from): bool => $from <= $date);

        if ($started === []) {
            throw new RatesUnavailableException(sprintf('No %s rates for %s: the earliest start on %s.', strtoupper($scheme), $date, min($versions)));
        }

        $from = max($started);

        return new self("{$folder}/{$from}", $from);
    }

    /**
     * The one row with this value.
     *
     * @return array<string, string>
     */
    public function row(string $table, string $column, string $value): array
    {
        foreach ($this->rows($table) as $row) {
            if ($row[$column] === $value) {
                return $row;
            }
        }

        throw new RatesUnavailableException("The {$table} table has no {$value}.");
    }

    /**
     * The band an amount falls in: above its lower edge and up to its upper edge. An empty edge is open.
     *
     * @param array<string, string> $match
     * @return array<string, string>|null
     */
    public function band(string $table, int $amount, string $over, string $upTo, array $match = []): ?array
    {
        foreach ($this->rows($table) as $row) {
            if (array_intersect_key($row, $match) === $match && ($row[$over] === '' || $amount > (int) $row[$over]) && ($row[$upTo] === '' || $amount <= (int) $row[$upTo])) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, string>>
     */
    private function rows(string $table): array
    {
        return self::$files["{$this->folder}/{$table}.csv"] ??= self::read("{$this->folder}/{$table}.csv");
    }

    /**
     * @return list<array<string, string>>
     */
    private static function read(string $path): array
    {
        $file = fopen($path, 'r') ?: throw new RatesUnavailableException("The rate file {$path} cannot be read.");
        $names = fgetcsv($file, null, ',', '"', '');
        $rows = [];

        while (($cells = fgetcsv($file, null, ',', '"', '')) !== false) {
            $rows[] = array_combine($names, $cells);
        }

        fclose($file);

        return $rows;
    }
}
