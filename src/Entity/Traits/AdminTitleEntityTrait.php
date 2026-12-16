<?php

declare(strict_types=1);

namespace App\Entity\Traits;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

trait AdminTitleEntityTrait
{
    #[ORM\Column(name: 'admin_title', type: Types::STRING, length: 255, nullable: true)]
    private ?string $adminTitle = null;

    public function getAdminTitle(): ?string
    {
        return $this->adminTitle;
    }

    public function setAdminTitle(?string $adminTitle): static
    {
        $this->adminTitle = $adminTitle;

        return $this;
    }
}
