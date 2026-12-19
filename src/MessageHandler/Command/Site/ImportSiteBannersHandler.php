<?php

declare(strict_types=1);

namespace App\MessageHandler\Command\Site;

use App\Contract\Dictionary\Link\LinkTarget;
use App\Contract\Dictionary\Link\LinkType;
use App\Contract\MessageHandler\CommandHandlerInterface;
use App\DTO\Banner\BannerImportError;
use App\DTO\Banner\BannerImportResult;
use App\Entity\Page\Article;
use App\Entity\Page\Page;
use App\Entity\Site\Banner;
use App\Message\Command\Site\ImportSiteBannersCommand;
use App\Repository\Page\ArticleRepository;
use App\Repository\Page\PageRepository;
use App\Repository\Site\BannerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\TranslatableListener;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

use function array_column;
use function array_filter;
use function array_key_exists;
use function array_map;
use function count;
use function mb_strlen;
use function mb_strtolower;
use function preg_match;

/**
 * Updates the banners of a site from CSV rows. It never creates or deletes them, and never touches the images.
 */
readonly class ImportSiteBannersHandler implements CommandHandlerInterface
{
    private const int TEXT_MAX_LENGTH  = 255;
    private const array BOOLEAN_VALUES = ['1' => true, 'true' => true, 'yes' => true, '0' => false, 'false' => false, 'no' => false];

    public function __construct(
        private BannerRepository $bannerRepository,
        private PageRepository $pageRepository,
        private ArticleRepository $articleRepository,
        private EntityManagerInterface $em,
        #[Autowire(service: 'stof_doctrine_extensions.listener.translatable')]
        private TranslatableListener $translatableListener,
    ) {
    }

    public function __invoke(ImportSiteBannersCommand $command): BannerImportResult
    {
        $banners = $this->loadBanners($command);
        $errors  = [];
        $seen    = [];
        $targets = [];

        // validate every row before any entity is changed: all or nothing
        foreach ($command->rows as ['line' => $line, 'values' => $values]) {
            foreach ($this->validate($values, $banners, $seen, $command->siteId, $targets) as $error) {
                $errors[] = new BannerImportError($line, 'BANNER_IMPORT.ERROR.' . $error);
            }
        }

        if ($errors) {
            return new BannerImportResult(errors: $errors);
        }

        $updated = 0;

        foreach ($command->rows as ['values' => $values]) {
            $updated += (int) $this->apply($banners[mb_strtolower($values['id'])], $values, $command->siteId, $targets);
        }

        // the command bus flushes and wraps it in a transaction
        return new BannerImportResult($updated, count($command->rows) - $updated);
    }

    /**
     * @return array<string, Banner> the banners of the site found by the rows, in the locale of the import
     */
    private function loadBanners(ImportSiteBannersCommand $command): array
    {
        $this->translatableListener->setTranslatableLocale($command->locale);
        $this->translatableListener->setTranslationFallback(false);

        $ids     = array_filter(array_column(array_column($command->rows, 'values'), 'id'), Uuid::isValid(...));
        $banners = [];

        foreach ($this->bannerRepository->findByIdsAndSiteId(array_map(Uuid::fromString(...), $ids), $command->siteId) as $banner) {
            $banner->setLocale($command->locale);
            // reload: the banner may have been loaded in another locale before
            $this->em->refresh($banner);

            $banners[(string) $banner->getId()] = $banner;
        }

        return $banners;
    }

    /**
     * @param array<string, string>      $values
     * @param array<string, Banner>      $banners
     * @param array<string, true>        $seen
     * @param array<string, object|null> $targets pages and articles found by slug, kept for the whole import
     *
     * @return list<string>
     */
    private function validate(array $values, array $banners, array &$seen, Uuid $siteId, array &$targets): array
    {
        $id = mb_strtolower($values['id']);

        if (!Uuid::isValid($id)) {
            return ['INVALID_ID'];
        }

        if (isset($seen[$id])) {
            return ['DUPLICATE_ID'];
        }

        $seen[$id] = true;

        if (!isset($banners[$id])) {
            return ['NOT_FOUND'];
        }

        $errors = [];

        foreach (['title' => 'TITLE_TOO_LONG', 'image_alt' => 'IMAGE_ALT_TOO_LONG', 'link_url' => 'LINK_URL_TOO_LONG'] as $column => $error) {
            if (mb_strlen($values[$column] ?? '') > self::TEXT_MAX_LENGTH) {
                $errors[] = $error;
            }
        }

        // at most 9 digits: always fits the unsigned integer column
        if (array_key_exists('priority', $values) && preg_match('/^\d{1,9}$/', $values['priority']) !== 1) {
            $errors[] = 'INVALID_PRIORITY';
        }

        if (array_key_exists('active', $values) && !isset(self::BOOLEAN_VALUES[mb_strtolower($values['active'])])) {
            $errors[] = 'INVALID_ACTIVE';
        }

        if (array_key_exists('link_no_follow', $values) && !isset(self::BOOLEAN_VALUES[mb_strtolower($values['link_no_follow'])])) {
            $errors[] = 'INVALID_NO_FOLLOW';
        }

        if (array_key_exists('link_target', $values) && $values['link_target'] !== '' && LinkTarget::tryFrom($values['link_target']) === null) {
            $errors[] = 'INVALID_LINK_TARGET';
        }

        return [...$errors, ...$this->validateLink($values, $banners[$id], $siteId, $targets)];
    }

    /**
     * @param array<string, string>      $values
     * @param array<string, object|null> $targets
     *
     * @return list<string>
     */
    private function validateLink(array $values, Banner $banner, Uuid $siteId, array &$targets): array
    {
        if (!array_key_exists('link_type', $values)) {
            // no type in the file: the present targets are set as they are, the type stays
            $errors = [];

            if (($values['link_page'] ?? '') !== '' && $this->findTarget(Page::class, $siteId, $values['link_page'], $targets) === null) {
                $errors[] = 'LINK_PAGE_NOT_FOUND';
            }

            if (($values['link_article'] ?? '') !== '' && $this->findTarget(Article::class, $siteId, $values['link_article'], $targets) === null) {
                $errors[] = 'LINK_ARTICLE_NOT_FOUND';
            }

            return $errors;
        }

        $type = $values['link_type'];

        if ($type !== '' && LinkType::tryFrom($type) === null) {
            return ['INVALID_LINK_TYPE'];
        }

        // the cell of the file, or the current value when the column is absent
        return match ($type) {
            LinkType::Page->value => $this->validateEntityTarget(
                Page::class,
                'LINK_PAGE_NOT_FOUND',
                $values['link_page'] ?? $banner->getLinkPage()?->getSlug() ?? '',
                // a banner already of this type without a target stays as it is
                $banner->getLinkType() === $type && $banner->getLinkPage() === null,
                $siteId,
                $targets,
            ),
            LinkType::Article->value => $this->validateEntityTarget(
                Article::class,
                'LINK_ARTICLE_NOT_FOUND',
                $values['link_article'] ?? $banner->getLinkArticle()?->getSlug() ?? '',
                $banner->getLinkType() === $type && $banner->getLinkArticle() === null,
                $siteId,
                $targets,
            ),
            // "link" without a url is the default of a new banner (no link is shown): the exported file must import back
            LinkType::Link->value => ($values['link_url'] ?? $banner->getLinkUrl() ?? '') === '' && $banner->getLinkType() !== $type
                ? ['LINK_TARGET_REQUIRED']
                : [],
            default => [],
        };
    }

    /**
     * @param class-string               $class
     * @param array<string, object|null> $targets
     *
     * @return list<string>
     */
    private function validateEntityTarget(string $class, string $notFound, string $slug, bool $unchanged, Uuid $siteId, array &$targets): array
    {
        if ($slug === '') {
            return $unchanged ? [] : ['LINK_TARGET_REQUIRED'];
        }

        return $this->findTarget($class, $siteId, $slug, $targets) === null ? [$notFound] : [];
    }

    /**
     * @param class-string               $class   Page::class or Article::class
     * @param array<string, object|null> $targets
     */
    private function findTarget(string $class, Uuid $siteId, string $slug, array &$targets): ?object
    {
        $key = $class . ':' . $slug;

        if (!array_key_exists($key, $targets)) {
            $found = ($class === Page::class ? $this->pageRepository : $this->articleRepository)->findOneBySiteIdAndSlug($siteId, $slug);

            $targets[$key] = $found instanceof $class ? $found : null;
        }

        return $targets[$key];
    }

    /**
     * Sets only the values which differ: an unchanged cell must not create a translation.
     *
     * @param array<string, string>      $values
     * @param array<string, object|null> $targets
     */
    private function apply(Banner $banner, array $values, Uuid $siteId, array &$targets): bool
    {
        $changed = false;

        foreach (['title' => ['getTitle', 'setTitle'], 'image_alt' => ['getImageAlt', 'setImageAlt']] as $column => [$get, $set]) {
            if (array_key_exists($column, $values) && ($banner->$get() ?? '') !== $values[$column]) {
                $banner->$set($values[$column] === '' ? null : $values[$column]);
                $changed = true;
            }
        }

        if (array_key_exists('priority', $values) && (int) $values['priority'] !== $banner->getPriority()) {
            $banner->setPriority((int) $values['priority']);
            $changed = true;
        }

        if (array_key_exists('active', $values)) {
            $active = self::BOOLEAN_VALUES[mb_strtolower($values['active'])];

            if ($active !== $banner->isActive()) {
                $banner->setActive($active);
                $changed = true;
            }
        }

        if (array_key_exists('link_no_follow', $values)) {
            $noFollow = self::BOOLEAN_VALUES[mb_strtolower($values['link_no_follow'])];

            if ($noFollow !== $banner->isLinkNoFollow()) {
                $banner->setLinkNoFollow($noFollow);
                $changed = true;
            }
        }

        if (array_key_exists('link_target', $values)) {
            $target = $values['link_target'] === '' ? null : $values['link_target'];

            if ($target !== $banner->getLinkTarget()) {
                $banner->setLinkTarget($target);
                $changed = true;
            }
        }

        $changed = $this->applyLink($banner, $values, $siteId, $targets) || $changed;

        if ($changed) {
            // the admin shows "changed at" from it, a change of a translation alone does not touch the banner
            $banner->preUpdate();
        }

        return $changed;
    }

    /**
     * @param array<string, string>      $values
     * @param array<string, object|null> $targets
     */
    private function applyLink(Banner $banner, array $values, Uuid $siteId, array &$targets): bool
    {
        if (array_key_exists('link_type', $values)) {
            // the type decides which target is used, the others are cleared
            $type = $values['link_type'] === '' ? null : $values['link_type'];
            $url  = $type === LinkType::Link->value
                ? (array_key_exists('link_url', $values) ? ($values['link_url'] === '' ? null : $values['link_url']) : $banner->getLinkUrl())
                : null;
            $page = $type === LinkType::Page->value
                ? $this->findTarget(Page::class, $siteId, $values['link_page'] ?? $banner->getLinkPage()?->getSlug() ?? '', $targets)
                : null;
            $article = $type === LinkType::Article->value
                ? $this->findTarget(Article::class, $siteId, $values['link_article'] ?? $banner->getLinkArticle()?->getSlug() ?? '', $targets)
                : null;
        } else {
            $type = $banner->getLinkType();
            $url  = array_key_exists('link_url', $values) ? ($values['link_url'] === '' ? null : $values['link_url']) : $banner->getLinkUrl();
            $page = array_key_exists('link_page', $values)
                ? ($values['link_page'] === '' ? null : $this->findTarget(Page::class, $siteId, $values['link_page'], $targets))
                : $banner->getLinkPage();
            $article = array_key_exists('link_article', $values)
                ? ($values['link_article'] === '' ? null : $this->findTarget(Article::class, $siteId, $values['link_article'], $targets))
                : $banner->getLinkArticle();
        }

        $changed = false;

        if ($type !== $banner->getLinkType()) {
            $banner->setLinkType($type);
            $changed = true;
        }

        if ($url !== $banner->getLinkUrl()) {
            $banner->setLinkUrl($url);
            $changed = true;
        }

        if ($page !== $banner->getLinkPage()) {
            $banner->setLinkPage($page);
            $changed = true;
        }

        if ($article !== $banner->getLinkArticle()) {
            $banner->setLinkArticle($article);
            $changed = true;
        }

        return $changed;
    }
}
