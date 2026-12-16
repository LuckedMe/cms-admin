<?php

declare(strict_types=1);

namespace App\DTO\Entity\Site;

use App\DTOFactory\Entity\Site\FaqDTOFactory;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * @see FaqDTOFactory
 */
readonly class FaqDTO
{
    public function __construct(
        #[Groups(['faq_details'])]
        #[OA\Property(type: 'string', format: 'uuid')]
        public Uuid $id,

        #[Groups(['faq_details'])]
        public ?string $title,

        #[Groups(['faq_details'])]
        public array $items = [],
    ) {
    }
}
