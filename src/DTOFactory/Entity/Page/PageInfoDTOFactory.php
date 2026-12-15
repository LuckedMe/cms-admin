<?php

declare(strict_types=1);

namespace App\DTOFactory\Entity\Page;

use App\Contract\Dictionary\PageType;
use App\DTO\Entity\Page\PageInfoDTO;
use App\Entity\Page\Page;
use App\Service\CmsEmbed\Helper\CmsEmbedRenderer;

readonly class PageInfoDTOFactory
{
    public function __construct(
        private CmsEmbedRenderer $cmsEmbedRenderer,
    ) {
    }

    public function fromEntity(Page $page): PageInfoDTO
    {
        $description = $page->getDescription() ? $this->cmsEmbedRenderer->render($page->getDescription()) : null;
        $content     = $page->getContent() ? $this->cmsEmbedRenderer->render($page->getContent()) : null;
        $subContent  = $page->getSubContent() ? $this->cmsEmbedRenderer->render($page->getSubContent()) : null;

        return new PageInfoDTO(
            id: $page->getId(),
            slug: $page->getSlug(),
            type: PageType::Page,
            isHomepage: $page->isHomepage(),
            title: $page->getTitle(),
            subTitle: $page->getSubTitle(),
            description: $description ? trim($description) : null,
            content: $content ? trim($content) : null,
            subContent: $subContent ? trim($subContent) : null,
        );
    }
}
