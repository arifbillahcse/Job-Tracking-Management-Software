<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/**
 * Since v1.43.0 companies and carriers are one list (client: "company and carrier is same"), kept on the Carriers / Companies page. The old
 * /companies addresses still work: they open that page, so a saved bookmark or an old link does not break.
 */
final class CompanyController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim($request->queryStr('q'));
        return $this->redirect($q === '' ? '/carriers' : '/carriers?' . http_build_query(['q' => $q]));
    }

    public function create(Request $request): Response
    {
        $name = trim($request->queryStr('name'));
        return $this->redirect($name === '' ? '/carriers/create' : '/carriers/create?' . http_build_query(['name' => $name]));
    }

    /** An old company link: the same name on the one list (the old companies table is kept and only read here). */
    public function edit(Request $request, int $id): Response
    {
        $name = (string) (Database::fetchValue('SELECT name FROM companies WHERE id = ?', [$id]) ?? '');
        return $this->redirect($name === '' ? '/carriers' : '/carriers?' . http_build_query(['q' => $name]));
    }
}
