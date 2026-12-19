<?php

declare(strict_types=1);

namespace App\Entity\Traits;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

trait SystemKeyEntityTrait
{
    #[ORM\Column(name: 'system_key', type: Types::STRING, length: 255, nullable: true)]
    protected ?string $systemKey = null;

    public function getSystemKey(): ?string
    {
        return $this->systemKey;
    }

    public function setSystemKey(?string $systemKey): static
    {
        // an empty value is no key: the unique index (system_key, site_id) allows many NULLs but only one ''
        $this->systemKey = $systemKey === '' ? null : $systemKey;

        return $this;
    }
}
