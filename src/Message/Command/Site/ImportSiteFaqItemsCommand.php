<?php

declare(strict_types=1);

namespace App\Message\Command\Site;

use App\MessageHandler\Command\Site\ImportSiteFaqItemsHandler;
use Symfony\Component\Uid\Uuid;

/**
 * @see ImportSiteFaqItemsHandler
 */
readonly class ImportSiteFaqItemsCommand
{
    public function __construct(
        public Uuid $siteId,
        public string $locale,
        /** @var list<array{line: int, values: array<string, string>}> */
        public array $rows,
    ) {
    }
}
