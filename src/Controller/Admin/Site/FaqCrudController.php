<?php

declare(strict_types=1);

namespace App\Controller\Admin\Site;

use App\Admin\AbstractAdmin;
use App\Entity\Faq\Faq;
use App\Message\Command\Site\ImportSiteFaqItemsCommand;
use App\Repository\Faq\FaqItemRepository;
use App\Security\Voter\Admin\Site\FaqVoter;
use App\Security\Voter\VoterSubject;
use App\Service\Faq\FaqItemCsv;
use App\Service\MessageBusHandler;
use Gedmo\Translatable\TranslatableListener;
use Sonata\AdminBundle\Datagrid\ProxyQueryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Service\Attribute\Required;

use function array_slice;
use function count;
use function date;
use function fclose;
use function fopen;
use function implode;
use function in_array;
use function iterator_to_array;
use function preg_replace;
use function sprintf;

class FaqCrudController extends AbstractSiteRootCrudController
{
    // how many FAQs without a slug the error message names
    private const int NO_SLUG_LISTED = 10;

    private FaqItemCsv $faqItemCsv;
    private FaqItemRepository $faqItemRepository;
    private MessageBusHandler $messageBusHandler;
    private TranslatableListener $translatableListener;
    private array $locales;
    private string $defaultLocale;

    #[Required]
    public function initCsv(
        FaqItemCsv $faqItemCsv,
        FaqItemRepository $faqItemRepository,
        MessageBusHandler $messageBusHandler,

        #[Autowire(service: 'stof_doctrine_extensions.listener.translatable')]
        TranslatableListener $translatableListener,

        #[Autowire(param: 'locales')]
        array $locales,

        #[Autowire(param: 'default_locale')]
        string $defaultLocale,
    ): void {
        $this->faqItemCsv           = $faqItemCsv;
        $this->faqItemRepository    = $faqItemRepository;
        $this->messageBusHandler    = $messageBusHandler;
        $this->translatableListener = $translatableListener;
        $this->locales              = $locales;
        $this->defaultLocale        = $defaultLocale;
    }

    /**
     * Exports the questions and answers of the FAQs matching the list filters, not the FAQs themselves.
     */
    public function exportAction(Request $request): Response
    {
        $this->admin->checkAccess('export');

        if ($response = $this->preList($request)) {
            return $response;
        }

        $datagrid = $this->admin->getDatagrid();
        $datagrid->buildPager();

        $query = $datagrid->getQuery();
        $query->setFirstResult(null);
        $query->setMaxResults(null);

        return $this->createExportResponse($request, $query);
    }

    /**
     * The batch action "export": the selected FAQs, or all the filtered ones when "all elements" is chosen.
     */
    public function batchActionExport(ProxyQueryInterface $query, Request $request): Response
    {
        $this->admin->checkAccess('export');

        if ($response = $this->preList($request)) {
            return $response;
        }

        return $this->createExportResponse($request, $query);
    }

    private function createExportResponse(Request $request, ProxyQueryInterface $query): Response
    {
        $locale = $this->resolveContentLocale($request);

        // no fallback: an untranslated cell stays empty
        $this->translatableListener->setTranslatableLocale($locale);
        $this->translatableListener->setTranslationFallback(false);

        $faqs   = [];
        $faqIds = [];
        $noSlug = [];

        foreach (iterator_to_array($query->execute()) as $faq) {
            $faqs[]   = $faq;
            $faqIds[] = $faq->getId();

            if ((string) $faq->getSlug() === '') {
                $noSlug[] = (string) $faq->getTitle() ?: (string) $faq->getId();
            }
        }

        // a row is found by the slug: a FAQ without one cannot be imported back
        if ($noSlug) {
            $this->addErrorFlash(
                'FAQ_EXPORT.ERROR.NO_SLUG',
                ['%FAQS%' => implode(', ', array_slice($noSlug, 0, self::NO_SLUG_LISTED)) . (count($noSlug) > self::NO_SLUG_LISTED ? ', ...' : '')],
            );

            return $this->redirectToRoute(
                $this->admin->getRoutes()->get('list')->getDefault('_sonata_name'),
                ['id' => $this->resolveSiteFromRootRequest($request)->getId(), 'tl' => $locale],
            );
        }

        $items    = $this->faqItemRepository->findByFaqIds($faqIds);
        $filename = sprintf(
            'faq_%s_%s_%s.csv',
            preg_replace('/[^A-Za-z0-9.-]+/', '-', (string) $this->resolveSiteFromRootRequest($request)->getDomain()),
            $locale,
            date('Y_m_d_H_i_s'),
        );

        return new StreamedResponse(
            function () use ($faqs, $items): void {
                $stream = fopen('php://output', 'w');
                $this->faqItemCsv->write($faqs, $items, $stream);
                fclose($stream);
            },
            Response::HTTP_OK,
            [
                'Content-Type'        => 'text/csv; charset=UTF-8',
                'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename),
            ],
        );
    }

