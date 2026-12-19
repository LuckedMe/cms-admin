<?php

declare(strict_types=1);

namespace App\DTO\Page;

readonly class PageImportResult
{
    public function __construct(
        public int $created = 0,
        public int $updated = 0,
        public int $unchanged = 0,
        /** @var list<PageImportError> nothing is changed when there is any */
        public array $errors = [],
    ) {
    }
}
