<?php

declare(strict_types=1);

/**
 * v1.74.0 (client: "I made an invoice with the carrier and the driver; Move to Stage asks for them again. Can it be automatic?"):
 * saving a carrier invoice fills in the carrier, driver and driver phone of its jobs where they are empty; nothing is overwritten.
 * Included by tests/run.php (after phase86.php).
 */

use App\Core\Database;
use App\Services\InvoiceService;

section('Carrier invoice fills in an empty carrier / driver on its jobs');
fresh_db();
fresh_session();
$admin = make_user('Admin', 'p87-admin@example.com');
sign_in($admin);
call('POST', '/carriers', ['name' => 'KEN', 'address' => '', 'city' => '', 'phone' => '', 'dot_number' => '', 'mc_number' => '']);
call('POST', '/drivers', ['name' => 'Joe', 'phone' => '555-1111', 'license' => '', 'role' => 'driver']);
$e1 = mk_job(['job_number' => 'E-1']);
$e2 = mk_job(['job_number' => 'E-2', 'carrier_name' => 'KEN', 'driver_name' => 'Sam', 'driver_phone' => '555-2222']);
$e3 = mk_job(['job_number' => 'E-3', 'driver_name' => 'Mia']);
$line = static fn (string $n): array => ['job_number' => $n, 'party' => 'Prime Co', 'customer' => 'Ann Lee', 'phone' => '', 'from' => 'TN', 'to' => 'FL', 'cf' => '', 'rate' => '', 'balance' => '100', 'original' => '', 'remarks' => ''];
call('POST', '/invoices/new', ['type' => 'DI', 'carrier' => 'KEN', 'driver' => 'Joe', 'invoice_date' => '2026-12-14', 'lines' => [0 => $line('E-1'), 1 => $line('E-2'), 2 => $line('E-3')]]);
$inv = (int) Database::fetchValue("SELECT id FROM invoices WHERE type = 'DI'");
check($inv > 0, 'the carrier invoice is saved');
$job = static fn (int $id): array => Database::fetchOne('SELECT carrier_name, driver_name, driver_phone, carrier_id, driver_id FROM jobs WHERE id = ?', [$id]);
$j1 = $job($e1);
check($j1['carrier_name'] === 'KEN' && $j1['driver_name'] === 'Joe' && $j1['driver_phone'] === '555-1111', 'a job with no carrier and no driver gets the invoice\'s carrier, driver and the driver\'s phone');
check((int) $j1['carrier_id'] === (int) Database::fetchValue("SELECT id FROM carriers WHERE name = 'KEN'") && (int) $j1['driver_id'] === (int) Database::fetchValue("SELECT id FROM drivers WHERE name = 'Joe'"), 'and is linked to that carrier and driver');
$j2 = $job($e2);
check($j2['carrier_name'] === 'KEN' && $j2['driver_name'] === 'Sam' && $j2['driver_phone'] === '555-2222', 'a driver already on a job is never changed (Sam stays, with his phone)');
$j3 = $job($e3);
check($j3['carrier_name'] === 'KEN' && $j3['driver_name'] === 'Mia' && ($j3['driver_phone'] ?? null) === null, 'only the empty carrier is filled; the driver Mia stays and does not get Joe\'s phone');
check((int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'job_updated' AND entity_id = ? AND new_values LIKE '%from_invoice%'", [$e1]) === 1
    && (int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'job_updated' AND entity_id = ?", [$e2]) === 0, 'the filled-in job has an audit entry naming the invoice; the unchanged one has none');

$page = call('GET', "/jobs/{$e1}")->body();
check(preg_match('~name="carrier_name"[^>]*value="KEN"~', $page) === 1 && preg_match('~name="driver_name"[^>]*value="Joe"~', $page) === 1, 'the Move to Stage dialog opens with the carrier and the driver filled in');
$r = call('POST', "/jobs/{$e1}/status", ['to' => 'staged', 'carrier_name' => 'KEN', 'driver_name' => 'Joe', 'driver_phone' => '555-1111', 'note' => '']);
check(Database::fetchValue('SELECT status FROM jobs WHERE id = ?', [$e1]) === 'staged', 'and the job moves to Stage with them');

// a later save of the invoice does not touch the jobs again
$before = (int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'job_updated'");
Database::execute("UPDATE jobs SET driver_name = 'Joe B' WHERE id = ?", [$e1]);
check(InvoiceService::fillJobsFromInvoice($inv) === 0 && $job($e1)['driver_name'] === 'Joe B' && (int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'job_updated'") === $before, 'saving again changes nothing that is already filled in (a driver changed on the job stays)');

// voided invoices, company invoices and deleted jobs are left alone
$e4 = mk_job(['job_number' => 'E-4']);
Database::execute("INSERT INTO invoice_lines (invoice_id, sort_order, job_id, job_number, customer, balance) VALUES (?, 9, ?, 'E-4', 'X', 0)", [$inv, $e4]);
Database::execute("UPDATE invoices SET voided_at = '2026-12-14 10:00:00' WHERE id = ?", [$inv]);
check(InvoiceService::fillJobsFromInvoice($inv) === 0 && ($job($e4)['carrier_name'] ?? null) === null, 'a voided invoice fills in nothing');
Database::execute("UPDATE invoices SET voided_at = NULL, type = 'CI' WHERE id = ?", [$inv]);
check(InvoiceService::fillJobsFromInvoice($inv) === 0, 'a company invoice fills in nothing');
Database::execute("UPDATE invoices SET type = 'DI' WHERE id = ?", [$inv]);
Database::execute("UPDATE jobs SET deleted_at = '2026-12-14 10:00:00' WHERE id = ?", [$e4]);
check(InvoiceService::fillJobsFromInvoice($inv) === 0 && ($job($e4)['carrier_name'] ?? null) === null, 'a deleted job is not changed');

section('Correcting a carrier invoice corrects what it filled in on its jobs (v1.75.1)');
fresh_db();
fresh_session();
sign_in(make_user('Admin', 'p87b-admin@example.com'));
foreach (['KEN', 'KENN', 'BOB'] as $cn) {
    call('POST', '/carriers', ['name' => $cn, 'address' => '', 'city' => '', 'phone' => '', 'dot_number' => '', 'mc_number' => '']);
}
$f1 = mk_job(['job_number' => 'F-1']);
$f2 = mk_job(['job_number' => 'F-2', 'driver_name' => 'Sam']);
call('POST', '/invoices/new', ['type' => 'DI', 'carrier' => 'KENN', 'driver' => 'Jo', 'invoice_date' => '2026-12-14', 'lines' => [0 => $line('F-1'), 1 => $line('F-2')]]);
$inv = (int) Database::fetchValue("SELECT id FROM invoices WHERE type = 'DI'");
check($job($f1)['carrier_name'] === 'KENN' && $job($f1)['driver_name'] === 'Jo' && $job($f2)['driver_name'] === 'Sam', 'the invoice with the typo KENN / Jo fills in F-1 (and F-2\'s empty carrier)');
$r = call('POST', "/invoices/{$inv}/lines", ['carrier' => 'KEN', 'driver' => 'Joe', 'invoice_date' => '2026-12-14', 'lines' => [0 => $line('F-1'), 1 => $line('F-2')]]);
check($r->getHeader('Location') === '/invoices/' . $inv && Database::fetchValue('SELECT carrier FROM invoices WHERE id = ?', [$inv]) === 'KEN', 'correcting the invoice to KEN / Joe saves (it used to be refused: "job belongs to carrier KENN")');
check($job($f1)['carrier_name'] === 'KEN' && $job($f1)['driver_name'] === 'Joe' && $job($f2)['carrier_name'] === 'KEN' && $job($f2)['driver_name'] === 'Sam', 'the jobs follow the correction; the driver Sam typed on F-2 stays');
check((int) $job($f1)['carrier_id'] === (int) Database::fetchValue("SELECT id FROM carriers WHERE name = 'KEN'"), 'and F-1 is linked to the carrier KEN');
check(str_contains((string) Database::fetchValue("SELECT old_values FROM audit_logs WHERE action = 'job_updated' AND entity_id = ? ORDER BY id DESC LIMIT 1", [$f1]), 'KENN'), 'the audit entry shows the old value KENN');
$cnt = (int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'job_updated'");
call('POST', "/invoices/{$inv}/lines", ['carrier' => 'KEN', 'driver' => 'Joe', 'invoice_date' => '2026-12-15', 'lines' => [0 => $line('F-1'), 1 => $line('F-2')]]);
check((int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'job_updated'") === $cnt, 'saving again with the same carrier and driver changes no job');
// a carrier the job had on its own still blocks a different carrier
$f3 = mk_job(['job_number' => 'F-3', 'carrier_name' => 'BOB']);
$r = call('POST', '/invoices/new', ['type' => 'DI', 'carrier' => 'KEN', 'driver' => 'Joe', 'invoice_date' => '2026-12-14', 'lines' => [0 => $line('F-3')]]);
check((int) Database::fetchValue("SELECT COUNT(*) FROM invoices WHERE type = 'DI'") === 1 && $job($f3)['carrier_name'] === 'BOB', 'a job whose own carrier is BOB still cannot go on a KEN invoice');

