<?php

declare(strict_types=1);

/**
 * v1.40.0 (relationships, step 4: Customer). No customer list: the customer on a job opens a page with all their jobs and invoices, matched by
 * phone (digits only) or, with no phone, by name. Read-only, no migration. Included by tests/run.php (after phase56.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\CustomerService;

section('Customer: how a customer is matched');
check(CustomerService::key('Ann Lee', '(555) 010-0100') === ['by' => 'phone', 'value' => '5550100100'], 'with a phone, by its digits');
check(CustomerService::key('  Ann   LEE ', '12') === ['by' => 'name', 'value' => 'ann lee'], 'with too short a phone, by the name (case and spaces ignored)');
check(CustomerService::key('', '') === null && CustomerService::url('', '') === '', 'nothing to look for gives no link');

section('Customer: the page');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p57-admin@example.com');
sign_in($admin);
$a1 = mk_job(['job_number' => 'CU-1', 'customer_first_name' => 'Ann', 'customer_last_name' => 'Lee', 'customer_phone' => '555-010-0100', 'status' => 'in_transit', 'carrier_name' => 'KEN', 'broker' => 'Prime', 'cf' => '10', 'carrier_rate' => '2.00', 'balance' => '50.00', 'loaded_date' => '2026-11-05']);
$a2 = mk_job(['job_number' => 'CU-2', 'customer_first_name' => 'Ann', 'customer_last_name' => 'Lee-Brown', 'customer_phone' => '(555) 010 0100']);
$b1 = mk_job(['job_number' => 'CU-3', 'customer_first_name' => 'Bob', 'customer_last_name' => 'Day', 'customer_phone' => '555-999-0000']);
$c1 = mk_job(['job_number' => 'CU-4', 'customer_first_name' => 'Cara', 'customer_last_name' => 'de la Cruz']);
$c2 = mk_job(['job_number' => 'CU-5', 'customer_first_name' => 'CARA', 'customer_last_name' => 'De La  Cruz']);
$c3 = mk_job(['job_number' => 'CU-6', 'customer_first_name' => 'Cara', 'customer_last_name' => 'Cruz']);
$show = call('GET', "/jobs/{$a1}")->body();
check(!str_contains($show, 'href="/customers?') && !str_contains($show, 'All jobs &amp; invoices'), 'v1.47.0: the job page has no "All jobs & invoices" link beside the customer (client request)');
$page = call('GET', '/customers', [], ['phone' => '555-010-0100', 'name' => 'Ann Lee'])->body();
check(str_contains($page, 'CU-1') && str_contains($page, 'CU-2') && !str_contains($page, 'CU-3'), 'by phone: every job with that number, however it is written, and no other');
$page = call('GET', '/customers', [], ['name' => 'cara de la cruz'])->body();
check(str_contains($page, 'CU-4') && str_contains($page, 'CU-5') && !str_contains($page, 'CU-6'), 'by name: the same name in any case or spacing, not a different one');
check(str_contains(call('GET', '/customers')->body(), 'Open a customer from a job page'), 'with nothing to look for it says how to use it');

section('Customer: invoices');
call('GET', '/invoices');
call('POST', '/invoices', ['company' => 'Prime']);
$ci = (int) Database::fetchValue("SELECT id FROM invoices WHERE type = 'CI' AND seq = 1");
check($ci > 0 && count(CustomerService::invoices(['by' => 'phone', 'value' => '5550100100'])) === 1, 'the invoice with her job is found by her phone');
$page = call('GET', '/customers', [], ['phone' => '555-010-0100', 'name' => 'Ann Lee'])->body();
check(str_contains($page, 'href="/invoices/' . $ci . '"') && str_contains($page, '>CI-1</a>'), 'the customer page lists and links the invoice');
make_role('JobsOnly', ['dashboard.view', 'jobs.view']);
sign_in(make_user('JobsOnly', 'p57-jobs@example.com'));
$page = call('GET', '/customers', [], ['phone' => '555-010-0100'])->body();
check(str_contains($page, 'CU-1') && !str_contains($page, 'CI-1') && !str_contains($page, 'No invoices found'), 'someone who cannot see invoices sees the jobs only');

section('Customer: verify runs the new queries');
$rows = array_column(\App\Services\DeployCheck::run(), null, 'label');
check(($rows['Customer page (by phone and by name)']['level'] ?? '') === 'ok' && ($rows['Invoices of a job']['level'] ?? '') === 'ok', 'verify runs the customer page and the invoices of a job');
