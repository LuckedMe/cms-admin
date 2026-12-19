<?php

declare(strict_types=1);

namespace App\Service\Contact;

use App\Entity\Site\Contact;
use JsonException;

use function array_keys;
use function is_array;
use function json_encode;
use function preg_match;

use const JSON_THROW_ON_ERROR;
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
     *
     * @throws JsonException when a context value cannot be encoded as JSON (the context comes from a JSON column, so not expected)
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
                $row[$name]     = $this->guard(is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : (string) $value);
            }

            $rows[] = $row;
        }

        // every row gets every column, in the same order, an unset one is empty
        $header = array_keys($fixed + $columns);
        $result = [];

        foreach ($rows as $row) {
            $normalised = [];

            foreach ($header as $name) {
                $normalised[$name] = $row[$name] ?? '';
            }

            $result[] = $normalised;
        }

        return $result;
    }

    /**
     * The context comes from a public form: do not let a spreadsheet run a cell as a formula.
     */
    private function guard(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
    }
}
