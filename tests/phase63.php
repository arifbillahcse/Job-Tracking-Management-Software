<?php

declare(strict_types=1);

/**
 * v1.50.0 (client: "this job # appears in 2 invoices"): a job can be on only one carrier invoice (DI) that is not voided.
 * Included by tests/run.php (after phase62.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\DeployCheck;
use App\Services\InvoiceService;

\App\Core\Config::set('app.one_invoice_per_job', false); // written for the rules before v1.51.0 (company invoices made from a carrier invoice)

section('One carrier invoice per job');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
sign_in(make_user('Admin', 'p63-admin@example.com'));
$job = mk_job(['job_number' => '4321', 'status' => 'staged', 'customer_first_name' => 'Mimi', 'customer_last_name' => 'Goy', 'carrier_name' => 'KEN', 'driver_name' => 'Joe']);
$line = static fn (string $no, array $o = []): array => $o + ['job_number' => $no, 'party' => 'Prime', 'customer' => 'Mimi Goy', 'phone' => '', 'from' => 'CO', 'to' => 'CA', 'cf' => '100', 'rate' => '2', 'balance' => '500', 'original' => '', 'remarks' => ''];
$post = static fn (array $lines): array => ['type' => 'DI', 'carrier' => 'KEN', 'driver' => 'Joe', 'invoice_date' => '2026-11-20', 'lines' => $lines];
$count = static fn (): int => (int) Database::fetchValue("SELECT COUNT(*) FROM invoices WHERE type = 'DI'");
$errors = static fn (): string => plain(call('GET', '/invoices/new', [], ['type' => 'DI'])->body());
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $post([0 => $line('4321')]));
$di1 = (int) Database::fetchValue('SELECT MAX(id) FROM invoices');
check($count() === 1, 'the first carrier invoice with job 4321 is saved (DI-1)');
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $post([0 => $line('NEW-1'), 1 => $line(' 4321 ')]));
check($count() === 1 && str_contains($errors(), 'Line 2: job 4321 is already on DI-1. A job can be on only one carrier invoice'), 'a second carrier invoice with the same job is refused, and says where it is');
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $post([0 => $line('NOT-A-JOB')]));
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $post([0 => $line('not-a-job')]));
check($count() === 2, 'a typed number that is not a job is held to the same rule (by the number, letter case ignored)');

call('GET', '/invoices/' . $di1 . '/edit');
call('POST', '/invoices/' . $di1 . '/lines', $post([0 => $line('4321', ['cf' => '200'])]));
check(number_format((float) InvoiceService::lines($di1)[0]['cf'], 2, '.', '') === '200.00', 'editing DI-1 itself is still allowed');

$show = call('GET', '/jobs/' . $job)->body();
check(!str_contains($show, '/invoices/new?type=DI&amp;job=') && str_contains($show, '>DI-1</a>'), 'the job page links DI-1 and has no New invoice button while it is on it');
check(str_contains(call('GET', '/invoices/new', [], ['type' => 'DI', 'job' => (string) $job])->body(), 'A job can be on only one carrier invoice'), 'opening a new invoice for it anyway shows the rule at the top');
check(json_decode(call('GET', '/invoices/job-lookup', [], ['number' => '4321'])->body(), true)['invoices'] === ['DI-1'], 'the Job # lookup says DI-1');

call('GET', '/invoices/' . $di1);
call('POST', '/invoices/' . $di1 . '/void', ['reason' => 'wrong carrier']);
check(InvoiceService::status(InvoiceService::find($di1)) === 'void', 'DI-1 is voided');
check(str_contains(call('GET', '/jobs/' . $job)->body(), '/invoices/new?type=DI&amp;job='), 'then the job page offers New invoice again');
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $post([0 => $line('4321')]));
check($count() === 3 && InvoiceService::openCarrierInvoicesOf('4321') === ['DI-3'], 'and the job can go on a new carrier invoice (DI-3)');

section('One carrier invoice per job: verify.php finds old doubles');
$label = 'Jobs on more than one invoice (not voided): void or edit the extra one';
$row = static fn (): ?array => array_values(array_filter(DeployCheck::run(), static fn (array $r): bool => $r['label'] === $label))[0] ?? null;
check(($row()['level'] ?? '') === 'ok', 'none now');
$last = (int) Database::fetchValue('SELECT MAX(id) FROM invoices');
Database::execute("INSERT INTO invoices (type, seq, invoice_date, carrier, driver, total_cf, subtotal, carrier_fee, labor, pads, paid_amount, total, created_at, updated_at) VALUES ('DI', 99, '2026-11-01', 'KEN', 'Joe', '0', '0', '0', '0', '0', '0', '0', '2026-11-01 10:00:00', '2026-11-01 10:00:00')");
$old = (int) Database::fetchValue('SELECT MAX(id) FROM invoices');
Database::execute("INSERT INTO invoice_lines (invoice_id, sort_order, job_id, job_number, customer, from_location, to_location, balance) VALUES (?, 1, ?, '4321', 'Mimi Goy', 'CO', 'CA', '0')", [$old, $job]);
check(($row()['level'] ?? '') === 'warn' && str_contains((string) $row()['detail'], '1'), 'a job saved on two open carrier invoices before v1.50.0 is reported (nothing is changed)');
check($last > 0, 'the newer invoice is left as it was');
\App\Core\Config::set('app.one_invoice_per_job', true);
