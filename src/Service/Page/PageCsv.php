<?php

declare(strict_types=1);

namespace App\Service\Page;

use App\Admin\AbstractAdmin;
use App\Contract\Dictionary\PageType;
use App\DTO\Page\PageImportError;
use App\DTO\Page\PageImportFile;
use App\Entity\Page\AbstractPage;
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
use function number_format;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * The CSV format of the pages / articles export and import. It does not know about the database.
 */
class PageCsv
{
    // the order of the columns in the file, to be rearranged here
    public const array COLUMNS = [
        'slug',
        'active',
        'title',
        'sub_title',
        'description',
        'content',
        'sub_content',
        'meta_title',
        'meta_keywords',
        'meta_description',
        'og_title',
        'og_description',
        'redirect',
        'code_block',
        'indexed',
        'sitemap_change_frequency',
        'sitemap_priority',
    ];

    // pages only, after the common columns
    public const array PAGE_ONLY_COLUMNS = ['related_articles_title'];

    // column => [getter, setter] of the text columns
    public const array TEXT_FIELDS = [
        'title'                  => ['getTitle', 'setTitle'],
        'sub_title'              => ['getSubTitle', 'setSubTitle'],
        'description'            => ['getDescription', 'setDescription'],
        'content'                => ['getContent', 'setContent'],
        'sub_content'            => ['getSubContent', 'setSubContent'],
        'meta_title'             => ['getMetaTitle', 'setMetaTitle'],
        'meta_keywords'          => ['getMetaKeywords', 'setMetaKeywords'],
        'meta_description'       => ['getMetaDescription', 'setMetaDescription'],
        'og_title'               => ['getOgTitle', 'setOgTitle'],
        'og_description'         => ['getOgDescription', 'setOgDescription'],
        'redirect'               => ['getRedirect', 'setRedirect'],
        'code_block'             => ['getCodeBlock', 'setCodeBlock'],
        'related_articles_title' => ['getRelatedArticlesTitle', 'setRelatedArticlesTitle'],
    ];

    // texts where the spaces and the line breaks matter: they are not trimmed
    private const array FREE_TEXT_COLUMNS = ['description', 'content', 'sub_content', 'og_description', 'code_block'];

    public function __construct(private readonly CsvFormat $csvFormat)
    {
    }

    /**
     * @return list<string>
     */
    public function columns(PageType $type): array
    {
        return $type === PageType::Page ? [...self::COLUMNS, ...self::PAGE_ONLY_COLUMNS] : self::COLUMNS;
    }

    /**
     * @param iterable<AbstractPage> $pages
     * @param resource               $stream
     */
    public function write(iterable $pages, $stream, PageType $type): void
    {
        $columns = $this->columns($type);

        fwrite($stream, CsvFormat::BOM);
        $this->put($stream, $columns);

        foreach ($pages as $page) {
            $row = [];

            foreach ($columns as $column) {
                $row[] = $this->cell($page, $column);
            }

            $this->put($stream, $row);
        }
    }

    public function read(
        string $path,
        PageType $type,
        string $delimiter = AbstractAdmin::CSV_DELIMITER,
        string $enclosure = AbstractAdmin::CSV_ENCLOSURE,
    ): PageImportFile {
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

        if (!in_array('slug', $header, true)) {
            return $this->failed(1, 'NO_SLUG_COLUMN');
        }

        if ($unknown = array_diff($header, $this->columns($type))) {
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
                $errors[] = new PageImportError($line, 'PAGE_IMPORT.ERROR.COLUMN_COUNT');

                continue;
            }

            $values = array_combine($header, $record);

            foreach ($values as $column => $value) {
                $value = str_replace("\r\n", "\n", (string) $value);

                if (!in_array($column, self::FREE_TEXT_COLUMNS, true)) {
                    $value = trim($value);
                }

                $values[$column] = $this->isTextColumn($column) ? $this->csvFormat->unguard($value) : $value;
            }

            $rows[] = ['line' => $line, 'values' => $values];
        }

        if (!$rows && !$errors) {
            return $this->failed(null, 'EMPTY');
        }

        return new PageImportFile($rows, $errors);
    }

    private function cell(AbstractPage $page, string $column): string
    {
        return match ($column) {
            'slug'                     => $this->csvFormat->guard((string) $page->getSlug()),
            'active'                   => $page->isActive() ? '1' : '0',
            'indexed'                  => $page->isIndexed() ? '1' : '0',
            'sitemap_change_frequency' => (string) $page->getSitemapChangeFrequency(),
            'sitemap_priority'         => number_format((float) $page->getSitemapPriority(), 1, '.', ''),
            default                    => $this->csvFormat->guard((string) $page->{self::TEXT_FIELDS[$column][0]}()),
        };
    }

    private function isTextColumn(string $column): bool
    {
        return $column === 'slug' || isset(self::TEXT_FIELDS[$column]);
    }

    /**
     * @param resource                    $stream
     * @param list<string|int|float|null> $row
     */
    private function put($stream, array $row): void
    {
        fputcsv($stream, $row, AbstractAdmin::CSV_DELIMITER, AbstractAdmin::CSV_ENCLOSURE, '');
    }

    private function failed(?int $line, string $error, array $params = []): PageImportFile
    {
        return new PageImportFile(errors: [new PageImportError($line, 'PAGE_IMPORT.ERROR.' . $error, $params)]);
    }
}
