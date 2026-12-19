<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Admin\Traits\ContactCsvActionsTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The general contacts list (all the sites). A site manager sees only their own sites: ContactAdmin::configureQuery
 * limits the list query, and the export reads that same query.
 */
class ContactCrudController extends AbstractCrudController
{
    use ContactCsvActionsTrait;

    protected function checkContactExportAccess(Request $request): ?Response
    {
        $this->admin->checkAccess('export');

        return null;
    }
}
