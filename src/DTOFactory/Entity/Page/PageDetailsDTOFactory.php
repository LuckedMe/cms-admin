<?php

declare(strict_types=1);

namespace App\DTOFactory\Entity\Page;

use App\Contract\Dictionary\PageType;
use App\DTO\Entity\Page\PageDetailsDTO;
use App\Entity\Page\Page;
use App\Service\CmsEmbed\Helper\CmsEmbedRenderer;

readonly class PageDetailsDTOFactory
{
    public const string CONTEXT_RELATED_ARTICLES_TITLE = 'related-articles-title';
    public const string CONTEXT_RELATED_ARTICLES_ITEMS = 'related-articles-items';

    public function __construct(
        private CmsEmbedRenderer $cmsEmbedRenderer,
    ) {
    }

    public function fromEntity(Page $page, array $context = []): PageDetailsDTO
    {
        $description = $page->getDescription() ? $this->cmsEmbedRenderer->render($page->getDescription()) : null;
        $content     = $page->getContent() ? $this->cmsEmbedRenderer->render($page->getContent()) : null;
        $subContent  = $page->getSubContent() ? $this->cmsEmbedRenderer->render($page->getSubContent()) : null;

        return new PageDetailsDTO(
            id: $page->getId(),
            slug: $page->getSlug(),
            type: PageType::Page,
            isHomepage: $page->isHomepage(),
            title: $page->getTitle(),
            subTitle: $page->getSubTitle(),
            description: $description ? trim($description) : null,
            content: $content ? trim($content) : null,
            subContent: $subContent ? trim($subContent) : null,
            relatedArticlesTitle: $context[self::CONTEXT_RELATED_ARTICLES_TITLE] ?? null,
            relatedArticles: $context[self::CONTEXT_RELATED_ARTICLES_ITEMS] ?? [],
            redirect: $page->getRedirect(),
            codeBlock: $page->getCodeBlock(),
            metaTitle: $page->getMetaTitle(),
            metaKeywords: $page->getMetaKeywords(),
            metaDescription: $page->getMetaDescription(),
            ogTitle: $page->getOgTitle(),
            ogDescription: $page->getOgDescription(),
            ogImage: $page->getOgImage(),
            indexed: $page->isIndexed(),
            sitemapChangeFrequency: $page->getSitemapChangeFrequency(),
            sitemapPriority: $page->getSitemapPriority(),
        );
    }
}
