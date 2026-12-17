<?php

declare(strict_types=1);

namespace App\DTOFactory\Entity\Site;

use App\DTO\Entity\Site\FaqDTO;
use App\Entity\Faq\Faq;

readonly class FaqDTOFactory
{
    public const string CONTEXT_ITEMS = 'items';

    public function fromEntity(
        Faq $faq,
        array $context = [],
    ): FaqDTO {
        return new FaqDTO(
            id: $faq->getId(),
            title: $faq->isShowTitle() ? $faq->getTitle() : null,
            items: $context[self::CONTEXT_ITEMS] ?? [],
        );
    }
}
