<?php

declare(strict_types=1);

/**
 * v1.51.0 (client: "one job must be in 1 invoice, it cannot be double"; a job was on DI-5 and CI-3): with app.one_invoice_per_job (on by
 * default) a job can be on only one invoice that is not voided, of any kind, and company invoices are no longer made from a carrier invoice.
 * Included by tests/run.php (after phase63.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\DeployCheck;
use App\Services\InvoiceService;

section('One invoice per job, of any kind');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
\App\Core\Config::set('app.one_invoice_per_job', true);
sign_in(make_user('Admin', 'p64-admin@example.com'));
check(InvoiceService::onePerJob(), 'the rule is on by default');
$job = mk_job(['job_number' => '4321', 'status' => 'staged', 'broker' => 'Prime', 'carrier_name' => 'KEN', 'driver_name' => 'Joe', 'cf' => '100', 'carrier_rate' => '2', 'balance' => '500']);
$line = static fn (string $no, string $party = 'Prime'): array => ['job_number' => $no, 'party' => $party, 'customer' => 'Mimi Goy', 'phone' => '', 'from' => 'CO', 'to' => 'CA', 'cf' => '100', 'rate' => '2', 'balance' => '500', 'original' => '', 'remarks' => ''];
$count = static fn (): int => (int) Database::fetchValue('SELECT COUNT(*) FROM invoices');
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', ['type' => 'DI', 'carrier' => 'KEN', 'driver' => 'Joe', 'invoice_date' => '2026-11-20', 'lines' => [0 => $line('4321')]]);
$di = (int) Database::fetchValue('SELECT MAX(id) FROM invoices');
check($count() === 1, 'the job is on DI-1');
call('GET', '/invoices/new', [], ['type' => 'CI']);
call('POST', '/invoices/new', ['type' => 'CI', 'company' => 'Prime', 'invoice_date' => '2026-11-20', 'lines' => [0 => $line('4321', 'Joe')]]);
check($count() === 1 && str_contains(plain(call('GET', '/invoices/new', [], ['type' => 'CI'])->body()), 'Line 1: job 4321 is already on DI-1. A job can be on only one invoice'), 'a company invoice with the same job is refused too');

$r = call('POST', '/invoices/' . $di . '/company-invoices');
check($count() === 1, 'company invoices are no longer made from a carrier invoice (nothing is made)');
$page = call('GET', '/invoices/' . $di)->body();
check(!str_contains($page, 'Generate company invoices') && !str_contains(call('GET', '/invoices/driver')->body(), '/company-invoices'), 'and the Generate company invoices / Company invoices buttons are gone');

call('GET', '/jobs/statement', [], ['go' => '1', 'carrier' => 'KEN']);
$st = call('POST', '/invoices', ['carrier' => 'KEN', 'include_invoiced' => '1']);
check($st->status() === 302 && $count() === 1, 'the statement does not save it on another invoice, even with "include jobs already on an invoice" sent');
check(!str_contains(call('GET', '/jobs/statement', [], ['go' => '1', 'carrier' => 'KEN'])->body(), 'Also include jobs already on an invoice'), 'and the statement no longer offers that tick');
$job2 = mk_job(['job_number' => '4322', 'status' => 'staged', 'broker' => 'Prime', 'carrier_name' => 'KEN', 'driver_name' => 'Joe', 'cf' => '50', 'carrier_rate' => '2', 'balance' => '100']);
call('GET', '/jobs/statement', [], ['go' => '1', 'carrier' => 'KEN']);
call('POST', '/invoices', ['carrier' => 'KEN']);
$fromStatement = (int) Database::fetchValue('SELECT MAX(id) FROM invoices');
check($count() === 2 && array_column(InvoiceService::lines($fromStatement), 'job_number') === ['4322'], 'a statement saved as an invoice takes only the job that is on no invoice yet');
check(json_decode(call('GET', '/invoices/job-lookup', [], ['number' => '4321'])->body(), true)['invoices'] === ['DI-1'], 'the Job # lookup lists the invoice it is on');

section('One invoice per job: old doubles');
Database::execute("INSERT INTO invoices (type, seq, invoice_date, broker, total_cf, subtotal, carrier_fee, labor, pads, paid_amount, total, source_invoice_id, created_at, updated_at) VALUES ('CI', 3, '2026-11-05', 'Prime', '0', '0', '0', '0', '0', '0', '0', ?, '2026-11-05 10:00:00', '2026-11-05 10:00:00')", [$di]);
$ci = (int) Database::fetchValue('SELECT MAX(id) FROM invoices');
Database::execute("INSERT INTO invoice_lines (invoice_id, sort_order, job_id, job_number, customer, from_location, to_location, broker, balance) VALUES (?, 1, ?, '4321', 'Mimi Goy', 'CO', 'CA', 'Prime', '0')", [$ci, $job]);
$label = 'Jobs on more than one invoice (not voided): void or edit the extra one';
$row = array_values(array_filter(DeployCheck::run(), static fn (array $r): bool => $r['label'] === $label))[0] ?? null;
check(($row['level'] ?? '') === 'warn', 'verify.php reports a job on DI-1 and CI-3 (made before v1.51.0); nothing is changed');
$show = call('GET', '/invoices/' . $di)->body();
check(str_contains($show, 'CI-') && str_contains($show, 'void the ones you do not need'), 'the carrier invoice still lists its old company invoice and says to void it if not needed');
$jobPage = call('GET', '/jobs/' . $job)->body();
check(str_contains($jobPage, '>DI-1</a>') && str_contains($jobPage, '>CI-3</a>') && !str_contains($jobPage, '/invoices/new?type=DI&amp;job='), 'the job page lists both and offers no New invoice');
call('GET', '/invoices/' . $ci);
call('POST', '/invoices/' . $ci . '/void', ['reason' => 'double']);
$row = array_values(array_filter(DeployCheck::run(), static fn (array $r): bool => $r['label'] === $label))[0] ?? null;
check(($row['level'] ?? '') === 'ok', 'voiding CI-3 clears the warning');