    public function importAction(Request $request): Response
    {
        $this->admin->checkAccess('import');

        if ($response = $this->preList($request)) {
            return $response;
        }

        $locale = $this->resolveContentLocale($request);
        $errors = [];
        $form   = $this->createImportForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $file = $this->faqItemCsv->read(
                $form->get('file')->getData()->getPathname(),
                $form->get('delimiter')->getData(),
                $form->get('enclosure')->getData(),
            );
            $errors = $file->errors;

            if (!$errors) {
                $result = $this->messageBusHandler->handleCommand(
                    new ImportSiteFaqItemsCommand(
                        $this->resolveSiteFromRootRequest($request)->getId(),
                        $locale,
                        $file->rows,
                    )
                );

                if (!$errors = $result->errors) {
                    $this->addSuccessFlash(
                        'FAQ_IMPORT.FLASH.SUCCESS',
                        ['%CREATED%' => $result->created, '%UPDATED%' => $result->updated, '%UNCHANGED%' => $result->unchanged],
                    );

                    return $this->redirectToRoute(
                        $this->admin->getRoutes()->get('list')->getDefault('_sonata_name'),
                        ['id' => $this->resolveSiteFromRootRequest($request)->getId(), 'tl' => $locale],
                    );
                }
            }
        }

        return $this->renderWithExtraParams('admin/CRUD/faq/import.html.twig', [
            'action'  => 'import',
            'form'    => $form->createView(),
            'errors'  => $errors,
            'locale'  => $locale,
            'columns' => FaqItemCsv::COLUMNS,
        ]);
    }

    private function createImportForm(): FormInterface
    {
        return $this->createFormBuilder()
            ->add('file', FileType::class, [
                'label'              => 'FAQ_IMPORT.LABEL.FILE',
                'translation_domain' => 'admin-messages',
                'constraints'        => [new Assert\NotNull(), new Assert\File(maxSize: '2M')],
                'attr'               => ['accept' => '.csv,text/csv'],
            ])
            ->add('delimiter', TextType::class, $this->getCsvCharacterOptions('FAQ_IMPORT.LABEL.DELIMITER', AbstractAdmin::CSV_DELIMITER))
            ->add('enclosure', TextType::class, $this->getCsvCharacterOptions('FAQ_IMPORT.LABEL.ENCLOSURE', AbstractAdmin::CSV_ENCLOSURE))
            ->getForm();
    }

    private function getCsvCharacterOptions(string $label, string $default): array
    {
        return [
            'label'              => $label,
            'translation_domain' => 'admin-messages',
            'data'               => $default,
            // a tab is a valid delimiter
            'trim' => false,
            // short field, centered text; the inline style wins over the full width of .form-control
            'attr' => [
                'maxlength' => 1,
                'class'     => 'text-center',
                'style'     => 'width: 5em; max-width: 5em; text-align: center;',
            ],
            // 5px offset on the right of the label
            'label_attr' => ['style' => 'margin-right: 5px;'],
            // one byte, as fgetcsv() requires
            'constraints' => [new Assert\NotBlank(), new Assert\Regex('/^[^\r\n]\z/')],
        ];
    }

    /**
     * The language of the texts, chosen with the switcher of the list. It comes from the URL: check it.
     */
    private function resolveContentLocale(Request $request): string
    {
        $locale = $request->query->getString('tl');

        return in_array($locale, $this->locales, true) ? $locale : $this->defaultLocale;
    }

    protected function preList(Request $request): ?Response
    {
        $site = $this->resolveSiteFromRootRequest($request);

        return $this->handlePreActionAccess(
            FaqVoter::LIST,
            new VoterSubject($site->getId(), Faq::class),
        );
    }

    protected function preShow(Request $request, object $object): ?Response
    {
        $site = $this->resolveSiteFromRootRequest($request);

        return $this->handlePreActionAccess(
            FaqVoter::VIEW,
            new VoterSubject($site->getId(), $object),
        );
    }

    protected function preCreate(Request $request, object $object): ?Response
    {
        $site = $this->resolveSiteFromRootRequest($request);

        return $this->handlePreActionAccess(
            FaqVoter::CREATE,
            new VoterSubject($site->getId(), Faq::class),
        );
    }

    protected function preEdit(Request $request, object $object): ?Response
    {
        $site = $this->resolveSiteFromRootRequest($request);

        return $this->handlePreActionAccess(
            FaqVoter::UPDATE,
            new VoterSubject($site->getId(), $object),
        );
    }

    protected function preDelete(Request $request, object $object): ?Response
    {
        $site = $this->resolveSiteFromRootRequest($request);

        return $this->handlePreActionAccess(
            FaqVoter::DELETE,
            new VoterSubject($site->getId(), $object),
        );
    }
}
