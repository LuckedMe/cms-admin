<?php

declare(strict_types=1);

namespace App\Controller\Admin\Site;

use App\Entity\Site\Contact;
use App\Security\Voter\Admin\Site\ContactVoter;
use App\Security\Voter\VoterSubject;
use App\Service\Contact\ContactExportRows;
use Sonata\AdminBundle\Datagrid\ProxyQueryInterface;
use Sonata\Exporter\Source\ArraySourceIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;

class ContactCrudController extends AbstractSiteRootCrudController
{
    private ContactExportRows $contactExportRows;

    #[Required]
    public function setContactExportRows(ContactExportRows $contactExportRows): void
    {
        $this->contactExportRows = $contactExportRows;
    }

    /**
     * Sonata has no pre-hook for the export, so the site access is checked here. The context of a contact is
     * split into one column per key, which the Sonata export fields cannot do (the keys differ per row), so the
     * rows are built by ContactExportRows and written by the Sonata exporter. In the batch action the datagrid
     * query is already narrowed to the selected rows.
     */
    public function exportAction(Request $request): Response
    {
        if ($response = $this->preList($request)) {
            return $response;
        }

        $this->admin->checkAccess('export');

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

    protected function preList(Request $request): ?Response
    {
        $site = $this->resolveSiteFromRootRequest($request);

        return $this->handlePreActionAccess(
            ContactVoter::LIST,
            new VoterSubject($site->getId(), Contact::class),
        );
    }

    protected function preShow(Request $request, object $object): ?Response
    {
        $site = $this->resolveSiteFromRootRequest($request);

        return $this->handlePreActionAccess(
            ContactVoter::VIEW,
            new VoterSubject($site->getId(), $object),
        );
    }

    protected function preCreate(Request $request, object $object): ?Response
    {
        $site = $this->resolveSiteFromRootRequest($request);

        return $this->handlePreActionAccess(
            ContactVoter::CREATE,
            new VoterSubject($site->getId(), Contact::class),
        );
    }

    protected function preEdit(Request $request, object $object): ?Response
    {
        $site = $this->resolveSiteFromRootRequest($request);

        return $this->handlePreActionAccess(
            ContactVoter::UPDATE,
            new VoterSubject($site->getId(), $object),
        );
    }

    protected function preDelete(Request $request, object $object): ?Response
    {
        $site = $this->resolveSiteFromRootRequest($request);

        return $this->handlePreActionAccess(
            ContactVoter::DELETE,
            new VoterSubject($site->getId(), $object),
        );
    }
}
