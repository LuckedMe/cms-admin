<?php

declare(strict_types=1);

namespace App\DTOFactory\Entity\Page;

use App\Contract\Dictionary\PageType;
use App\DTO\Entity\Page\ArticleInfoDTO;
use App\Entity\Page\Article;
use App\Service\CmsEmbed\Helper\CmsEmbedRenderer;

use function trim;

readonly class ArticleInfoDTOFactory
{
    public function __construct(
        private CmsEmbedRenderer $cmsEmbedRenderer,
        private ArticleDetailsDTOFactory $articleDetailsDTOFactory,
    ) {
    }

    public function fromEntity(Article $article): ArticleInfoDTO
    {
        $description = $article->getDescription() ? $this->cmsEmbedRenderer->render($article->getDescription()) : null;
        $content     = $article->getContent() ? $this->cmsEmbedRenderer->render($article->getContent()) : null;
        $subContent  = $article->getSubContent() ? $this->cmsEmbedRenderer->render($article->getSubContent()) : null;

        return new ArticleInfoDTO(
            id: $article->getId(),
            slug: $article->getSlug(),
            type: PageType::Article,
            title: $article->getTitle(),
            subTitle: $article->getSubTitle(),
            imageAlt: $article->getImageAlt(),
            image: $this->articleDetailsDTOFactory->getDesktopImage($article),
            description: $description ? trim($description) : null,
            content: $content ? trim($content) : null,
            subContent: $subContent ? trim($subContent) : null,
        );
    }
}
