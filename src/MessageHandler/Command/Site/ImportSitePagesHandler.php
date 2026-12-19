<?php

declare(strict_types=1);

namespace App\MessageHandler\Command\Site;

use App\Contract\Dictionary\PageSitemapChangeFrequency;
use App\Contract\Dictionary\PageSitemapPriority;
use App\Contract\Dictionary\PageType;
use App\Contract\MessageHandler\CommandHandlerInterface;
use App\DTO\Page\PageImportError;
use App\DTO\Page\PageImportResult;
use App\Entity\Page\AbstractPage;
use App\Entity\Page\Article;
use App\Entity\Page\Page;
use App\Entity\Site\Site;
use App\Message\Command\Site\ImportSitePagesCommand;
use App\Repository\Page\ArticleRepository;
use App\Repository\Page\PageRepository;
use App\Service\Page\PageCsv;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\TranslatableListener;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function array_key_exists;
use function count;
use function mb_strtolower;
use function str_replace;

/**
 * Updates the pages (or the articles) of a site from CSV rows and creates the rows with an unknown slug,
 * the latter only in the default language. It never deletes, and never sets the homepage.
 */
readonly class ImportSitePagesHandler implements CommandHandlerInterface
{
    // the default of AbstractPage::$indexed (SitemapEntityTrait)
    private const bool DEFAULT_INDEXED = true;

    public function __construct(
        private PageRepository $pageRepository,
        private ArticleRepository $articleRepository,
        private EntityManagerInterface $em,
        private PageImportRules $rules,
        #[Autowire(service: 'stof_doctrine_extensions.listener.translatable')]
        private TranslatableListener $translatableListener,
        #[Autowire(param: 'default_locale')]
        private string $defaultLocale,
    ) {
    }

    public function __invoke(ImportSitePagesCommand $command): PageImportResult
    {
        $this->translatableListener->setTranslatableLocale($command->locale);
        $this->translatableListener->setTranslationFallback(false);

        $isDefaultLocale = $command->locale === $this->defaultLocale;
        $own             = $command->type === PageType::Page ? $this->pageRepository : $this->articleRepository;
        $other           = $command->type === PageType::Page ? $this->articleRepository : $this->pageRepository;

        $existing = [];
        $errors   = [];
        $seen     = [];

        // validate every row before any entity is changed: all or nothing
        foreach ($command->rows as ['line' => $line, 'values' => $values]) {
            $slug = $values['slug'] ?? '';

            if ($slug !== '' && isset($seen[$slug])) {
                $errors[] = new PageImportError($line, 'PAGE_IMPORT.ERROR.DUPLICATE_SLUG');

                continue;
            }

            $seen[$slug] = true;

            $page = $slug === '' ? null : $own->findOneBySiteIdAndSlug($command->siteId, $slug);

            if ($page !== null) {
                $page->setLocale($command->locale);
                // reload: the page may have been loaded in another locale before
                $this->em->refresh($page);
                $existing[$slug] = $page;
            }

            $existsInOtherType = $page === null && $slug !== '' && $other->findOneBySiteIdAndSlug($command->siteId, $slug) !== null;

            foreach ($this->rules->check(
                $values,
                $page !== null,
                $existsInOtherType,
                $isDefaultLocale,
                (bool) $page?->isHomepage(),
                (bool) $page?->isActive(),
                $page?->getRedirect(),
            ) as [$key, $params]) {
                $errors[] = new PageImportError($line, 'PAGE_IMPORT.ERROR.' . $key, $params);
            }
        }

        if ($errors) {
            return new PageImportResult(errors: $errors);
        }

        $created   = 0;
        $updated   = 0;
        $siteProxy = null;

        foreach ($command->rows as ['values' => $values]) {
            $page = $existing[$values['slug']] ?? null;

            if ($page === null) {
                $siteProxy ??= $this->em->getReference(Site::class, $command->siteId);
                $page = $command->type === PageType::Page ? new Page() : new Article();
                $page->setSite($siteProxy)->setSlug($values['slug'])->setLocale($command->locale)->setActive(false);
                $this->apply($page, $values);
                $this->em->persist($page);
                $created++;

                continue;
            }

            $updated += (int) $this->apply($page, $values);
        }

        // the command bus flushes and wraps it in a transaction
        return new PageImportResult($created, $updated, count($command->rows) - $created - $updated);
    }

    /**
     * @param array<string, string> $values
     */
    private function apply(AbstractPage $page, array $values): bool
    {
        $changed = false;

        foreach (PageCsv::TEXT_FIELDS as $column => [$getter, $setter]) {
            if (!array_key_exists($column, $values) || !$page instanceof Page && $column === 'related_articles_title') {
                continue;
            }

            if ($this->differs($page->$getter(), $values[$column])) {
                $page->$setter($values[$column] === '' ? null : $values[$column]);
                $changed = true;
            }
        }

        if (array_key_exists('active', $values)) {
            $active = PageImportRules::BOOLEAN_VALUES[mb_strtolower($values['active'])];

            if ($active !== $page->isActive()) {
                $page->setActive($active);
                $changed = true;
            }
        }

        // an empty cell means "not set": the default value of the entity
        if (array_key_exists('indexed', $values)) {
            $indexed = $values['indexed'] === '' ? self::DEFAULT_INDEXED : PageImportRules::BOOLEAN_VALUES[mb_strtolower($values['indexed'])];

            if ($indexed !== $page->isIndexed()) {
                $page->setIndexed($indexed);
                $changed = true;
            }
        }

        if (array_key_exists('sitemap_change_frequency', $values)) {
            $frequency = $values['sitemap_change_frequency'] === '' ? PageSitemapChangeFrequency::DEFAULT : $values['sitemap_change_frequency'];

            if ($frequency !== $page->getSitemapChangeFrequency()) {
                $page->setSitemapChangeFrequency($frequency);
                $changed = true;
            }
        }

        if (array_key_exists('sitemap_priority', $values)) {
            $priority = $values['sitemap_priority'] === '' ? PageSitemapPriority::DEFAULT : PageImportRules::normalizePriority($values['sitemap_priority']);

            if ($priority !== (float) $page->getSitemapPriority()) {
                $page->setSitemapPriority($priority);
                $changed = true;
            }
        }

        if ($changed && $page->getCreatedAt() !== null) {
            // the admin shows "changed at" from it, a change of a translation alone does not touch the page
            $page->preUpdate();
        }

        return $changed;
    }

    private function differs(?string $current, string $new): bool
    {
        // the editor stores "\r\n", a CSV file is read with "\n"
        return str_replace("\r\n", "\n", $current ?? '') !== $new;
    }
}
