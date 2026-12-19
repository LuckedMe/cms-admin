<?php

declare(strict_types=1);

namespace App\DTO\Page;

readonly class PageImportFile
{
    public function __construct(
        /** @var list<array{line: int, values: array<string, string>}> */
        public array $rows = [],
        /** @var list<PageImportError> */
        public array $errors = [],
    ) {
    }
}
