<?php

declare(strict_types=1);

namespace App\Admin\Traits;

use Sonata\AdminBundle\Route\RouteCollectionInterface;

/**
 * CSV export of the logs, see LogCsvActionsTrait of the controller.
 */
trait LogCsvAdminTrait
{
    public function getExportFormats(): array
    {
        return ['csv'];
    }

    protected function addLogCsvRoutes(RouteCollectionInterface $collection): void
    {
        // "export" is removed for all admins by the parent
        $collection->add('export');
    }

    /**
     * "Export" for the selected logs (or all the filtered ones), listed before "Delete".
     */
    protected function configureBatchActions(array $actions): array
    {
        $actions = parent::configureBatchActions($actions);

        if ($this->hasRoute('export') && $this->hasAccess('export')) {
            // the + operator keeps the left array first
            $actions = [
                'export' => [
                    'label'              => 'LOG_EXPORT.BATCH.LABEL',
                    'translation_domain' => 'admin-messages',
                    'ask_confirmation'   => false,
                ],
            ] + $actions;
        }

        return $actions;
    }
}
