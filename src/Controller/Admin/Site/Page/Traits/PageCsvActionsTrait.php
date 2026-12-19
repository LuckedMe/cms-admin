<?php

declare(strict_types=1);

namespace App\Controller\Admin\Site\Page\Traits;

use App\Admin\AbstractAdmin;
use App\Contract\Dictionary\PageType;
use App\Entity\Page\AbstractPage;
use App\Message\Command\Site\ImportSitePagesCommand;
use App\Repository\Page\ArticleRepository;
use App\Repository\Page\PageRepository;
use App\Security\Voter\Admin\Site\PageVoter;
use App\Security\Voter\VoterSubject;
use App\Service\MessageBusHandler;
use App\Service\Page\PageCsv;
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
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Service\Attribute\Required;

use function date;
use function fclose;
use function fopen;
use function in_array;
use function iterator_to_array;
use function preg_replace;
use function sprintf;

/**
 * CSV export / import of the pages or of the articles of a site (the matching admin: PageCsvAdminTrait).
 * The controller tells the type with getPageType() and has to implement preList().
 */
trait PageCsvActionsTrait
{
    private PageCsv $pageCsv;
    private PageRepository $csvPageRepository;
    private ArticleRepository $csvArticleRepository;
    private MessageBusHandler $csvMessageBusHandler;
    private TranslatableListener $csvTranslatableListener;
    private array $csvLocales;
    private string $csvDefaultLocale;

    abstract protected function getPageType(): PageType;

    #[Required]
    public function initPageCsv(
        PageCsv $pageCsv,
        PageRepository $pageRepository,
        ArticleRepository $articleRepository,
        MessageBusHandler $messageBusHandler,

        #[Autowire(service: 'stof_doctrine_extensions.listener.translatable')]
        TranslatableListener $translatableListener,

        #[Autowire(param: 'locales')]
        array $locales,

        #[Autowire(param: 'default_locale')]
        string $defaultLocale,
    ): void {
        $this->pageCsv                 = $pageCsv;
        $this->csvPageRepository       = $pageRepository;
        $this->csvArticleRepository    = $articleRepository;
        $this->csvMessageBusHandler    = $messageBusHandler;
        $this->csvTranslatableListener = $translatableListener;
        $this->csvLocales              = $locales;
        $this->csvDefaultLocale        = $defaultLocale;
    }

    /**
     * Exports the pages (or the articles) matching the list filters, in the language of the list.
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

        return $this->createCsvExportResponse($request, $query);
    }

    /**
     * The batch action "export": the selected rows, or all the filtered ones when "all elements" is chosen.
     */
    public function batchActionExport(ProxyQueryInterface $query, Request $request): Response
    {
        $this->admin->checkAccess('export');

        if ($response = $this->preList($request)) {
            return $response;
        }

        return $this->createCsvExportResponse($request, $query);
    }

    public function importAction(Request $request): Response
    {
        $this->admin->checkAccess('import');

        $site = $this->resolveSiteFromRootRequest($request);

        // PageVoter::UPDATE only supports a page instance, not the class. For the rows of the site (they are looked
        // up by the site id) it means the same as LIST: the user manages the site.
        if ($response = $this->preList($request)) {
            return $response;
        }

        $locale = $this->resolveCsvContentLocale($request);
        $errors = [];
        $form   = $this->createCsvImportForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $file = $this->pageCsv->read(
                $form->get('file')->getData()->getPathname(),
                $this->getPageType(),
                $form->get('delimiter')->getData(),
                $form->get('enclosure')->getData(),
            );
            $errors = $file->errors;

            // creating rows needs the create permission, which updating does not
            if (!$errors && $this->csvFileCreatesRows($site->getId(), $file->rows)) {
                if ($response = $this->handlePreActionAccess(PageVoter::CREATE, new VoterSubject($site->getId(), AbstractPage::class))) {
                    return $response;
                }
            }

            if (!$errors) {
                $result = $this->csvMessageBusHandler->handleCommand(
                    new ImportSitePagesCommand($site->getId(), $this->getPageType(), $locale, $file->rows)
                );

                if (!$errors = $result->errors) {
                    $this->addSuccessFlash(
                        'PAGE_IMPORT.FLASH.SUCCESS',
                        ['%CREATED%' => $result->created, '%UPDATED%' => $result->updated, '%UNCHANGED%' => $result->unchanged],
                    );

                    return $this->redirectToRoute(
                        $this->admin->getRoutes()->get('list')->getDefault('_sonata_name'),
                        ['id' => $site->getId(), 'tl' => $locale],
                    );
                }
            }
        }

