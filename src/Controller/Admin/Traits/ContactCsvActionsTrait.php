<?php

declare(strict_types=1);

namespace App\Controller\Admin\Traits;

use App\Service\Contact\ContactExportRows;
use Sonata\AdminBundle\Datagrid\ProxyQueryInterface;
use Sonata\Exporter\Source\ArraySourceIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * CSV export of the contacts (the site list and the general list), see ContactCsvAdminTrait of the admins.
 */
trait ContactCsvActionsTrait
{
    private ContactExportRows $contactExportRows;

    #[Required]
    public function setContactExportRows(ContactExportRows $contactExportRows): void
    {
        $this->contactExportRows = $contactExportRows;
    }

    /**
     * Returns a response (access denied) to stop the export, or null. It also runs the admin's "export" check.
     */
    abstract protected function checkContactExportAccess(Request $request): ?Response;

    /**
     * Sonata has no pre-hook for the export, so the access is checked here. The context of a contact is
     * split into one column per key, which the Sonata export fields cannot do (the keys differ per row), so the
     * rows are built by ContactExportRows and written by the Sonata exporter. In the batch action the datagrid
     * query is already narrowed to the selected rows.
     */
    public function exportAction(Request $request): Response
    {
        if ($response = $this->checkContactExportAccess($request)) {
            return $response;
        }

        $datagrid = $this->admin->getDatagrid();
        $datagrid->buildPager();

        $query = $datagrid->getQuery();
        $query->setFirstResult(null);
        $query->setMaxResults(null);

        $rows = $this->contactExportRows->build(
            $query->execute(),
            $this->translateAdmin('FIELD.CREATED_AT'),
            $this->translateAdmin('CONTACT_ENTITY.LABEL.SITE'),
        );

        $adminExporter = $this->container->get('sonata.admin.admin_exporter');
        $exporter      = $this->container->get('sonata.exporter.exporter');

        return $exporter->getResponse(
            'csv',
            $adminExporter->getExportFilename($this->admin, 'csv'),
            new ArraySourceIterator($rows),
        );
    }

    /**
     * The batch action "export", see exportAction(): $query is not used, the export reads the same datagrid query.
     */
    public function batchActionExport(ProxyQueryInterface $query, Request $request): Response
    {
        return $this->exportAction($request);
    }

    /**
     * The same as the protected App\Admin\AbstractAdmin::trans(): the translation domain of the admin.
     */
    private function translateAdmin(string $id): string
    {
        return $this->admin->getTranslator()->trans($id, [], $this->admin->getTranslationDomain());
    }
}
