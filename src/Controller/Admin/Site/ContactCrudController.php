<?php

declare(strict_types=1);

namespace App\Controller\Admin\Site;

use App\Controller\Admin\Traits\ContactCsvActionsTrait;
use App\Entity\Site\Contact;
use App\Security\Voter\Admin\Site\ContactVoter;
use App\Security\Voter\VoterSubject;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class ContactCrudController extends AbstractSiteRootCrudController
{
    use ContactCsvActionsTrait;

    /**
     * The "export" permission and the site check, in this order.
     */
    protected function checkContactExportAccess(Request $request): ?Response
    {
        if ($response = $this->preList($request)) {
            return $response;
        }

        $this->admin->checkAccess('export');

        return null;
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
