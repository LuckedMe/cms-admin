<?php

declare(strict_types=1);

namespace App\Service\Csv;

use function fclose;
use function fgetcsv;
use function fopen;
use function fwrite;
use function preg_match;
use function rewind;
use function substr;

/**
 * Low-level helpers of the CSV export / import: the BOM, the formula guard and the parser.
 */
class CsvFormat
{
    public const string BOM = "\xEF\xBB\xBF";

    /**
     * A spreadsheet must not run a text cell as a formula.
     */
    public function guard(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
    }

    public function unguard(string $value): string
    {
        return preg_match('/^\'[=+\-@\t\r]/', $value) === 1 ? substr($value, 1) : $value;
    }

    /**
     * @return list<array<int, string|null>>
     */
    public function parse(string $content, string $delimiter, string $enclosure): array
    {
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $content);
        rewind($stream);

        $records = [];

        while (($record = fgetcsv($stream, null, $delimiter, $enclosure, '')) !== false) {
            $records[] = $record;
        }

        fclose($stream);

        return $records;
    }
}
