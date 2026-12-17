<?php

declare(strict_types=1);

namespace App\MessageHandler\Query\Site;

use App\Contract\MessageHandler\QueryHandlerInterface;
use App\DTO\Collection\SitemapCollectionDTO;
use App\DTO\Data\SitemapItemDTO;
use App\DTOFactory\Data\SitemapDTOFactory;
use App\Entity\Page\AbstractPage;
use App\Exception\Security\AccessDeniedException;
use App\Exception\Validation\EntityNotFoundException;
use App\Message\Query\Site\GetSitemapCollectionQuery;
use App\Repository\Page\AbstractPageRepository;
use App\Repository\Page\PageRelatedArticleRepository;
use App\Repository\Site\SiteRepository;
use App\Security\Voter\ApiSite\PageVoter;
use App\Security\Voter\VoterSubject;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

use function array_values;

readonly class GetSitemapCollectionHandler implements QueryHandlerInterface
{
    public function __construct(
        private Security $security,
        private TranslatorInterface $translator,
        private SiteRepository $siteRepository,
        private AbstractPageRepository $pageRepository,
        private PageRelatedArticleRepository $pageRelatedArticleRepository,
        private SitemapDTOFactory $sitemapPageDTOFactory,
    ) {
    }

    public function __invoke(GetSitemapCollectionQuery $query): SitemapCollectionDTO
    {
        $siteId = $query->user->siteId;
        $token  = $query->user->token;

        if (!$site = $this->siteRepository->findOneActiveBySiteIdAndToken($siteId, $token)) {
            throw new EntityNotFoundException($this->translator->trans(id: 'SITE.NOT_FOUND', domain: 'validators'));
        }

        if (!$this->security->isGranted(PageVoter::LIST, new VoterSubject($siteId, AbstractPage::class))) {
            throw new AccessDeniedException($this->translator->trans(id: 'SECURITY.ACCESS_DENIED', domain: 'security'));
        }

        $pages = $this->pageRepository->findAllActiveForIndexing($siteId, $token);

        if ($query->isTree) {
            return new SitemapCollectionDTO($this->buildTree($siteId, $pages));
        }

        $items = [];

        foreach ($pages as $item) {
            $items[] = $this->sitemapPageDTOFactory->fromEntity($item);
        }

        return new SitemapCollectionDTO($items);
    }

    /**
     * Related articles become the children of their page and are not repeated at the top level.
     *
     * @param AbstractPage[] $pages
     *
     * @return SitemapItemDTO[]
     */
    private function buildTree(Uuid $siteId, array $pages): array
    {
        $indexable = [];

        foreach ($pages as $page) {
            $indexable[(string) $page->getId()] = $page;
        }

        $children = [];
        $nested   = [];

        foreach ($this->pageRelatedArticleRepository->findAllActiveBySiteId($siteId) as $relation) {
            $pageId    = (string) $relation->getPage()?->getId();
            $articleId = (string) $relation->getArticle()?->getId();

            // inactive, not indexed or foreign pages are left out of the sitemap
            if (!isset($indexable[$pageId], $indexable[$articleId])) {
                continue;
            }

            // keyed by article: the same one can be related to a page more than once
            $children[$pageId][$articleId] = $this->sitemapPageDTOFactory->fromEntity($indexable[$articleId]);
            $nested[$articleId]            = true;
        }

        $tree = [];

        foreach ($indexable as $id => $page) {
            if (!isset($nested[$id])) {
                $tree[] = $this->sitemapPageDTOFactory->fromEntity($page, array_values($children[$id] ?? []));
            }
        }

        return $tree;
    }
}
