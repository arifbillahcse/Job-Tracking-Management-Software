<?php

declare(strict_types=1);

/**
 * v1.58.0 (client, 10 Dec): "gallons must be 3 digits after the point, like 62.347", and on the job page next to New invoice:
 * "also add existing invoices" (put the job on an open carrier invoice instead of a new one).
 * Included by tests/run.php (after phase70.php).
 */

use App\Core\Clock;
use App\Core\Database;

section('Trips: Gallon keeps three decimals');
fresh_db();
fresh_session();
Clock::fake('2026-12-10');
\App\Core\Config::set('app.one_invoice_per_job', true);
set_carriers("KEN\nHH");
sign_in(make_user('Admin', 'p71-admin@example.com'));
$joe = (new \App\Repositories\ForemanRepository())->create(['name' => 'Joe', 'phone' => null]);
mk_job(['job_number' => 'G-1', 'customer_first_name' => 'Ann', 'customer_last_name' => 'Lee']);
$entry = static fn (string $g): array => ['job_number' => 'G-1', 'job_date' => '2026-12-01', 'activity' => 'pickup', 'diesel' => '100', 'gallon' => $g, 'hotels' => '', 'helper' => '', 'misc' => '', 'commission' => '', 'extra' => '', 'remark' => ''];
call('GET', '/trips/create');
call('POST', '/trips', ['trip_number' => 'G-T', 'foreman_id' => (string) $joe, 'begins_on' => '2026-12-01', 'ends_on' => '2026-12-02', 'mile_start' => '1000', 'mile_end' => '1623.47', 'notes' => '', 'rows' => [$entry('62.347')]]);
$id = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'G-T'");
check($id > 0 && number_format((float) Database::fetchValue('SELECT gallon FROM trip_jobs WHERE trip_id = ?', [$id]), 3, '.', '') === '62.347', '62.347 gallons are saved with all three decimals');
$pt = plain(call('GET', '/trips/' . $id)->body());
check(str_contains($pt, '62.347') && str_contains($pt, 'Gallons 62.347'), 'the trip page shows 62.347 on the entry and in the trip details');
check(str_contains($pt, 'Miles per gallon 10'), 'miles per gallon uses the exact gallons (623.47 / 62.347 = 10)');
$edit = call('GET', '/trips/' . $id . '/edit')->body();
check(str_contains($edit, 'value="62.347"') && str_contains($edit, 'step="0.001"'), 'the form shows 62.347 and accepts three decimals');
$csv = call('GET', '/trips/export')->content();
check(str_contains($csv, '62.347'), 'the CSV has 62.347');
call('GET', '/trips/create');
call('POST', '/trips', ['trip_number' => 'G-T2', 'foreman_id' => (string) $joe, 'begins_on' => '2026-12-01', 'ends_on' => '2026-12-02', 'notes' => '', 'rows' => [$entry('1.2345')]]);
check(Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'G-T2'") === null && str_contains(plain(call('GET', '/trips/create')->body()), 'at most three decimals'), 'four decimals are refused with a clear message');

section('Job page: add the job to an existing carrier invoice');
$line = static fn (string $no): array => ['job_number' => $no, 'party' => '', 'customer' => '', 'phone' => '', 'from' => 'A', 'to' => 'B', 'cf' => '100', 'rate' => '2', 'balance' => '500', 'original' => '', 'remarks' => ''];
$a = mk_job(['job_number' => 'E-1', 'status' => 'staged', 'carrier_name' => 'KEN', 'driver_name' => 'Joe', 'balance' => '500']);
$b = mk_job(['job_number' => 'E-2', 'status' => 'staged', 'carrier_name' => 'KEN', 'driver_name' => 'Joe', 'balance' => '700', 'carrier_rate' => '2.5']);
mk_job(['job_number' => 'E-3', 'status' => 'staged', 'carrier_name' => 'HH', 'driver_name' => 'Joe', 'balance' => '100']);
$ken = \App\Services\InvoiceService::saveManual(null, 'DI', ['carrier' => 'KEN', 'driver' => 'Joe', 'invoice_date' => '2026-12-05', 'lines' => [0 => $line('E-1')]]);
$hh = \App\Services\InvoiceService::saveManual(null, 'DI', ['carrier' => 'HH', 'driver' => 'Joe', 'invoice_date' => '2026-12-05', 'lines' => [0 => $line('E-3')]]);
check($ken['ok'] && $hh['ok'], 'two open carrier invoices, one of KEN and one of HH');
$page = call('GET', '/jobs/' . $b)->body();
check(str_contains($page, 'action="' . url('/invoices/add-job') . '"') && str_contains($page, 'Or add it to an existing invoice of KEN') && str_contains($page, '>' . $ken['number'] . ' · KEN') && !str_contains($page, $hh['number'] . ' · HH'), 'the job page offers the open invoices of its own carrier only, beside New invoice');
check(!str_contains(call('GET', '/jobs/' . $a)->body(), 'Or add it to an existing invoice'), 'a job already on an invoice is not offered it');
$go = call('GET', '/invoices/add-job', [], ['job' => (string) $b, 'invoice' => (string) $ken['id']]);
check($go->status() === 302 && str_contains((string) $go->getHeader('Location'), '/invoices/' . $ken['id'] . '/edit?add_job=' . $b), 'choosing the invoice opens it for editing with the job');
$form = call('GET', '/invoices/' . $ken['id'] . '/edit', [], ['add_job' => (string) $b])->body();
check(str_contains($form, 'value="E-1"') && str_contains($form, 'value="E-2"') && str_contains(plain($form), 'Job E-2 is added as a new line at the bottom') && (bool) preg_match('/name="lines\[1\]\[cf\]"[^>]*value=""/', $form), 'the invoice form has its old line and the job as a new line (CF left to type); nothing is saved yet');
check((int) Database::fetchValue('SELECT COUNT(*) FROM invoice_lines WHERE invoice_id = ?', [$ken['id']]) === 1, 'opening it saves nothing');
$saved = \App\Services\InvoiceService::saveManual((int) $ken['id'], 'DI', ['carrier' => 'KEN', 'driver' => 'Joe', 'invoice_date' => '2026-12-05', 'lines' => [0 => $line('E-1'), 1 => $line('E-2')]]);
check($saved['ok'] && (int) Database::fetchValue('SELECT COUNT(*) FROM invoice_lines WHERE invoice_id = ? AND job_id = ?', [$ken['id'], $b]) === 1, 'Save changes puts the job on that invoice');
check(!str_contains(call('GET', '/jobs/' . $b)->body(), 'Or add it to an existing invoice'), 'and then it is no longer offered');
