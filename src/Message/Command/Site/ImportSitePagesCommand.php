<?php

declare(strict_types=1);

namespace App\Message\Command\Site;

use App\Contract\Dictionary\PageType;
use App\MessageHandler\Command\Site\ImportSitePagesHandler;
use Symfony\Component\Uid\Uuid;

/**
 * @see ImportSitePagesHandler
 */
readonly class ImportSitePagesCommand
{
    public function __construct(
        public Uuid $siteId,
        public PageType $type,
        public string $locale,
        /** @var list<array{line: int, values: array<string, string>}> */
        public array $rows,
    ) {
    }
}
