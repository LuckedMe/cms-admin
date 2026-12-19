<?php

declare(strict_types=1);

namespace App\Service\Banner;

use App\Admin\AbstractAdmin;
use App\DTO\Banner\BannerImportError;
use App\DTO\Banner\BannerImportFile;
use App\Entity\Site\Banner;
use App\Service\Csv\CsvFormat;

use function array_combine;
use function array_count_values;
use function array_diff;
use function array_filter;
use function array_keys;
use function array_map;
use function array_shift;
use function count;
use function file_get_contents;
use function fputcsv;
use function fwrite;
use function implode;
use function in_array;
use function mb_check_encoding;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * The CSV format of the banners export / import. It does not know about the database; the images are not part of it.
 */
class BannerCsv
{
    public const array COLUMNS = [
        'id',
        'priority',
        'active',
        'title',
        'image_alt',
        'link_type',
        'link_url',
        'link_page',
        'link_article',
        'link_target',
        'link_no_follow',
    ];

    // columns with free text: a spreadsheet must not run them as formulas
    public const array TEXT_COLUMNS = ['title', 'image_alt', 'link_url'];

    public function __construct(private readonly CsvFormat $csvFormat)
    {
    }

    /**
     * @param iterable<Banner> $banners
     * @param resource         $stream
     */
    public function write(iterable $banners, $stream): void
    {
        fwrite($stream, CsvFormat::BOM);
        $this->put($stream, self::COLUMNS);

        foreach ($banners as $banner) {
            $this->put($stream, [
                (string) $banner->getId(),
                $banner->getPriority(),
                $banner->isActive() ? '1' : '0',
                $this->csvFormat->guard((string) $banner->getTitle()),
                $this->csvFormat->guard((string) $banner->getImageAlt()),
                (string) $banner->getLinkType(),
                $this->csvFormat->guard((string) $banner->getLinkUrl()),
                (string) $banner->getLinkPage()?->getSlug(),
                (string) $banner->getLinkArticle()?->getSlug(),
                (string) $banner->getLinkTarget(),
                $banner->isLinkNoFollow() ? '1' : '0',
            ]);
        }
    }

    public function read(
        string $path,
        string $delimiter = AbstractAdmin::CSV_DELIMITER,
        string $enclosure = AbstractAdmin::CSV_ENCLOSURE,
    ): BannerImportFile {
        if ($delimiter === $enclosure) {
            return $this->failed(null, 'SAME_CHARACTERS');
        }

        $content = (string) file_get_contents($path);

        if (!mb_check_encoding($content, 'UTF-8')) {
            return $this->failed(null, 'NOT_UTF8');
        }

        if (str_starts_with($content, CsvFormat::BOM)) {
            $content = substr($content, strlen(CsvFormat::BOM));
        }

        $records = $this->csvFormat->parse($content, $delimiter, $enclosure);
        $header  = array_map(static fn (?string $name) => trim((string) $name), array_shift($records) ?? []);

        if (!$records) {
            return $this->failed(null, 'EMPTY');
        }

        if (!in_array('id', $header, true)) {
            return $this->failed(1, 'NO_ID_COLUMN');
        }

        if ($unknown = array_diff($header, self::COLUMNS)) {
            return $this->failed(1, 'UNKNOWN_COLUMN', ['%COLUMNS%' => implode(', ', $unknown)]);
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
                $errors[] = new BannerImportError($line, 'BANNER_IMPORT.ERROR.COLUMN_COUNT');

                continue;
            }

            $values = array_combine($header, $record);

            foreach ($values as $column => $value) {
                $value = trim(str_replace("\r\n", "\n", (string) $value));

                $values[$column] = in_array($column, self::TEXT_COLUMNS, true) ? $this->csvFormat->unguard($value) : $value;
            }

            $rows[] = ['line' => $line, 'values' => $values];
        }

        if (!$rows && !$errors) {
            return $this->failed(null, 'EMPTY');
        }

        return new BannerImportFile($rows, $errors);
    }

    /**
     * @param resource                    $stream
     * @param list<string|int|float|null> $row
     */
    private function put($stream, array $row): void
    {
        fputcsv($stream, $row, AbstractAdmin::CSV_DELIMITER, AbstractAdmin::CSV_ENCLOSURE, '');
    }

    private function failed(?int $line, string $error, array $params = []): BannerImportFile
    {
        return new BannerImportFile(errors: [new BannerImportError($line, 'BANNER_IMPORT.ERROR.' . $error, $params)]);
    }
}
