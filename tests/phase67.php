<?php

declare(strict_types=1);

/**
 * v1.53.1 (review): a carrier renamed in the list gives its jobs the new name, but a saved invoice keeps the old one. Editing that invoice
 * must still work for the jobs already on it, while a new job of another carrier is still refused.
 * Included by tests/run.php (after phase66.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\InvoiceService;

section('An invoice can still be edited after its carrier was renamed');
fresh_db();
fresh_session();
Clock::fake('2026-12-07');
\App\Core\Config::set('app.one_invoice_per_job', true);
set_carriers("KEN\nHH");
sign_in(make_user('Admin', 'p67-admin@example.com'));
mk_job(['job_number' => '300', 'status' => 'staged', 'carrier_name' => 'KEN', 'driver_name' => 'Jose', 'cf' => '100', 'carrier_rate' => '2', 'balance' => '500']);
mk_job(['job_number' => '301', 'status' => 'staged', 'carrier_name' => 'HH', 'driver_name' => 'Jose', 'cf' => '100', 'carrier_rate' => '2', 'balance' => '500']);
$line = static fn (string $no, string $remarks = ''): array => ['job_number' => $no, 'party' => 'Prime', 'customer' => 'C', 'phone' => '', 'from' => 'A', 'to' => 'B', 'cf' => '100', 'rate' => '2', 'balance' => '500', 'original' => '', 'remarks' => $remarks];
$input = static fn (string $carrier, array $lines): array => ['carrier' => $carrier, 'driver' => 'Jose', 'invoice_date' => '2026-12-01', 'lines' => $lines];

$saved = InvoiceService::saveManual(null, 'DI', $input('KEN', [0 => $line('300')]));
check($saved['ok'] === true, 'DI for KEN with job 300 of KEN is saved');
$id = (int) $saved['id'];

// What renaming KEN to "KEN Moving" in the Carriers list does to the jobs (CarrierService::save with renameJobs).
Database::execute("UPDATE jobs SET carrier_name = 'KEN Moving' WHERE carrier_name = 'KEN'");

$again = InvoiceService::saveManual($id, 'DI', $input('KEN', [0 => $line('300', 'edited after the rename')]));
check($again['ok'] === true, 'the invoice (header still KEN) can be edited: job 300 was already on it');
$added = InvoiceService::saveManual($id, 'DI', $input('KEN', [0 => $line('300'), 1 => $line('301')]));
check($added['ok'] === false && str_contains(implode(' ', $added['errors'] ?? []), 'Line 2: job 301 belongs to carrier HH'), 'a job of another carrier is still refused on that invoice');
$moved = InvoiceService::saveManual($id, 'DI', $input('HH', [0 => $line('300')]));
check($moved['ok'] === false && str_contains(implode(' ', $moved['errors'] ?? []), 'Line 1: job 300 belongs to carrier KEN Moving, not HH'), 'changing the header to another carrier is still refused');
$renamed = InvoiceService::saveManual($id, 'DI', $input('KEN Moving', [0 => $line('300')]));
check($renamed['ok'] === true, 'the header can take the new name of the carrier');
