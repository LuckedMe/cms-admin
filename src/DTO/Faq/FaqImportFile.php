<?php

declare(strict_types=1);

namespace App\DTO\Faq;

readonly class FaqImportFile
{
    public function __construct(
        /** @var list<array{line: int, values: array<string, string>}> */
        public array $rows = [],
        /** @var list<FaqImportError> */
        public array $errors = [],
    ) {
    }
}
