<?php

declare(strict_types=1);

namespace App\MessageHandler\Command\Site;

use App\Contract\MessageHandler\CommandHandlerInterface;
use App\DTO\Faq\FaqImportError;
use App\DTO\Faq\FaqImportResult;
use App\Entity\Faq\FaqItem;
use App\Message\Command\Site\ImportSiteFaqItemsCommand;
use App\Repository\Faq\FaqItemRepository;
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
use function str_replace;
use function strlen;

/**
 * Updates the FAQ items of a site from CSV rows. It never creates or deletes them.
 */
readonly class ImportSiteFaqItemsHandler implements CommandHandlerInterface
{
    private const int QUESTION_MAX_LENGTH = 255;
    private const int ANSWER_MAX_BYTES    = 65535;
    private const array ACTIVE_VALUES     = ['1' => true, 'true' => true, 'yes' => true, '0' => false, 'false' => false, 'no' => false];

    public function __construct(
        private FaqItemRepository $faqItemRepository,
        private EntityManagerInterface $em,
        #[Autowire(service: 'stof_doctrine_extensions.listener.translatable')]
        private TranslatableListener $translatableListener,
    ) {
    }

    public function __invoke(ImportSiteFaqItemsCommand $command): FaqImportResult
    {
        $items  = $this->loadItems($command);
        $errors = [];
        $seen   = [];

        // validate every row before any entity is changed: all or nothing
        foreach ($command->rows as ['line' => $line, 'values' => $values]) {
            foreach ($this->validate($values, $items, $seen) as $error) {
                $errors[] = new FaqImportError($line, 'FAQ_IMPORT.ERROR.' . $error);
            }
        }

        if ($errors) {
            return new FaqImportResult(errors: $errors);
        }

        $updated = 0;

        foreach ($command->rows as ['values' => $values]) {
            $updated += (int) $this->apply($items[mb_strtolower($values['id'])], $values);
        }

        // the command bus flushes and wraps it in a transaction
        return new FaqImportResult($updated, count($command->rows) - $updated);
    }

    /**
     * @return array<string, FaqItem> the items of the site found by the rows, in the locale of the import
     */
    private function loadItems(ImportSiteFaqItemsCommand $command): array
    {
        $this->translatableListener->setTranslatableLocale($command->locale);
        $this->translatableListener->setTranslationFallback(false);

        $ids   = array_filter(array_column(array_column($command->rows, 'values'), 'id'), Uuid::isValid(...));
        $items = [];

        foreach ($this->faqItemRepository->findByIdsAndSiteId(array_map(Uuid::fromString(...), $ids), $command->siteId) as $item) {
            $item->setLocale($command->locale);
            // reload: the item may have been loaded in another locale before
            $this->em->refresh($item);

            $items[(string) $item->getId()] = $item;
        }

        return $items;
    }

    /**
     * @param array<string, string>  $values
     * @param array<string, FaqItem> $items
     * @param array<string, true>    $seen
     *
     * @return list<string>
     */
    private function validate(array $values, array $items, array &$seen): array
    {
        $id = mb_strtolower($values['id']);

        if (!Uuid::isValid($id)) {
            return ['INVALID_ID'];
        }

        if (isset($seen[$id])) {
            return ['DUPLICATE_ID'];
        }

        $seen[$id] = true;

        if (!isset($items[$id])) {
            return ['NOT_FOUND'];
        }

        $errors = [];

        if (mb_strlen($values['question'] ?? '') > self::QUESTION_MAX_LENGTH) {
            $errors[] = 'QUESTION_TOO_LONG';
        }

        if (strlen($values['answer'] ?? '') > self::ANSWER_MAX_BYTES) {
            $errors[] = 'ANSWER_TOO_LONG';
        }

        // at most 9 digits: always fits the unsigned integer column
        if (array_key_exists('position', $values) && preg_match('/^\d{1,9}$/', $values['position']) !== 1) {
            $errors[] = 'INVALID_POSITION';
        }

        if (array_key_exists('active', $values) && !isset(self::ACTIVE_VALUES[mb_strtolower($values['active'])])) {
            $errors[] = 'INVALID_ACTIVE';
        }

        return $errors;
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
