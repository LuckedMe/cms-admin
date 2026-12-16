<?php

declare(strict_types=1);

namespace App\DTO\Entity\Site;

use App\DTOFactory\Entity\Site\FaqItemDTOFactory;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * @see FaqItemDTOFactory
 */
readonly class FaqItemDTO
{
    public function __construct(
        #[Groups(['faq_item_details'])]
        #[OA\Property(type: 'string', format: 'uuid')]
        public Uuid $id,

        #[Groups(['faq_item_details'])]
        public ?string $title,

        #[Groups(['faq_item_details'])]
        public ?string $content,
    ) {
    }
}
