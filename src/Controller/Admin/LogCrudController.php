<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Admin\Traits\LogCsvActionsTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The logs list. A site manager sees only the logs of their own sites: LogAdmin::configureQuery limits the list
 * query, and the export reads that same query.
 */
class LogCrudController extends AbstractCrudController
{
    use LogCsvActionsTrait;

    protected function checkLogExportAccess(Request $request): ?Response
    {
        $this->admin->checkAccess('export');

        return null;
    }
}
