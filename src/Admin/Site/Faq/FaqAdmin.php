<?php

declare(strict_types=1);

namespace App\Admin\Site\Faq;

use App\Admin\Faq\FaqAdmin as BaseFaqAdmin;
use App\Entity\Faq\Faq;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Sonata\Form\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @method Faq|null getSubject()
 */
class FaqAdmin extends BaseFaqAdmin
{
    // CSV export / import of the FAQ items of the site, see FaqCrudController
    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        parent::configureRoutes($collection);
        // "export" is removed for all admins by the parent
        $collection->add('export');
        $collection->add('import');
    }

    public function getExportFormats(): array
    {
        return ['csv'];
    }

    protected function getAccessMapping(): array
    {
        return ['import' => 'IMPORT'];
    }

    /**
     * "Export to CSV" for the selected FAQs (or all the filtered ones), see FaqCrudController::batchActionExport.
     */
    protected function configureBatchActions(array $actions): array
    {
        $actions = parent::configureBatchActions($actions);

        if ($this->hasRoute('export') && $this->hasAccess('export')) {
            // "export" goes before "delete" (the + operator keeps the left array first)
            $actions = [
                'export' => [
                    'label'              => 'FAQ_EXPORT.BATCH.LABEL',
                    'translation_domain' => 'admin-messages',
                    'ask_confirmation'   => false,
                ],
            ] + $actions;
        }

        return $actions;
    }

    protected function configureActionButtons(array $buttonList, string $action, ?object $object = null): array
    {
        $buttonList = parent::configureActionButtons($buttonList, $action, $object);

        if ($action === 'list') {
            $buttonList['import'] = ['template' => 'admin/CRUD/faq/button_import.html.twig'];
        }

        return $buttonList;
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $title = $this->transLocaleTitle('FAQ_ENTITY.SECTION.MAIN');
        $form->with($title, ['label' => $title]);

        $this->configureFormFieldText(
            $form,
            'systemKey',
            'FAQ_ENTITY.LABEL.SYSTEM_KEY',
            'FAQ_ENTITY.HELP.SYSTEM_KEY',
            // not marked as required in the browser, but an empty key is rejected by the server
            required: false,
            options: ['constraints' => [new NotBlank()]],
        );

        $form->add(
            'title',
            TextType::class,
            [
                'required'           => false,
                'label'              => 'FAQ_ENTITY.LABEL.TITLE',
                'help'               => 'FAQ_ENTITY.HELP.TITLE',
                'constraints'        => [],
                'translation_domain' => $this->getTranslationDomain(),
            ]
        );

        $this->configureFormFieldActive(
            $form,
            'showTitle',
            'FAQ_ENTITY.LABEL.SHOW_TITLE',
            'FAQ_ENTITY.HELP.SHOW_TITLE'
        );

        $form->add(
            'items',
            CollectionType::class,
            [
                'required'     => false,
                'label'        => 'FAQ_ENTITY.LABEL.ITEMS',
                'by_reference' => false,
                'type_options' => [
                    // Prevents the "Delete" option from being displayed
                    'delete' => true,
                ],
            ],
            [
                'admin_code' => 'admin.site.faq,item.inline',
                'edit'       => 'inline',
                // 'inline'     => 'table',
            ],
        );

        $form->end();
    }
}
