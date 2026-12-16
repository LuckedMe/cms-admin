<?php

declare(strict_types=1);

namespace App\DTOFactory\Entity\Site;

use App\DTO\Entity\Site\FaqItemDTO;
use App\Entity\Faq\FaqItem;

readonly class FaqItemDTOFactory
{
    public function fromEntity(
        FaqItem $faqItem,
    ): FaqItemDTO {
        return new FaqItemDTO(
            id: $faqItem->getId(),
            title: $faqItem->getTitle(),
            content: $faqItem->getContent(),
        );
    }
}
