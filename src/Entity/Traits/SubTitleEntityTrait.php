<?php

declare(strict_types=1);

namespace App\Entity\Traits;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

trait SubTitleEntityTrait
{
    #[ORM\Column(name: 'sub_title', type: Types::STRING, length: 255, nullable: true)]
    private ?string $subTitle = null;

    public function getSubTitle(): ?string
    {
        return $this->subTitle;
    }

    public function setSubTitle(?string $subTitle): static
    {
        $this->subTitle = $subTitle;

        return $this;
    }
}