        return $this->renderWithExtraParams('admin/CRUD/page/import.html.twig', [
            'action'         => 'import',
            'title'          => $this->getPageType() === PageType::Page ? 'PAGE_IMPORT.TITLE.PAGES' : 'PAGE_IMPORT.TITLE.ARTICLES',
            'form'           => $form->createView(),
            'errors'         => $errors,
            'locale'         => $locale,
            'default_locale' => $this->csvDefaultLocale,
            'is_default'     => $locale === $this->csvDefaultLocale,
            'columns'        => $this->pageCsv->columns($this->getPageType()),
        ]);
    }

    private function createCsvExportResponse(Request $request, ProxyQueryInterface $query): Response
    {
        $locale = $this->resolveCsvContentLocale($request);

        // no fallback: an untranslated cell stays empty. Set before the rows are loaded.
        $this->csvTranslatableListener->setTranslatableLocale($locale);
        $this->csvTranslatableListener->setTranslationFallback(false);

        $pages    = iterator_to_array($query->execute(), false);
        $type     = $this->getPageType();
        $filename = sprintf(
            '%s_%s_%s_%s.csv',
            $type === PageType::Page ? 'pages' : 'articles',
            preg_replace('/[^A-Za-z0-9.-]+/', '-', (string) $this->resolveSiteFromRootRequest($request)->getDomain()),
            $locale,
            date('Y_m_d_H_i_s'),
        );

        return new StreamedResponse(
            function () use ($pages, $type): void {
                $stream = fopen('php://output', 'w');
                $this->pageCsv->write($pages, $stream, $type);
                fclose($stream);
            },
            Response::HTTP_OK,
            [
                'Content-Type'        => 'text/csv; charset=UTF-8',
                'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename),
            ],
        );
    }

    /**
     * @param list<array{line: int, values: array<string, string>}> $rows
     */
    private function csvFileCreatesRows(Uuid $siteId, array $rows): bool
    {
        $repository = $this->getPageType() === PageType::Page ? $this->csvPageRepository : $this->csvArticleRepository;

        foreach ($rows as ['values' => $values]) {
            if ($repository->findOneBySiteIdAndSlug($siteId, $values['slug']) === null) {
                return true;
            }
        }

        return false;
    }

    private function createCsvImportForm(): FormInterface
    {
        return $this->createFormBuilder()
            ->add('file', FileType::class, [
                'label'              => 'PAGE_IMPORT.LABEL.FILE',
                'translation_domain' => 'admin-messages',
                'constraints'        => [new Assert\NotNull(), new Assert\File(maxSize: '2M')],
                'attr'               => ['accept' => '.csv,text/csv'],
            ])
            ->add('delimiter', TextType::class, $this->getCsvCharacterOptions('PAGE_IMPORT.LABEL.DELIMITER', AbstractAdmin::CSV_DELIMITER))
            ->add('enclosure', TextType::class, $this->getCsvCharacterOptions('PAGE_IMPORT.LABEL.ENCLOSURE', AbstractAdmin::CSV_ENCLOSURE))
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
    private function resolveCsvContentLocale(Request $request): string
    {
        $locale = $request->query->getString('tl');

        return in_array($locale, $this->csvLocales, true) ? $locale : $this->csvDefaultLocale;
    }
}
