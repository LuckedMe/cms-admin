<?php

declare(strict_types=1);

namespace App\DTO\Banner;

readonly class BannerImportError
{
    public function __construct(
        /** The row number as a spreadsheet shows it (the header is 1), null for the whole file */
        public ?int $line,
        /** A translation key of the admin-messages domain */
        public string $key,
        public array $params = [],
    ) {
    }
}
