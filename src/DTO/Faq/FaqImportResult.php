<?php

declare(strict_types=1);

namespace App\DTO\Faq;

readonly class FaqImportResult
{
    public function __construct(
        public int $updated = 0,
        public int $unchanged = 0,
        /** @var list<FaqImportError> nothing is changed when there is any */
        public array $errors = [],
        /** rows that created a FAQ or a question */
        public int $created = 0,
    ) {
    }
}
