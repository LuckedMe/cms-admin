<?php

declare(strict_types=1);

namespace App\Service\Faq;

use App\Admin\AbstractAdmin;
use App\DTO\Faq\FaqImportError;
use App\DTO\Faq\FaqImportFile;
use App\Entity\Faq\Faq;
use App\Entity\Faq\FaqItem;

use function array_combine;
use function array_count_values;
use function array_diff;
use function array_filter;
use function array_keys;
use function array_map;
use function array_shift;
use function count;
use function fclose;
use function fgetcsv;
use function file_get_contents;
use function fopen;
use function fputcsv;
use function fwrite;
use function implode;
use function in_array;
use function mb_check_encoding;
use function preg_match;
use function rewind;
use function spl_object_id;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * The CSV format of the FAQ items export / import. It does not know about the database.
 */
class FaqItemCsv
{
    public const array COLUMNS = ['slug', 'faq_title', 'position', 'active', 'question', 'answer'];

    // a row is found by these two: the FAQ by its slug, the question by its position in it
    private const array REQUIRED_COLUMNS = ['slug', 'position'];

    // columns with free text: a spreadsheet must not run them as formulas
    private const array TEXT_COLUMNS = ['faq_title', 'question', 'answer'];

    private const string BOM = "\xEF\xBB\xBF";

    /**
     * One row per question. A FAQ without questions gets one row with empty position, active, question and answer.
     *
     * @param iterable<Faq>     $faqs   in the order of the list
     * @param iterable<FaqItem> $items  grouped by FAQ, then by position
     * @param resource          $stream
     */
    public function write(iterable $faqs, iterable $items, $stream): void
    {
        $byFaq = [];

        foreach ($items as $item) {
            $byFaq[spl_object_id($item->getFaq())][] = $item;
        }

        fwrite($stream, self::BOM);
        $this->put($stream, self::COLUMNS);

        foreach ($faqs as $faq) {
            $slug  = (string) $faq->getSlug();
            $title = $this->guard((string) $faq->getTitle());

            if (!isset($byFaq[spl_object_id($faq)])) {
                $this->put($stream, [$slug, $title, '', '', '', '']);

                continue;
            }

            foreach ($byFaq[spl_object_id($faq)] as $item) {
                $this->put($stream, [
                    $slug,
                    $title,
                    $item->getPosition(),
                    $item->isActive() ? '1' : '0',
                    $this->guard((string) $item->getTitle()),
                    $this->guard((string) $item->getContent()),
                ]);
            }
        }
    }

    /**
     * @param resource $stream
     */
    private function put($stream, array $row): void
    {
        fputcsv($stream, $row, AbstractAdmin::CSV_DELIMITER, AbstractAdmin::CSV_ENCLOSURE, '');
    }

    public function read(
        string $path,
        string $delimiter = AbstractAdmin::CSV_DELIMITER,
        string $enclosure = AbstractAdmin::CSV_ENCLOSURE,
    ): FaqImportFile {
        if ($delimiter === $enclosure) {
            return $this->failed(null, 'SAME_CHARACTERS');
        }

        $content = (string) file_get_contents($path);

        if (!mb_check_encoding($content, 'UTF-8')) {
            return $this->failed(null, 'NOT_UTF8');
        }

        if (str_starts_with($content, self::BOM)) {
            $content = substr($content, strlen(self::BOM));
        }

        $records = $this->parse($content, $delimiter, $enclosure);
        $header  = array_map(static fn (?string $name) => trim((string) $name), array_shift($records) ?? []);

        if (!$records) {
            return $this->failed(null, 'EMPTY');
        }

        if ($unknown = array_diff($header, self::COLUMNS)) {
            return $this->failed(1, 'UNKNOWN_COLUMN', ['%COLUMNS%' => implode(', ', $unknown)]);
        }

        if ($missing = array_diff(self::REQUIRED_COLUMNS, $header)) {
            return $this->failed(1, 'MISSING_COLUMN', ['%COLUMNS%' => implode(', ', $missing)]);
        }

        if (count($repeated = array_count_values($header)) !== count($header)) {
            $names = array_keys(array_filter($repeated, static fn (int $times) => $times > 1));

            return $this->failed(1, 'DUPLICATE_COLUMN', ['%COLUMNS%' => implode(', ', $names)]);
        }

        $rows   = [];
        $errors = [];

        foreach ($records as $index => $record) {
            $line = $index + 2;

            // a blank line
            if ($record === [null]) {
                continue;
            }

            if (count($record) !== count($header)) {
                $errors[] = new FaqImportError($line, 'FAQ_IMPORT.ERROR.COLUMN_COUNT');

                continue;
            }

            $values = array_combine($header, $record);

            foreach ($values as $column => $value) {
                $value = str_replace("\r\n", "\n", (string) $value);

                $values[$column] = in_array($column, self::TEXT_COLUMNS, true) ? $this->unguard($value) : trim($value);
            }

            $rows[] = ['line' => $line, 'values' => $values];
        }

        if (!$rows && !$errors) {
            return $this->failed(null, 'EMPTY');
        }

        return new FaqImportFile($rows, $errors);
    }

    /**
     * @return list<array<int, string|null>>
     */
    private function parse(string $content, string $delimiter, string $enclosure): array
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

    private function guard(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
    }

    private function unguard(string $value): string
    {
        return preg_match('/^\'[=+\-@\t\r]/', $value) === 1 ? substr($value, 1) : $value;
    }

    private function failed(?int $line, string $error, array $params = []): FaqImportFile
    {
        return new FaqImportFile(errors: [new FaqImportError($line, 'FAQ_IMPORT.ERROR.' . $error, $params)]);
    }
}
