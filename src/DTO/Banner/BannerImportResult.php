<?php

declare(strict_types=1);

namespace App\DTO\Banner;

readonly class BannerImportResult
{
    public function __construct(
        public int $updated = 0,
        public int $unchanged = 0,
        /** @var list<BannerImportError> nothing is changed when there is any */
        public array $errors = [],
    ) {
    }
}
