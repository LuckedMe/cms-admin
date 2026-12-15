<?php

declare(strict_types=1);

namespace App\DTOFactory\Entity\Page;

use App\Contract\Dictionary\PageType;
use App\DTO\Entity\Page\ArticleDetailsDTO;
use App\Entity\Page\Article;
use App\Service\CmsEmbed\Helper\CmsEmbedRenderer;
use Symfony\Component\Routing\RouterInterface;

use function trim;

readonly class ArticleDetailsDTOFactory
{
    /** @var array<string, array{width: int, height: int}> */
    public const array DESKTOP_SIZE = [
        // theme code => width, height
        'default' => ['width' => 300, 'height' => 220],
    ];

    public function __construct(
        private RouterInterface $routeGenerator,
        private CmsEmbedRenderer $cmsEmbedRenderer,
    ) {
    }

    public function fromEntity(Article $article): ArticleDetailsDTO
    {
        $description = $article->getDescription() ? $this->cmsEmbedRenderer->render($article->getDescription()) : null;
        $content     = $article->getContent() ? $this->cmsEmbedRenderer->render($article->getContent()) : null;
        $subContent  = $article->getSubContent() ? $this->cmsEmbedRenderer->render($article->getSubContent()) : null;

        return new ArticleDetailsDTO(
            id: $article->getId(),
            slug: $article->getSlug(),
            type: PageType::Article,
            title: $article->getTitle(),
            subTitle: $article->getSubTitle(),
            imageAlt: $article->getImageAlt(),
            image: $this->getDesktopImage($article),
            description: $description ? trim($description) : null,
            content: $content ? trim($content) : null,
            subContent: $subContent ? trim($subContent) : null,
            redirect: $article->getRedirect(),
            codeBlock: $article->getCodeBlock(),
            metaTitle: $article->getMetaTitle(),
            metaKeywords: $article->getMetaKeywords(),
            metaDescription: $article->getMetaDescription(),
            ogTitle: $article->getOgTitle(),
            ogDescription: $article->getOgDescription(),
            ogImage: $article->getOgImage(),
            indexed: $article->isIndexed(),
            sitemapChangeFrequency: $article->getSitemapChangeFrequency(),
            sitemapPriority: $article->getSitemapPriority(),
        );
    }

    public function getDesktopImage(Article $article): ?string
    {
        $desktopSize = self::DESKTOP_SIZE['default'];

        return $this->getImageUrl($article->getImage(), 'resize', $desktopSize['width'], $desktopSize['height']);
    }

    private function getImageUrl(?string $imageName, string $crop, int $width, int $height): ?string
    {
        return $imageName
            ? $this->routeGenerator->generate(
                'general.image',
                [
                    'type'   => 'article',
                    'crop'   => $crop,
                    'width'  => $width,
                    'height' => $height,
                    'image'  => $imageName,
                ]
            )
            : null;
    }
}
