<?php

declare(strict_types=1);

/**
 * v1.29.0: the dashboard has the old application's top: Dashboard Overview (Total Companies, Total Drivers, Total Invoices) and Recent Invoices
 * with their jobs and customers. Included by tests/run.php (after phase43.php).
 */

use App\Core\Clock;
use App\Services\InvoiceService;

\App\Core\Config::set('app.one_invoice_per_job', false); // written for the rules before v1.51.0 (company invoices made from a carrier invoice)

section('Dashboard Overview and Recent Invoices');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p44-admin@example.com');
sign_in($admin);
call('GET', '/carriers');
call('POST', '/carriers', ['name' => 'Prime']);
call('POST', '/carriers', ['name' => 'Next']);
call('GET', '/drivers');
call('POST', '/drivers', ['name' => 'Joe']);
$line = static fn (array $o = []): array => $o + ['job_number' => '3001', 'party' => 'Prime', 'customer' => 'Ann Lee', 'phone' => '', 'from' => 'A', 'to' => 'B', 'cf' => '10', 'rate' => '1', 'balance' => '100', 'remarks' => ''];
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', ['type' => 'DI', 'driver' => 'Joe', 'carrier' => 'KEN', 'invoice_date' => '2026-11-10', 'lines' => [0 => $line(), 1 => $line(['job_number' => '3002', 'customer' => 'Bob Ray'])]]);
call('GET', '/invoices/new', [], ['type' => 'CI']);
call('POST', '/invoices/new', ['type' => 'CI', 'company' => 'Prime', 'invoice_date' => '2026-11-22', 'lines' => [0 => $line(['customer' => 'Cy Poe'])]]);

$d = InvoiceService::dashboard();
check($d['counts'] === ['companies' => 2, 'drivers' => 1, 'invoices' => 2], 'the totals are 2 companies, 1 driver, 2 invoices');
check(InvoiceService::number($d['recent'][0]) === 'CI-1' && InvoiceService::number($d['recent'][1]) === 'DI-1', 'the latest invoice (by its date) is first');
check($d['recent'][1]['customers'] === ['Ann Lee', 'Bob Ray'] && (int) $d['recent'][1]['line_count'] === 2, 'each has its jobs and its customers');

$page = call('GET', '/dashboard')->body();
$flat = trim(preg_replace('/\s+/u', ' ', str_replace("\u{A0}", ' ', html_entity_decode(strip_tags($page)))) ?? '');
check(str_contains($flat, 'Dashboard Overview') && str_contains($flat, 'Recent Invoices'), 'the dashboard has Dashboard Overview and Recent Invoices');
check(preg_match('~jt-ovw-blue" href="/carriers"><span class="jt-ovw-n">2</span><span class="jt-ovw-l">Total Carriers~', $page) === 1, 'a blue card: 2 Total Companies, opens Companies');
check(preg_match('~jt-ovw-green" href="/drivers"><span class="jt-ovw-n">1</span><span class="jt-ovw-l">Total Drivers~', $page) === 1, 'a green card: 1 Total Drivers, opens Drivers');
check(preg_match('~jt-ovw-purple" href="/invoices"><span class="jt-ovw-n">2</span><span class="jt-ovw-l">Total Invoices~', $page) === 1, 'a purple card: 2 Total Invoices');
check(str_contains($page, 'jt-recent jt-recent-ci') && str_contains($page, 'jt-recent jt-recent-di') && str_contains($page, 'href="/invoices/1"'), 'each recent invoice is a row (blue for a company invoice, green for a driver invoice) that opens the invoice');
check(str_contains($flat, 'CI-1 Prime') && str_contains($flat, 'DI-1 Joe') && str_contains($flat, '2 jobs') && str_contains($flat, 'Customers: Ann Lee, Bob Ray') && str_contains($flat, '1 job | Customers: Cy Poe') && str_contains($flat, 'Date: 11-22-2026'), 'a row shows the number, the name, the jobs, the customers, the total and the date');
check(strpos($flat, 'Dashboard Overview') < strpos($flat, 'Total jobs'), 'the overview is on top of the job figures, which are all still there');
check(strpos($flat, 'Total jobs') < strpos($flat, 'Recent Invoices') && strpos($flat, 'Recent activity') < strpos($flat, 'Recent Invoices'), 'v1.79.0 (client): Recent Invoices is at the bottom, below the job figures');

call('POST', '/invoices/1/void', ['reason' => 'test']);
check(InvoiceService::dashboard()['counts']['invoices'] === 1, 'a voided invoice is not counted');

section('Dashboard Overview: who sees it');
$staff = make_user('Staff', 'p44-staff@example.com');
sign_in($staff);
$flat = trim(preg_replace('/\s+/', ' ', strip_tags(call('GET', '/dashboard')->body())) ?? '');
check(!str_contains($flat, 'Dashboard Overview') && !str_contains($flat, 'Recent Invoices') && str_contains($flat, 'Total jobs'), 'Staff (no invoice rights) keep the job dashboard and see no overview');
\App\Core\Config::set('app.one_invoice_per_job', true);
