<?php

declare(strict_types=1);

/**
 * v1.61.0 (client):
 *  - trips: "we need to delete individual jobs if it is a mistake, not the whole trip": tick Remove on an entry and save;
 *  - invoices: "balance due is not coming automatically": a line saved with Bal. Due 0.00 takes the job's balance on save;
 *  - invoices: "labor cost should not be copied, it is a different labor; it needs to be empty": the Labor box starts empty and the
 *    browser is told not to fill it in by itself.
 * Included by tests/run.php (after phase73.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\InvoiceService;

section('Trips: one entry can be removed without deleting the trip');
fresh_db();
fresh_session();
Clock::fake('2026-12-11');
sign_in(make_user('Admin', 'p74-admin@example.com'));
$joe = (new \App\Repositories\ForemanRepository())->create(['name' => 'Joe', 'phone' => null]);
mk_job(['job_number' => 'R-1', 'customer_first_name' => 'Ann', 'customer_last_name' => 'X']);
mk_job(['job_number' => 'R-2', 'customer_first_name' => 'Bob', 'customer_last_name' => 'Y']);
$row = static fn (string $no, string $date, string $diesel): array => ['job_number' => $no, 'job_date' => $date, 'activity' => 'pickup', 'diesel' => $diesel, 'remark' => ''];
call('GET', '/trips/create');
call('POST', '/trips', ['trip_number' => 'TR-74', 'foreman_id' => (string) $joe, 'begins_on' => '2026-12-01', 'ends_on' => '2026-12-06', 'notes' => '', 'rows' => [
    $row('R-1', '2026-12-01', '100'), $row('R-2', '2026-12-02', '50'),
]]);
$id = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'TR-74'");
$rows = (new \App\Repositories\TripRepository())->rows($id);
Database::execute("UPDATE trip_jobs SET bh = 'old note' WHERE trip_id = ? AND job_number = 'R-2'", [$id]);
$rows = (new \App\Repositories\TripRepository())->rows($id);
check(count($rows) === 2, 'the trip has two entries');
$edit = call('GET', '/trips/' . $id . '/edit')->body();
check(str_contains($edit, 'data-trip-remove') && str_contains($edit, '>Remove</th>'), 'the trip form has a Remove tick on each saved entry');
$loaded = (string) Database::fetchValue('SELECT updated_at FROM trips WHERE id = ?', [$id]);
$post = static function (array $r, bool $remove): array {
    $p = ['id' => (string) $r['id'], 'job_number' => $r['job_number'], 'job_date' => (string) $r['job_date'], 'activity' => (string) $r['activity'], 'diesel' => (string) $r['diesel'], 'remark' => '', 'bh' => (string) ($r['bh'] ?? '')];
    return $remove ? $p + ['remove' => '1'] : $p;
};
call('POST', '/trips/' . $id, ['trip_number' => 'TR-74', 'foreman_id' => (string) $joe, 'begins_on' => '2026-12-01', 'ends_on' => '2026-12-06', 'notes' => '', 'loaded_at' => $loaded, 'rows' => [
    $post($rows[0], false), $post($rows[1], true),
]]);
$after = (new \App\Repositories\TripRepository())->rows($id);
check(array_column($after, 'job_number') === ['R-1'], 'saving with R-2 ticked takes only that entry off (even though it held an old BH note)');
check((float) $after[0]['diesel'] === 100.0, 'the other entry keeps its amounts');
check(Database::fetchValue('SELECT deleted_at FROM trips WHERE id = ?', [$id]) === null, 'the trip itself is not deleted');
$audit = last_audit('trip_updated');
check($audit !== null && str_contains((string) $audit['old_values'], 'R-2'), 'the change is in the audit log (R-2 in the old job list)');

section('Invoice / Carrier: a Bal. Due of 0.00 is filled from the job; Labor starts empty');
fresh_db();
fresh_session();
Clock::fake('2026-12-11');
\App\Core\Config::set('app.one_invoice_per_job', true);
set_carriers("BH Relocation inc");
sign_in(make_user('Admin', 'p74-inv@example.com'));
mk_job(['job_number' => 'B-1', 'status' => 'staged', 'carrier_name' => 'BH Relocation inc', 'driver_name' => 'Kenth', 'cf' => '300', 'carrier_rate' => '2', 'balance' => '1200']);
mk_job(['job_number' => 'B-2', 'status' => 'staged', 'carrier_name' => 'BH Relocation inc', 'driver_name' => 'Kenth', 'cf' => '300', 'carrier_rate' => '2.25', 'balance' => '0']);
$line = static fn (string $no, string $bal): array => ['job_number' => $no, 'party' => '', 'customer' => '', 'phone' => '', 'from' => '', 'to' => '', 'cf' => '300', 'rate' => '', 'balance' => $bal, 'original' => '', 'remarks' => ''];
$head = ['carrier' => 'BH Relocation inc', 'driver' => 'Kenth', 'invoice_date' => '2026-12-10'];
$di = InvoiceService::saveManual(null, 'DI', $head + ['lines' => [0 => $line('B-1', '0.00'), 1 => $line('B-2', '')]]);
check($di['ok'] === true, 'the invoice is saved');
$bal = static fn (string $no): float => (float) Database::fetchValue('SELECT balance FROM invoice_lines WHERE invoice_id = ? AND job_number = ?', [$di['id'], $no]);
check($bal('B-1') === 1200.0, 'a line saved with Bal. Due 0.00 gets the job\'s balance (1200.00)');
check($bal('B-2') === 0.0, 'a job that owes nothing stays at 0.00');
$di2 = InvoiceService::saveManual((int) $di['id'], 'DI', $head + ['lines' => [0 => $line('B-1', '900'), 1 => $line('B-2', '')]]);
check($di2['ok'] === true && $bal('B-1') === 900.0, 'a Bal. Due you type yourself is kept');
$form = call('GET', '/invoices/new', [], ['type' => 'DI'])->body();
check((bool) preg_match('/id="f-labor"[^>]*value=""/', $form) && (bool) preg_match('/id="f-labor"[^>]*autocomplete="off"/', $form), 'a new invoice starts with an empty Labor cost box that the browser does not fill in');
