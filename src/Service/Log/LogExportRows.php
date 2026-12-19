<?php

declare(strict_types=1);

namespace App\Service\Log;

use App\Entity\Log\Log;
use App\Service\Csv\CsvFormat;

/**
 * The rows of the logs CSV export: Site, Message, Method, Url, Request, Response, Context, Created At.
 * "headers" and "payload" are not exported (the payload holds the API token).
 */
class LogExportRows
{
    /** More rows than this are not exported: the user has to narrow the filters. */
    public const int MAX_ROWS = 10000;

    public function __construct(private readonly CsvFormat $csvFormat)
    {
    }

    /**
     * Every row has the same keys in the same order (the CSV header is taken from the first row).
     *
     * @param iterable<Log>         $logs
     * @param array<string, string> $headers column header by key: site, message, method, url, request, response, context, created_at
     *
     * @return list<array<string, string>>
     */
    public function build(iterable $logs, array $headers): array
    {
        $rows = [];

        foreach ($logs as $log) {
            $rows[] = [
                $headers['site']       => $this->text($log->getSite()?->getDomain()),
                $headers['message']    => $this->text($log->getMessage()),
                $headers['method']     => $this->text($log->getMethod()),
                $headers['url']        => $this->text($log->getUrl()),
                $headers['request']    => $this->text($log->getRequest()),
                $headers['response']   => $this->text($log->getResponse()),
                $headers['context']    => $this->text($log->getContext()),
                $headers['created_at'] => $log->getCreatedAt()?->format('Y-m-d H:i:s') ?? '',
            ];
        }

        return $rows;
    }

    /**
     * url, request and message come from outside: do not let a spreadsheet run a cell as a formula.
     */
    private function text(?string $value): string
    {
        return $this->csvFormat->guard($value ?? '');
    }
}
