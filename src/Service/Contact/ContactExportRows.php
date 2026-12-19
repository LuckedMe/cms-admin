<?php

declare(strict_types=1);

namespace App\Service\Contact;

use App\Entity\Site\Contact;

use function array_replace;
use function is_array;
use function json_encode;
use function preg_match;

use const JSON_UNESCAPED_UNICODE;

/**
 * The rows of the contacts CSV export: the context (JSON of a public form) is split into one column per key.
 */
class ContactExportRows
{
    /**
     * Every row has the same keys in the same order (the CSV header is taken from the first row):
     * the fixed columns, then the context keys in the order they first appear.
     *
     * @param iterable<Contact> $contacts
     *
     * @return list<array<string, string>>
     */
    public function build(iterable $contacts, string $createdAtHeader, string $siteHeader): array
    {
        $fixed   = [$createdAtHeader => '', $siteHeader => ''];
        $columns = [];
        $rows    = [];

        foreach ($contacts as $contact) {
            $row = [
                $createdAtHeader => $contact->getCreatedAt()?->format('Y-m-d H:i:s') ?? '',
                $siteHeader      => $this->guard((string) $contact->getSite()?->getDomain()),
            ];

            foreach ($contact->getContext() ?? [] as $key => $value) {
                // a context key must not overwrite a fixed column
                $name           = isset($fixed[(string) $key]) ? $key . ' (context)' : (string) $key;
                $columns[$name] = '';
                $row[$name]     = $this->guard(is_array($value) ? (string) json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value);
            }

            $rows[] = $row;
        }

        $template = $fixed + $columns;

        foreach ($rows as &$row) {
            $row = array_replace($template, $row);
        }

        return $rows;
    }

    /**
     * The context comes from a public form: do not let a spreadsheet run a cell as a formula.
     */
    private function guard(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
    }
}
