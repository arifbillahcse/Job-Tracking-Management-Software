<?php

declare(strict_types=1);

/**
 * v1.26.0: the dashboard like the old application's: Total Companies, Total Drivers, Total Invoices and the latest invoices with their
 * jobs and customers. Included by tests/run.php (after phase43.php).
 */

use App\Core\Clock;
use App\Services\InvoiceService;

section('Dashboard: totals and the latest invoices');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p44-admin@example.com');
sign_in($admin);
call('GET', '/companies');
call('POST', '/companies', ['name' => 'Prime']);
call('POST', '/companies', ['name' => 'Next']);
call('GET', '/drivers');
call('POST', '/drivers', ['name' => 'Joe']);
$line = static fn (array $o = []): array => $o + ['job_number' => '3001', 'party' => 'Prime', 'customer' => 'Ann Lee', 'phone' => '', 'from' => 'A', 'to' => 'B', 'cf' => '10', 'rate' => '1', 'balance' => '100', 'remarks' => ''];
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', ['type' => 'DI', 'driver' => 'Joe', 'invoice_date' => '2026-11-10', 'lines' => [0 => $line(), 1 => $line(['job_number' => '3002', 'customer' => 'Bob Ray'])]]);
call('GET', '/invoices/new', [], ['type' => 'CI']);
call('POST', '/invoices/new', ['type' => 'CI', 'company' => 'Prime', 'invoice_date' => '2026-11-22', 'lines' => [0 => $line(['customer' => 'Cy Poe'])]]);

$d = InvoiceService::dashboard();
check($d['counts'] === ['companies' => 2, 'drivers' => 1, 'invoices' => 2], 'the totals are 2 companies, 1 driver, 2 invoices');
check(InvoiceService::number($d['recent'][0]) === 'CI-1' && InvoiceService::number($d['recent'][1]) === 'DI-1', 'the latest invoice (by its date) is first');
check($d['recent'][1]['customers'] === ['Ann Lee', 'Bob Ray'] && (int) $d['recent'][1]['line_count'] === 2, 'each has its jobs and its customers');

$page = call('GET', '/dashboard')->body();
$flat = trim(preg_replace('/\s+/', ' ', strip_tags($page)) ?? '');
check(str_contains($flat, 'Total Companies') && str_contains($flat, 'Total Drivers') && str_contains($flat, 'Total Invoices'), 'the dashboard has the three totals');
check(preg_match('~>2</a></div>\s*<div class="text-body-secondary small">Total Companies~', $page) === 1 && preg_match('~>1</a></div>\s*<div class="text-body-secondary small">Total Drivers~', $page) === 1, 'with the right numbers');
check(str_contains($page, 'href="/companies"') && str_contains($page, 'href="/drivers"') && str_contains($page, 'href="/invoices"'), 'each total links to its page');
check(str_contains($flat, '2 jobs') && str_contains($flat, 'Customers: Ann Lee, Bob Ray') && str_contains($flat, '1 job') && str_contains($flat, 'Customers: Cy Poe') && str_contains($flat, '11-22-2026'), 'the feed shows the jobs, the customers and the date');

call('POST', '/invoices/1/void', ['reason' => 'test']);
check(InvoiceService::dashboard()['counts']['invoices'] === 1, 'a voided invoice is not counted');

section('Dashboard: someone without invoice rights sees none of it');
$staff = make_user('Staff', 'p44-staff@example.com');
sign_in($staff);
$flat = trim(preg_replace('/\s+/', ' ', strip_tags(call('GET', '/dashboard')->body())) ?? '');
check(!str_contains($flat, 'Total Companies') && !str_contains($flat, 'Customers:'), 'Staff do not see the totals or the feed');
