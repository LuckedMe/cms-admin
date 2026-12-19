<?php

declare(strict_types=1);

namespace App\MessageHandler\Command\Site;

use App\Contract\Dictionary\PageSitemapChangeFrequency;
use App\Contract\Dictionary\PageSitemapPriority;

use function array_key_exists;
use function filter_var;
use function implode;
use function in_array;
use function is_numeric;
use function mb_strlen;
use function mb_strtolower;
use function strlen;

use const FILTER_VALIDATE_URL;

/**
 * The rules of one row of the pages / articles import. It knows nothing about the database:
 * the handler tells what exists.
 */
readonly class PageImportRules
{
    public const array BOOLEAN_VALUES = ['1' => true, 'true' => true, 'yes' => true, '0' => false, 'false' => false, 'no' => false];

    // column => max characters
    private const array MAX_CHARACTERS = [
        'slug'                   => 255,
        'title'                  => 255,
        'sub_title'              => 255,
        'meta_title'             => 255,
        'og_title'               => 255,
        'redirect'               => 255,
        'related_articles_title' => 255,
        'meta_keywords'          => 1000,
        'meta_description'       => 1000,
    ];

    // column => max bytes (TEXT columns)
    private const array MAX_BYTES = [
        'description'    => 65535,
        'content'        => 65535,
        'sub_content'    => 65535,
        'og_description' => 65535,
        'code_block'     => 65535,
    ];

    /**
     * @param array<string, string> $values
     *
     * @return list<array{0: string, 1: array<string, string>}> the error keys (after "PAGE_IMPORT.ERROR.") and their parameters
     */
    public function check(
        array $values,
        bool $exists,
        bool $existsInOtherType,
        bool $isDefaultLocale,
        bool $isHomepage = false,
        bool $currentActive = false,
        ?string $currentRedirect = null,
    ): array {
        $slug = $values['slug'] ?? '';

        if ($slug === '' || mb_strlen($slug) > self::MAX_CHARACTERS['slug']) {
            return [['INVALID_SLUG', []]];
        }

        if ($existsInOtherType) {
            return [['SLUG_IN_OTHER_TYPE', []]];
        }

        if (!$exists && !$isDefaultLocale) {
            return [['SLUG_NOT_FOUND_IN_LOCALE', []]];
        }

        $errors = [];

        if (array_key_exists('active', $values) && !array_key_exists(mb_strtolower($values['active']), self::BOOLEAN_VALUES)) {
            $errors[] = ['INVALID_ACTIVE', []];
        }

        // "indexed", "sitemap_change_frequency" and "sitemap_priority": an empty cell means "not set", the handler
        // uses the default value of the entity
        if (($values['indexed'] ?? '') !== '' && !array_key_exists(mb_strtolower($values['indexed']), self::BOOLEAN_VALUES)) {
            $errors[] = ['INVALID_INDEXED', []];
        }

        if (($values['sitemap_change_frequency'] ?? '') !== ''
            && !in_array($values['sitemap_change_frequency'], PageSitemapChangeFrequency::values(), true)) {
            $errors[] = ['INVALID_SITEMAP_CHANGE_FREQUENCY', ['%VALUES%' => implode(', ', PageSitemapChangeFrequency::values())]];
        }

        if (($values['sitemap_priority'] ?? '') !== '' && self::normalizePriority($values['sitemap_priority']) === null) {
            $errors[] = ['INVALID_SITEMAP_PRIORITY', ['%VALUES%' => implode(', ', PageSitemapPriority::values())]];
        }

        if (($values['redirect'] ?? '') !== '' && filter_var($values['redirect'], FILTER_VALIDATE_URL) === false) {
            $errors[] = ['INVALID_REDIRECT', []];
        }

        foreach (self::MAX_CHARACTERS as $column => $max) {
            if (array_key_exists($column, $values) && mb_strlen($values[$column]) > $max) {
                $errors[] = ['VALUE_TOO_LONG', ['%COLUMN%' => $column, '%MAX%' => (string) $max]];
            }
        }

        foreach (self::MAX_BYTES as $column => $max) {
            if (array_key_exists($column, $values) && strlen($values[$column]) > $max) {
                $errors[] = ['VALUE_TOO_LONG', ['%COLUMN%' => $column, '%MAX%' => (string) $max]];
            }
        }

        // the admin form locks "active" and "redirect" of the homepage
        if ($exists && $isHomepage) {
            $activeChanged = array_key_exists('active', $values)
                && (self::BOOLEAN_VALUES[mb_strtolower($values['active'])] ?? $currentActive) !== $currentActive;
            $redirectChanged = array_key_exists('redirect', $values) && $values['redirect'] !== ($currentRedirect ?? '');

            if ($activeChanged || $redirectChanged) {
                $errors[] = ['HOMEPAGE_LOCKED', []];
            }
        }

        return $errors;
    }

    /**
     * "0.5", "1" and "1.0" are valid, anything outside 0.1..1.0 in steps of 0.1 is not.
     */
    public static function normalizePriority(string $value): ?float
    {
        foreach (PageSitemapPriority::values() as $allowed) {
            if (is_numeric($value) && (float) $value === (float) $allowed) {
                return (float) $allowed;
            }
        }

        return null;
    }
}
