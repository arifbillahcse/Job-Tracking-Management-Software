<?php

declare(strict_types=1);

/**
 * v1.84.0 (client: "I already assigned carrier and driver, it does not assign automatically", job MU4735578): a carrier invoice typed
 * BEFORE its job existed fills in the job's carrier / driver / phone as soon as the job is added, imported or renamed to that number.
 * Plus the one-time catch-up (cli/fill-carriers.php) for jobs linked before this version. Included by tests/run.php (after phase91.php).
 */

use App\Core\Database;
use App\Repositories\JobRepository;
use App\Services\ImportService;
use App\Services\InvoiceService;

section('A carrier invoice typed before its job fills in the job when it is added (v1.84.0)');
fresh_db();
fresh_session();
$admin = make_user('Admin', 'p92-admin@example.com');
sign_in($admin);
call('POST', '/carriers', ['name' => 'BH Relocation inc', 'address' => '', 'city' => '', 'phone' => '', 'dot_number' => '', 'mc_number' => '']); // a carrier list with names: Move to Stage asks for the carrier
$line = static fn (string $n): array => ['job_number' => $n, 'party' => 'Safi', 'customer' => 'Ron Croom', 'phone' => '', 'from' => 'GA', 'to' => 'LA', 'cf' => '', 'rate' => '', 'balance' => '100', 'original' => '', 'remarks' => ''];
call('POST', '/invoices/new', ['type' => 'DI', 'carrier' => 'BH Relocation inc', 'driver' => 'Kemael', 'driver_phone' => '3374194916', 'invoice_date' => '2026-12-12',
    'lines' => [0 => $line('MU4735578'), 1 => $line('IMP-1'), 2 => $line('REN-NEW'), 3 => $line('HAS-1')]]);
$inv = (int) Database::fetchValue("SELECT id FROM invoices WHERE type = 'DI'");
check($inv > 0 && (int) Database::fetchValue('SELECT COUNT(*) FROM invoice_lines WHERE invoice_id = ? AND job_id IS NULL', [$inv]) === 4, 'the invoice is saved with job numbers that are not jobs yet (no link)');
$phone = (string) Database::fetchValue('SELECT driver_phone FROM invoices WHERE id = ?', [$inv]);
$job = static fn (string $n): ?array => Database::fetchOne('SELECT id, carrier_name, driver_name, driver_phone, carrier_id, driver_id FROM jobs WHERE job_number = ?', [$n]);

call('POST', '/jobs', job_input(['job_number' => 'MU4735578']));
$j = $job('MU4735578');
check($j !== null && $j['carrier_name'] === 'BH Relocation inc' && $j['driver_name'] === 'Kemael' && (string) ($j['driver_phone'] ?? '') === $phone, 'Add New Job: the new job takes the carrier, the driver and the phone of the invoice it is on');
check((int) Database::fetchValue('SELECT job_id FROM invoice_lines WHERE invoice_id = ? AND job_number = ?', [$inv, 'MU4735578']) === (int) $j['id'], 'and the invoice line is linked to it');
check((int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'job_updated' AND entity_id = ? AND new_values LIKE ?", [(int) $j['id'], '%"from_invoice":"DI-%']) === 1, 'the job history says it came from the invoice');
check(preg_match('~name="carrier_name"[^>]*value="BH Relocation inc"~', call('GET', '/jobs/' . $j['id'])->body()) === 1, 'Move to Stage opens with the carrier filled in (nothing to type again)');

// a job that comes in with its own carrier and driver keeps them
mk_job(['job_number' => 'HAS-1', 'carrier_name' => 'Other Co', 'driver_name' => 'Sam']);
InvoiceService::relinkLines(); // what Add New Job / Import / Rename run
check($job('HAS-1')['carrier_name'] === 'Other Co' && $job('HAS-1')['driver_name'] === 'Sam' && (int) Database::fetchValue('SELECT job_id FROM invoice_lines WHERE invoice_id = ? AND job_number = ?', [$inv, 'HAS-1']) === (int) $job('HAS-1')['id'], 'a job that already has a carrier and driver is linked but never changed');

section('Import and rename (v1.84.0)');
$uid = (int) $admin['id'];
$svc = new ImportService();
$staged = $svc->stage(upload_of(tmp_file(csv_text([CSV_HEAD, csv_row('IMP-1')])), 'p92.csv'), $uid);
check($staged['ok'] && $svc->commit((int) $staged['batch'], $uid)['ok'], 'a job with the invoice\'s number is imported');
check($job('IMP-1')['carrier_name'] === 'BH Relocation inc' && $job('IMP-1')['driver_name'] === 'Kemael', 'Import: the imported job takes the invoice\'s carrier and driver');

$ren = mk_job(['job_number' => 'REN-OLD']);
call('POST', "/jobs/{$ren}", job_input(['job_number' => 'REN-NEW', 'loaded_at' => (string) (new JobRepository())->find($ren)['updated_at']]));
check($job('REN-NEW') !== null && $job('REN-NEW')['carrier_name'] === 'BH Relocation inc' && $job('REN-NEW')['driver_name'] === 'Kemael', 'Rename: a job renamed to the invoice\'s number takes its carrier and driver');

section('A voided invoice fills in nothing (v1.84.0)');
call('POST', '/invoices/new', ['type' => 'DI', 'carrier' => 'Void Co', 'driver' => 'Vic', 'invoice_date' => '2026-12-12', 'lines' => [0 => $line('VOID-1')]]);
$void = (int) Database::fetchValue("SELECT id FROM invoices WHERE carrier = 'Void Co'");
Database::execute("UPDATE invoices SET voided_at = '2026-12-13 10:00:00' WHERE id = ?", [$void]);
call('POST', '/jobs', job_input(['job_number' => 'VOID-1']));
check(($job('VOID-1')['carrier_name'] ?? null) === null && ($job('VOID-1')['driver_name'] ?? null) === null, 'a job on a voided carrier invoice gets nothing');

section('One-time catch-up for jobs linked before v1.84.0 (cli/fill-carriers.php)');
$old = mk_job(['job_number' => 'OLD-1']);
Database::execute("INSERT INTO invoice_lines (invoice_id, sort_order, job_id, job_number, customer, balance) VALUES (?, 9, ?, 'OLD-1', 'X', 0)", [$inv, $old]);
$dry = InvoiceService::fillAllCarrierInvoices(true);
check(count($dry) === 1 && $dry[0]['job'] === 'OLD-1' && $dry[0]['set']['carrier_name'] === 'BH Relocation inc' && ($job('OLD-1')['carrier_name'] ?? null) === null, 'the dry run lists the one job it would fill in and changes nothing');
$done = InvoiceService::fillAllCarrierInvoices(false);
check(count($done) === 1 && $job('OLD-1')['carrier_name'] === 'BH Relocation inc' && $job('OLD-1')['driver_name'] === 'Kemael', '--apply fills it in');
check(InvoiceService::fillAllCarrierInvoices(false) === [] && $job('HAS-1')['carrier_name'] === 'Other Co' && ($job('VOID-1')['carrier_name'] ?? null) === null, 'a second run does nothing; a job with its own carrier and a voided invoice\'s job stay as they are');
