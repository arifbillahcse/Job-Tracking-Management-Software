<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\CustomerService;

/**
 * One customer's jobs and invoices (jobs.view; invoices only with invoices.view). Opened from the customer on a job page. See CustomerService.
 */
final class CustomerController extends Controller
{
    public function show(Request $request): Response
    {
        $name = mb_substr(trim($request->queryStr('name')), 0, 210);
        $phone = mb_substr(trim($request->queryStr('phone')), 0, 30);
        $key = CustomerService::key($name, $phone);
        return $this->view('customers/show', [
            'title' => 'Customer' . ($name !== '' ? ' ' . $name : ($phone !== '' ? ' ' . $phone : '')),
            'name' => $name,
            'phone' => $phone,
            'key' => $key,
            'jobs' => $key === null ? [] : CustomerService::jobs($key),
            'invoices' => $key !== null && can('invoices.view') ? CustomerService::invoices($key) : [],
        ]);
    }
}
