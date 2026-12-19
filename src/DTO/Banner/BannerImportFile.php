<?php

declare(strict_types=1);

namespace App\DTO\Banner;

readonly class BannerImportFile
{
    public function __construct(
        /** @var list<array{line: int, values: array<string, string>}> */
        public array $rows = [],
        /** @var list<BannerImportError> */
        public array $errors = [],
    ) {
    }
}
