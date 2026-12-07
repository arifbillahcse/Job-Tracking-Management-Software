<?php

declare(strict_types=1);

/**
 * v1.52.0 (client: job 200 was on 3 invoices of 3 carriers; "once a job is assigned a carrier and got invoice, it cannot be assigned to any
 * other invoice and carrier"): a job is billed only to its own carrier, and its carrier is locked while it is on an invoice.
 * Included by tests/run.php (after phase64.php).
 */

use App\Core\Clock;
use App\Core\Database;

section('A job is billed only to its own carrier, and keeps it');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
\App\Core\Config::set('app.one_invoice_per_job', true);
set_carriers("KEN\nHH\nDD");
sign_in(make_user('Admin', 'p65-admin@example.com'));
$job = mk_job(['job_number' => '200', 'status' => 'staged', 'customer_first_name' => 'Jose', 'customer_last_name' => 'Ruiz', 'broker' => 'Prime', 'carrier_name' => 'KEN', 'driver_name' => 'Jose', 'cf' => '100', 'carrier_rate' => '2', 'balance' => '500']);
$free = mk_job(['job_number' => '201', 'status' => 'booked']);
$line = static fn (string $no): array => ['job_number' => $no, 'party' => 'Prime', 'customer' => 'Jose Ruiz', 'phone' => '', 'from' => 'A', 'to' => 'B', 'cf' => '100', 'rate' => '2', 'balance' => '500', 'original' => '', 'remarks' => ''];
$post = static fn (string $carrier, array $lines): array => ['type' => 'DI', 'carrier' => $carrier, 'driver' => 'Jose', 'invoice_date' => '2026-11-20', 'lines' => $lines];
$count = static fn (): int => (int) Database::fetchValue('SELECT COUNT(*) FROM invoices');
$shown = static fn (): string => plain(call('GET', '/invoices/new', [], ['type' => 'DI'])->body());

call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $post('HH', [0 => $line('200')]));
check($count() === 0 && str_contains($shown(), 'Line 1: job 200 belongs to carrier KEN, not HH. A job can be billed only to its own carrier.'), 'an invoice for carrier HH cannot hold job 200 of carrier KEN');
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $post('ken', [0 => $line('200'), 1 => $line('201')]));
check($count() === 1, 'an invoice of its own carrier (letter case ignored) is saved; a job with no carrier yet can go on it');
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $post('KEN', [0 => $line('200')]));
check($count() === 1, 'a second invoice, even of the same carrier, is refused (a job on only one invoice)');

$edit = static fn (array $o): \App\Core\Response => call('POST', '/jobs/' . $job, job_input($o + ['job_number' => '200', 'customer_first_name' => 'Jose', 'customer_last_name' => 'Ruiz', 'broker' => 'Prime', 'driver_name' => 'Jose', 'loaded_at' => (string) Database::fetchValue('SELECT updated_at FROM jobs WHERE id = ?', [$job])]));
call('GET', '/jobs/' . $job . '/edit');
$edit(['carrier_name' => 'HH']);
check(Database::fetchValue('SELECT carrier_name FROM jobs WHERE id = ?', [$job]) === 'KEN' && str_contains(plain(call('GET', '/jobs/' . $job . '/edit')->body()), 'This job is on DI-1, so its carrier cannot be changed. Void that invoice first.'), 'the job form cannot change the carrier of a job on an invoice');
call('GET', '/jobs/' . $job . '/edit');
$edit(['carrier_name' => 'KEN', 'notes' => 'still editable']);
check(Database::fetchValue('SELECT notes FROM jobs WHERE id = ?', [$job]) === 'still editable', 'everything else on the job can still be changed');

Database::execute("UPDATE jobs SET status = 'booked' WHERE id = ?", [$job]);
call('GET', '/jobs/' . $job);
call('POST', "/jobs/{$job}/status", ['to' => 'staged', 'carrier_name' => 'DD', 'driver_name' => 'Jose']);
check(Database::fetchValue('SELECT carrier_name FROM jobs WHERE id = ?', [$job]) === 'KEN' && Database::fetchValue('SELECT status FROM jobs WHERE id = ?', [$job]) === 'booked', 'Move to Stage cannot give it another carrier either');

$di = (int) Database::fetchValue('SELECT MAX(id) FROM invoices');
call('GET', '/invoices/' . $di);
call('POST', '/invoices/' . $di . '/void', ['reason' => 'wrong']);
Database::execute("UPDATE jobs SET status = 'staged' WHERE id = ?", [$job]);
call('GET', '/jobs/' . $job . '/edit');
$edit(['carrier_name' => 'HH']);
check(Database::fetchValue('SELECT carrier_name FROM jobs WHERE id = ?', [$job]) === 'HH', 'after the invoice is voided the carrier can be changed again');
