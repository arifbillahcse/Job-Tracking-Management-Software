<?php

declare(strict_types=1);

/**
 * v1.39.0 (relationships, step 5: Trip and Invoice). Jobs were already tied to trips (jobs.trip_id) and to invoice lines (invoice_lines.job_id)
 * by id; this step only shows those ties where they were missing: the job page lists its invoices, and Drivers / Companies open their
 * invoices. Read-only, no migration. Included by tests/run.php (after phase55.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\InvoiceService;

\App\Core\Config::set('app.one_invoice_per_job', false); // written for the rules before v1.51.0 (company invoices made from a carrier invoice)

section('Job page: its invoices');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p56-admin@example.com');
sign_in($admin);
$job = mk_job(['job_number' => 'IV-1', 'status' => 'in_transit', 'carrier_name' => 'KEN', 'driver_name' => 'Dan', 'broker' => 'Prime', 'cf' => '10', 'carrier_rate' => '2.00', 'balance' => '50.00', 'loaded_date' => '2026-11-05']);
$other = mk_job(['job_number' => 'IV-2', 'status' => 'booked']);
check(str_contains(call('GET', "/jobs/{$other}")->body(), 'This job is not on any invoice yet.'), 'a job on no invoice says so');
call('GET', '/invoices');
call('POST', '/invoices', ['carrier' => 'KEN', 'driver' => 'Dan']);
call('GET', '/invoices');
call('POST', '/invoices', ['company' => 'Prime']);
$di = (int) Database::fetchValue("SELECT id FROM invoices WHERE type = 'DI' AND seq = 1");
$ci = (int) Database::fetchValue("SELECT id FROM invoices WHERE type = 'CI' AND seq = 1");
check($di > 0 && $ci > 0 && count(InvoiceService::forJob($job)) === 2 && InvoiceService::forJob($other) === [], 'the job is on a driver and a company invoice');
$page = call('GET', "/jobs/{$job}")->body();
check(str_contains($page, 'href="/invoices/' . $di . '"') && str_contains($page, '>DI-1</a>') && str_contains($page, 'href="/invoices/' . $ci . '"') && str_contains($page, '>CI-1</a>'), 'the job page links to both invoices');
Database::execute("UPDATE invoices SET voided_at = ?, void_reason = 'test' WHERE id = ?", [gmdate('Y-m-d H:i:s'), $di]);
Database::execute("UPDATE invoices SET paid_on = '2026-11-27' WHERE id = ?", [$ci]);
$page = call('GET', "/jobs/{$job}")->body();
check(str_contains($page, 'Cancelled') && str_contains($page, 'Paid'), 'a cancelled or paid invoice is marked so');

section('Drivers and Companies: their invoices');
call('GET', '/drivers/create');
call('POST', '/drivers', ['name' => 'Dan']);
call('GET', '/carriers/create');
call('POST', '/carriers', ['name' => 'Prime']);
check(str_contains(call('GET', '/drivers')->body(), 'href="/invoices?driver=Dan"'), 'a driver row opens the invoices of that driver');
check(str_contains(call('GET', '/carriers')->body(), 'href="/invoices?company=Prime"'), 'a company row opens the invoices of that company');
$list = call('GET', '/invoices', [], ['company' => 'Prime'])->body();
check(str_contains($list, '>CI-1</a>'), 'that link shows the company invoice');

section('Without the invoices permission');
make_role('JobsOnly', ['dashboard.view', 'jobs.view', 'drivers.manage', 'carriers.manage']);
sign_in(make_user('JobsOnly', 'p56-jobs@example.com'));
$page = call('GET', "/jobs/{$job}")->body();
check(!str_contains($page, 'DI-1') && !str_contains($page, 'not on any invoice'), 'the job page shows no invoices to someone who cannot see them');
check(!str_contains(call('GET', '/drivers')->body(), '/invoices?driver=') && !str_contains(call('GET', '/carriers')->body(), '/invoices?company='), 'and Drivers / Companies show no Invoices button');
\App\Core\Config::set('app.one_invoice_per_job', true);
