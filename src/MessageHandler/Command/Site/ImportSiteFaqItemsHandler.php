<?php

declare(strict_types=1);

namespace App\MessageHandler\Command\Site;

use App\Contract\MessageHandler\CommandHandlerInterface;
use App\DTO\Faq\FaqImportError;
use App\DTO\Faq\FaqImportResult;
use App\Entity\Faq\Faq;
use App\Entity\Faq\FaqItem;
use App\Entity\Site\Site;
use App\Message\Command\Site\ImportSiteFaqItemsCommand;
use App\Repository\Faq\FaqRepository;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\TranslatableListener;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function array_column;
use function array_key_exists;
use function array_unique;
use function array_values;
use function count;
use function mb_strlen;
use function mb_strtolower;
use function preg_match;
use function str_replace;
use function strlen;

/**
 * Updates and creates the FAQs and the FAQ items of a site from CSV rows. It never deletes anything.
 *
 * A row is found by the slug of the FAQ and the position of the question in it. A FAQ or a question that does not exist
 * is created, but only from a file in the default language: the texts of the other languages are translations of it.
 * A row with an empty position, active, question and answer sets only the title of the FAQ.
 */
readonly class ImportSiteFaqItemsHandler implements CommandHandlerInterface
{
    private const int TITLE_MAX_LENGTH = 255;
    private const int ANSWER_MAX_BYTES = 65535;
    private const array ACTIVE_VALUES  = ['1' => true, 'true' => true, 'yes' => true, '0' => false, 'false' => false, 'no' => false];
    // what the API route accepts
    private const string SLUG_PATTERN = '/^[A-Za-z0-9_-]{1,255}$/';

    public function __construct(
        private FaqRepository $faqRepository,
        private EntityManagerInterface $em,
        #[Autowire(service: 'stof_doctrine_extensions.listener.translatable')]
        private TranslatableListener $translatableListener,
        #[Autowire(param: 'default_locale')]
        private string $defaultLocale,
    ) {
    }

    public function __invoke(ImportSiteFaqItemsCommand $command): FaqImportResult
    {
        $this->translatableListener->setTranslatableLocale($command->locale);
        $this->translatableListener->setTranslationFallback(false);

        $faqs      = $this->loadFaqs($command);
        $canCreate = $command->locale === $this->defaultLocale;
        $errors    = [];
        $seen      = [];

        // validate every row before any entity is changed: all or nothing
        foreach ($command->rows as ['line' => $line, 'values' => $values]) {
            foreach ($this->validate($values, $faqs, $canCreate, $seen) as $error) {
                $errors[] = new FaqImportError($line, 'FAQ_IMPORT.ERROR.' . $error);
            }
        }

        if ($errors) {
            return new FaqImportResult(errors: $errors);
        }

        $created = 0;
        $updated = 0;

        foreach ($command->rows as ['values' => $values]) {
            [$changed, $isNew] = $this->applyRow($command, $values, $faqs);

            $created += (int) $isNew;
            $updated += (int) ($changed && !$isNew);
        }

        // the command bus flushes and wraps it in a transaction
        return new FaqImportResult($updated, count($command->rows) - $updated - $created, [], $created);
    }

    /**
     * The FAQs of the site named by the rows, in the locale of the import, with their items by position.
     *
     * @return array<string, array{faq: Faq, items: array<int, list<FaqItem>>}> by the lowercase slug
     */
    private function loadFaqs(ImportSiteFaqItemsCommand $command): array
    {
        $slugs = [];

        foreach (array_column($command->rows, 'values') as $values) {
            if (($values['slug'] ?? '') !== '') {
                $slugs[] = $values['slug'];
            }
        }

        $faqs = [];

        if (!$slugs) {
            return $faqs;
        }

        foreach ($this->faqRepository->findBySiteIdAndSlugs($command->siteId, array_values(array_unique($slugs))) as $faq) {
            $faq->setLocale($command->locale);
            // reload: the FAQ may have been loaded in another locale before
            $this->em->refresh($faq);

            $key        = mb_strtolower((string) $faq->getSlug());
            $faqs[$key] = ['faq' => $faq, 'items' => []];

            foreach ($faq->getItems() as $item) {
                $item->setLocale($command->locale);
                $this->em->refresh($item);

                $faqs[$key]['items'][$item->getPosition()][] = $item;
            }
        }

        return $faqs;
    }

    /**
     * @param array<string, string>                                            $values
     * @param array<string, array{faq: Faq, items: array<int, list<FaqItem>>}> $faqs
     * @param array<string, true>                                              $seen
     *
     * @return list<string> the error keys of the row
     */
    private function validate(array $values, array $faqs, bool $canCreate, array &$seen): array
    {
        $slug = $values['slug'] ?? '';

        if ($slug === '') {
            return ['SLUG_REQUIRED'];
        }

        if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            return ['INVALID_SLUG'];
        }

        $key    = mb_strtolower($slug);
        $title  = $values['faq_title'] ?? '';
        $errors = [];

        if (mb_strlen($title) > self::TITLE_MAX_LENGTH) {
            $errors[] = 'FAQ_TITLE_TOO_LONG';
        }

        if (!isset($faqs[$key])) {
            if (!$canCreate) {
                return ['FAQ_NOT_FOUND'];
            }

            // the first row of a new FAQ names it
            if (!isset($seen['faq:' . $key]) && $title === '') {
                $errors[] = 'FAQ_TITLE_REQUIRED';
            }
        }

        $seen['faq:' . $key] = true;

        if ($this->isFaqOnly($values)) {
            return $errors;
        }

        if (mb_strlen($values['question'] ?? '') > self::TITLE_MAX_LENGTH) {
            $errors[] = 'QUESTION_TOO_LONG';
        }

        if (strlen($values['answer'] ?? '') > self::ANSWER_MAX_BYTES) {
            $errors[] = 'ANSWER_TOO_LONG';
        }

        if (array_key_exists('active', $values) && !isset(self::ACTIVE_VALUES[mb_strtolower($values['active'])])) {
            $errors[] = 'INVALID_ACTIVE';
        }

        // at most 9 digits: always fits the unsigned integer column
        if (preg_match('/^\d{1,9}$/', $values['position'] ?? '') !== 1) {
            return [...$errors, 'INVALID_POSITION'];
        }

        $position = (int) $values['position'];

        if (isset($seen[$key . '#' . $position])) {
            return [...$errors, 'DUPLICATE_ROW'];
        }

        $seen[$key . '#' . $position] = true;

        $existing = $faqs[$key]['items'][$position] ?? [];

        if (count($existing) > 1) {
            $errors[] = 'AMBIGUOUS_POSITION';
        } elseif (!$existing && !$canCreate) {
            $errors[] = 'ITEM_NOT_FOUND';
        } elseif (!$existing && ($values['question'] ?? '') === '') {
            $errors[] = 'QUESTION_REQUIRED';
        }

        return $errors;
    }

    /**
     * A row for a FAQ without questions: it sets only the title of the FAQ.
     *
     * @param array<string, string> $values
     */
    private function isFaqOnly(array $values): bool
    {
        foreach (['position', 'active', 'question', 'answer'] as $column) {
            if (($values[$column] ?? '') !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Finds or creates the FAQ and the item of a validated row.
     *
     * @param array<string, string>                                            $values
     * @param array<string, array{faq: Faq, items: array<int, list<FaqItem>>}> $faqs
     *
     * @return array{bool, bool} [changed, a FAQ or an item was created]
     */
    private function applyRow(ImportSiteFaqItemsCommand $command, array $values, array &$faqs): array
    {
        $key     = mb_strtolower($values['slug']);
        $title   = $values['faq_title'] ?? '';
        $changed = false;
        $created = false;

        if (!isset($faqs[$key])) {
            $faq = (new Faq())
                ->setSite($this->em->getReference(Site::class, $command->siteId))
                ->setSlug($values['slug'])
                ->setActive(true)
                ->setLocale($command->locale);
            $faq->setTitle($title);
            $this->em->persist($faq);

            $faqs[$key] = ['faq' => $faq, 'items' => []];
            $created    = true;
        } elseif ($title !== '' && $this->differs($faqs[$key]['faq']->getTitle(), $title)) {
            $faqs[$key]['faq']->setTitle($title);
            $faqs[$key]['faq']->preUpdate();
            $changed = true;
        }

        if ($this->isFaqOnly($values)) {
            return [$changed || $created, $created];
        }

        $position = (int) $values['position'];
        $item     = $faqs[$key]['items'][$position][0] ?? null;

        if ($item === null) {
            $item = (new FaqItem())->setActive(true)->setPosition($position)->setLocale($command->locale);
            $faqs[$key]['faq']->addItem($item);
            $this->em->persist($item);

            $faqs[$key]['items'][$position] = [$item];
            $created                        = true;
        }

        return [$this->apply($item, $values) || $changed || $created, $created];
    }

    /**
     * Sets only the values which differ: an unchanged cell must not create a translation.
     *
     * @param array<string, string> $values
     */
    private function apply(FaqItem $item, array $values): bool
    {
        $changed = false;

        if (array_key_exists('question', $values) && $this->differs($item->getTitle(), $values['question'])) {
            $item->setTitle($values['question'] === '' ? null : $values['question']);
            $changed = true;
        }

        if (array_key_exists('answer', $values) && $this->differs($item->getContent(), $values['answer'])) {
            $item->setContent($values['answer'] === '' ? null : $values['answer']);
            $changed = true;
        }

        if (array_key_exists('position', $values) && (int) $values['position'] !== $item->getPosition()) {
            $item->setPosition((int) $values['position']);
            $changed = true;
        }

        if (array_key_exists('active', $values)) {
            $active = self::ACTIVE_VALUES[mb_strtolower($values['active'])];

            if ($active !== $item->isActive()) {
                $item->setActive($active);
                $changed = true;
            }
        }

        if ($changed) {
            // the admin shows "changed at" from it, a change of a translation alone does not touch the item
            $item->preUpdate();
        }

        return $changed;
    }

    private function differs(?string $current, string $new): bool
    {
        // the editor stores "\r\n", a CSV file is read with "\n"
        return str_replace("\r\n", "\n", $current ?? '') !== $new;
    }
}
