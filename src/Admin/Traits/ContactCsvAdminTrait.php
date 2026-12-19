<?php

declare(strict_types=1);

namespace App\Admin\Traits;

use Sonata\AdminBundle\Route\RouteCollectionInterface;

/**
 * CSV export of the contacts (the site list and the general list), see ContactCsvActionsTrait of the controllers.
 */
trait ContactCsvAdminTrait
{
    public function getExportFormats(): array
    {
        return ['csv'];
    }

    protected function addContactCsvRoutes(RouteCollectionInterface $collection): void
    {
        // "export" is removed for all admins by the parent
        $collection->add('export');
    }

    /**
     * "Export" for the selected contacts (or all the filtered ones), listed before "Delete".
     */
    protected function configureBatchActions(array $actions): array
    {
        $actions = parent::configureBatchActions($actions);

        if ($this->hasRoute('export') && $this->hasAccess('export')) {
            // the + operator keeps the left array first
            $actions = [
                'export' => [
                    'label'              => 'CONTACT_EXPORT.BATCH.LABEL',
                    'translation_domain' => 'admin-messages',
                    'ask_confirmation'   => false,
                ],
            ] + $actions;
        }

        return $actions;
    }
}
