<?php

declare(strict_types=1);

namespace App\Entity\Traits;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

trait SubContentEntityTrait
{
    #[ORM\Column(name: 'sub_content', type: Types::TEXT, length: 65535, nullable: true)]
    private ?string $subContent = null;

    public function getSubContent(): ?string
    {
        return $this->subContent;
    }

    public function setSubContent(?string $subContent): static
    {
        $this->subContent = $subContent;

        return $this;
    }
}
