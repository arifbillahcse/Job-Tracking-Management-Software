<?php

declare(strict_types=1);

/**
 * v1.48.0 (client): the job page's Invoices card has a "New invoice" button that opens the carrier invoice with that job on the first line.
 * Included by tests/run.php (after phase60.php).
 */

use App\Core\Clock;
use App\Core\Database;

section('Job page: New invoice with this job');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
sign_in(make_user('Admin', 'p61-admin@example.com'));
$job = mk_job(['job_number' => 'NI-5', 'status' => 'staged', 'customer_first_name' => 'Sara', 'customer_last_name' => 'Been', 'customer_phone' => '551-999-0918',
    'from_location' => 'NY', 'to_location' => 'GA', 'broker' => 'Prime Co', 'carrier_name' => 'KEN', 'driver_name' => 'Joe', 'balance' => '900', 'cf' => '300', 'carrier_rate' => '2.5']);
$show = call('GET', '/jobs/' . $job)->body();
check(str_contains($show, 'href="/invoices/new?type=DI&amp;job=' . $job . '"') && str_contains($show, 'New invoice'), 'the Invoices card has a New invoice button for this job');
$form = call('GET', '/invoices/new', [], ['type' => 'DI', 'job' => (string) $job])->body();
check(str_contains($form, 'name="lines[0][job_number]" value="NI-5"') && str_contains($form, 'value="Sara Been"') && str_contains($form, 'value="Prime Co"') && str_contains($form, 'value="NY"') && str_contains($form, 'value="900.00"'), 'the form opens with the job on the first line');
check(str_contains($form, 'name="carrier" maxlength="150" list="inv-carriers" value="KEN"') && str_contains($form, 'name="driver" maxlength="150" list="inv-drivers" value="Joe"'), 'and the carrier and driver of the job');
check(str_contains($form, 'href="/jobs/' . $job . '"') && str_contains($form, 'Back to the job') && !str_contains($form, 'This job is already on'), 'Back and Cancel return to the job; no warning yet');
check(substr_count($form, '<tr data-line>') === 3 + 1, 'the job line plus two empty lines (and the template)');
call('POST', '/invoices/new', ['type' => 'DI', 'carrier' => 'KEN', 'driver' => 'Joe', 'invoice_date' => '2026-11-20', 'lines' => [0 => ['job_number' => 'NI-5', 'party' => 'Prime Co', 'customer' => 'Sara Been', 'phone' => '', 'from' => 'NY', 'to' => 'GA', 'cf' => '300', 'rate' => '2.5', 'balance' => '900', 'original' => '', 'remarks' => '']]]);
check((int) Database::fetchValue('SELECT COUNT(*) FROM invoice_lines WHERE job_id = ?', [$job]) === 1, 'saved, the invoice line is linked to the job');
check(str_contains(call('GET', '/jobs/' . $job)->body(), '>DI-1</a>'), 'the job page links the invoice');
check(str_contains(call('GET', '/invoices/new', [], ['type' => 'DI', 'job' => (string) $job])->body(), 'This job is already on DI-1.'), 'a second one warns that the job is already on DI-1');
check(!str_contains(call('GET', '/invoices/new', [], ['type' => 'DI', 'job' => '99999'])->body(), 'Back to the job'), 'an unknown job opens the normal empty form');
Database::execute("UPDATE jobs SET deleted_at = '2026-11-27 10:00:00' WHERE id = ?", [$job]);
check(!str_contains(call('GET', '/invoices/new', [], ['type' => 'DI', 'job' => (string) $job])->body(), 'value="NI-5"'), 'a deleted job is not put on a new invoice');
make_role('Viewer61', ['dashboard.view', 'jobs.view', 'invoices.view']);
$other = mk_job(['job_number' => 'NI-6']);
sign_in(make_user('Viewer61', 'p61-viewer@example.com'));
check(!str_contains(call('GET', '/jobs/' . $other)->body(), '/invoices/new?type=DI&amp;job='), 'a role that may only see invoices has no New invoice button');
