<?php

declare(strict_types=1);

namespace App\Entity\Traits\Site;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

trait SiteSettingsCodeBlockEntityTrait
{
    #[ORM\Column(name: 'code_block_header', type: Types::TEXT, length: 65535, nullable: true)]
    private ?string $codeBlockHeader = null;

    #[ORM\Column(name: 'code_block_content', type: Types::TEXT, length: 65535, nullable: true)]
    private ?string $codeBlockContent = null;

    #[ORM\Column(name: 'code_block_bottom', type: Types::TEXT, length: 65535, nullable: true)]
    private ?string $codeBlockBottom = null;

    public function getCodeBlockHeader(): ?string
    {
        return $this->codeBlockHeader;
    }

    public function setCodeBlockHeader(?string $codeBlockHeader): self
    {
        $this->codeBlockHeader = $codeBlockHeader;

        return $this;
    }

    public function getCodeBlockContent(): ?string
    {
        return $this->codeBlockContent;
    }

    public function setCodeBlockContent(?string $codeBlockContent): self
    {
        $this->codeBlockContent = $codeBlockContent;

        return $this;
    }

    public function getCodeBlockBottom(): ?string
    {
        return $this->codeBlockBottom;
    }

    public function setCodeBlockBottom(?string $codeBlockBottom): self
    {
        $this->codeBlockBottom = $codeBlockBottom;

        return $this;
    }
}
