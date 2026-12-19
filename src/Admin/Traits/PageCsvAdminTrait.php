<?php

declare(strict_types=1);

namespace App\Admin\Traits;

use Sonata\AdminBundle\Route\RouteCollectionInterface;

/**
 * CSV export / import of the pages and of the articles of a site, see PageCsvActionsTrait of the controllers.
 * It is a trait because PageAdmin already overrides configureRoutes() and getAccessMapping().
 */
trait PageCsvAdminTrait
{
    public function getExportFormats(): array
    {
        return ['csv'];
    }

    protected function addCsvRoutes(RouteCollectionInterface $collection): void
    {
        // "export" is removed for all admins by the parent
        $collection->add('export');
        $collection->add('import');
    }

    /**
     * @return array<string, string>
     */
    protected function csvAccessMapping(): array
    {
        return ['import' => 'IMPORT'];
    }

    /**
     * "Export to CSV" for the selected rows (or all the filtered ones), listed before "Delete".
     */
    protected function configureBatchActions(array $actions): array
    {
        $actions = parent::configureBatchActions($actions);

        if ($this->hasRoute('export') && $this->hasAccess('export')) {
            // the + operator keeps the left array first
            $actions = [
                'export' => [
                    'label'              => 'PAGE_EXPORT.BATCH.LABEL',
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
            $buttonList['import'] = ['template' => 'admin/CRUD/page/button_import.html.twig'];
        }

        return $buttonList;
    }
}
