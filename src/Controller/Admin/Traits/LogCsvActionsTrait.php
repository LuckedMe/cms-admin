<?php

declare(strict_types=1);

namespace App\Controller\Admin\Traits;

use App\Service\Log\LogExportRows;
use Sonata\AdminBundle\Datagrid\ProxyQueryInterface;
use Sonata\Exporter\Source\ArraySourceIterator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;

use function array_values;
use function count;

/**
 * CSV export of the logs, see LogCsvAdminTrait of the admin.
 */
trait LogCsvActionsTrait
{
    private LogExportRows $logExportRows;

    #[Required]
    public function setLogExportRows(LogExportRows $logExportRows): void
    {
        $this->logExportRows = $logExportRows;
    }

    /**
     * Returns a response (access denied) to stop the export, or null. It also runs the admin's "export" check.
     */
    abstract protected function checkLogExportAccess(Request $request): ?Response;

    /**
     * Sonata has no pre-hook for the export, so the access is checked here. In the batch action the datagrid
     * query is already narrowed to the selected rows. More than LogExportRows::MAX_ROWS rows are not exported.
     */
    public function exportAction(Request $request): Response
    {
        if ($response = $this->checkLogExportAccess($request)) {
            return $response;
        }

        $datagrid = $this->admin->getDatagrid();
        $datagrid->buildPager();

        $query = $datagrid->getQuery();
        $query->setFirstResult(null);
        // one more than the limit, to know that there are too many
        $query->setMaxResults(LogExportRows::MAX_ROWS + 1);

        $logs = array_values([...$query->execute()]);

        if (count($logs) > LogExportRows::MAX_ROWS) {
            $this->addErrorFlash('LOG_EXPORT.TOO_MANY', ['%max%' => LogExportRows::MAX_ROWS], 'admin-messages');

            return new RedirectResponse(
                $this->admin->generateUrl('list', ['filter' => $this->admin->getFilterParameters()]),
            );
        }

        $rows = $this->logExportRows->build($logs, [
            'site'       => $this->translateAdmin('LOG_ENTITY.LABEL.SITE'),
            'message'    => $this->translateAdmin('LOG_ENTITY.LABEL.MESSAGE'),
            'method'     => $this->translateAdmin('LOG_ENTITY.LABEL.METHOD'),
            'url'        => $this->translateAdmin('LOG_ENTITY.LABEL.URL'),
            'request'    => $this->translateAdmin('LOG_ENTITY.LABEL.REQUEST'),
            'response'   => $this->translateAdmin('LOG_ENTITY.LABEL.RESPONSE'),
            'context'    => $this->translateAdmin('LOG_ENTITY.LABEL.CONTEXT'),
            'created_at' => $this->translateAdmin('FIELD.CREATED_AT'),
        ]);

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
