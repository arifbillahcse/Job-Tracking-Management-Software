<?php

declare(strict_types=1);

/**
 * v1.64.0 (client, after the job-number fix: "verify if there are any issues like that on trip edit"): the other copies a trip entry
 * keeps of its job now follow it too, and a trip with a deleted job can still be saved.
 * Included by tests/run.php (after phase76.php).
 */

use App\Core\Database;

section('Trip edit: entry copies follow their job; a trip with a deleted job still saves');
fresh_db();
fresh_session();
sign_in(make_user('Admin', 'p77-admin@example.com'));
$fr = new \App\Repositories\ForemanRepository();
$alpha = $fr->create(['name' => 'Alpha', 'phone' => null]);
$beta = $fr->create(['name' => 'Beta', 'phone' => null]);
$gamma = $fr->create(['name' => 'Gamma', 'phone' => null]);
$j1 = mk_job(['job_number' => 'Q-1', 'from_location' => 'NY', 'to_location' => 'GA', 'broker' => 'B']);
mk_job(['job_number' => 'Q-2', 'from_location' => 'TX', 'to_location' => 'FL', 'broker' => 'B']);
mk_job(['job_number' => 'Q-3', 'from_location' => 'CA', 'to_location' => 'WA', 'broker' => 'B']);
call('GET', '/trips/create');
call('POST', '/trips', ['trip_number' => 'T77', 'foreman_id' => (string) $alpha, 'begins_on' => '2026-12-01', 'ends_on' => '', 'notes' => '', 'rows' => [
    ['job_number' => 'Q-1', 'job_date' => '2026-12-01', 'activity' => 'pickup', 'remark' => '', 'diesel' => '10'],
    ['job_number' => 'Q-2', 'job_date' => '2026-12-02', 'activity' => 'pickup', 'remark' => ''],
    ['job_number' => 'Q-1', 'job_date' => '2026-12-03', 'activity' => 'delivery', 'from_location' => 'Warehouse', 'remark' => ''],
]]);
$tid = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'T77'");
$rows = static fn (): array => Database::fetchAll('SELECT * FROM trip_jobs WHERE trip_id = ? ORDER BY job_date', [$tid]);
$post = static fn (array $rs): array => array_map(static fn (array $r): array => ['id' => (string) $r['id'], 'job_number' => (string) $r['job_number'], 'job_date' => (string) $r['job_date'], 'activity' => (string) $r['activity'], 'from_location' => (string) $r['from_location'], 'to_location' => (string) $r['to_location'], 'remark' => '', 'diesel' => (string) ($r['diesel'] ?? '')], $rs);
$save = static function (array $rowsPost, int $foreman, string $notes) use ($tid): bool {
    $u = (string) Database::fetchValue('SELECT updated_at FROM trips WHERE id = ?', [$tid]);
    call('POST', '/trips/' . $tid, ['trip_number' => 'T77', 'foreman_id' => (string) $foreman, 'begins_on' => '2026-12-01', 'ends_on' => '', 'notes' => $notes, 'loaded_at' => $u, 'rows' => $rowsPost]);
    return Database::fetchValue('SELECT notes FROM trips WHERE id = ?', [$tid]) === $notes;
};

$p = $post($rows());
$p[1]['job_number'] = 'Q-3';
check($save($p, $alpha, 'changed job'), 'an entry\'s Job # is changed to another job');
$r = $rows();
check($r[1]['job_number'] === 'Q-3' && $r[1]['from_location'] === 'CA' && $r[1]['to_location'] === 'WA', 'its From / To become the new job\'s (CA -> WA), not the old job\'s (TX -> FL)');
$p = $post($rows());
$p[1]['job_number'] = 'Q-2';
$p[1]['from_location'] = 'Dock 4';
check($save($p, $alpha, 'own place') && $rows()[1]['from_location'] === 'Dock 4' && $rows()[1]['to_location'] === 'FL', 'a From typed for the entry is kept; the empty-copied To takes the job\'s');

$u = (string) Database::fetchValue('SELECT updated_at FROM jobs WHERE id = ?', [$j1]);
call('POST', '/jobs/' . $j1, job_input(['job_number' => 'Q-1', 'from_location' => 'NJ', 'to_location' => 'SC', 'broker' => 'B', 'loaded_at' => $u]));
$r = $rows();
check($r[0]['from_location'] === 'NJ' && $r[0]['to_location'] === 'SC', 'when the job\'s From / To change, its trip entry follows (NJ -> SC)');
check($r[2]['from_location'] === 'Warehouse' && $r[2]['to_location'] === 'SC', 'an entry with its own From (Warehouse) keeps it');

Database::execute('UPDATE trip_jobs SET foreman_id = ? WHERE trip_id = ? AND job_date = ?', [$gamma, $tid, '2026-12-02']);
check($save($post($rows()), $beta, 'new foreman'), 'the trip is given another foreman');
$f = array_map('intval', array_column($rows(), 'foreman_id'));
check($f === [$beta, $gamma, $beta], 'the entries that had the trip\'s foreman follow it (By Foreman counts them for Beta); an entry with its own foreman keeps it');

(new \App\Services\JobService())->delete($j1);
check($save($post($rows()), $beta, 'with a deleted job'), 'a trip whose job is in the Trash can still be saved');
check(count($rows()) === 3 && (float) $rows()[0]['diesel'] === 10.0, 'and nothing on it is lost');

section('A renamed job stays on its invoices (lines follow the new number; saving the invoice keeps the link)');
fresh_db();
fresh_session();
\App\Core\Config::set('app.one_invoice_per_job', true);
set_carriers('BH Relocation inc');
sign_in(make_user('Admin', 'p77-inv@example.com'));
$jid = mk_job(['job_number' => 'OLD-1', 'status' => 'staged', 'carrier_name' => 'BH Relocation inc', 'driver_name' => 'Kenth', 'broker' => 'B', 'cf' => '100', 'carrier_rate' => '2', 'balance' => '500']);
$head = ['carrier' => 'BH Relocation inc', 'driver' => 'Kenth', 'invoice_date' => '2026-12-10'];
$blank = ['party' => '', 'customer' => '', 'phone' => '', 'from' => '', 'to' => '', 'cf' => '100', 'rate' => '', 'balance' => '', 'original' => '', 'remarks' => ''];
$di = \App\Services\InvoiceService::saveManual(null, 'DI', $head + ['lines' => [0 => ['job_number' => 'OLD-1'] + $blank]]);
check($di['ok'] === true, 'the job is on DI-1');
Database::execute('INSERT INTO invoices (type, seq, invoice_date, carrier, total_cf, subtotal, carrier_fee, labor, pads, paid_amount, total, voided_at, void_reason, created_at, updated_at) VALUES (?, 99, ?, ?, 0, 0, 0, 0, 0, 0, 0, ?, ?, ?, ?)', ['DI', '2026-12-01', 'BH Relocation inc', '2026-12-02 00:00:00', 'test', '2026-12-01 00:00:00', '2026-12-01 00:00:00']);
$vid = (int) Database::fetchValue('SELECT id FROM invoices WHERE seq = 99');
Database::execute("INSERT INTO invoice_lines (invoice_id, sort_order, job_id, job_number, customer, from_location, to_location, balance) VALUES (?, 1, ?, 'OLD-1', 'X', 'A', 'B', 0)", [$vid, $jid]);
$u = (string) Database::fetchValue('SELECT updated_at FROM jobs WHERE id = ?', [$jid]);
call('POST', '/jobs/' . $jid, job_input(['job_number' => 'NEW-1', 'broker' => 'B', 'loaded_at' => $u, 'carrier_name' => 'BH Relocation inc', 'driver_name' => 'Kenth', 'cf' => '100', 'carrier_rate' => '2']));
$line = static fn (int $inv): array => Database::fetchOne('SELECT job_number, job_id FROM invoice_lines WHERE invoice_id = ?', [$inv]);
check($line((int) $di['id'])['job_number'] === 'NEW-1', 'the line on DI-1 shows the new number');
check($line($vid)['job_number'] === 'OLD-1', 'a voided invoice is left exactly as it was');
$form = call('GET', '/invoices/' . $di['id'] . '/edit')->body();
check(str_contains($form, 'value="NEW-1"'), 'the invoice edit form shows the new number');
$r = \App\Services\InvoiceService::saveManual((int) $di['id'], 'DI', $head + ['lines' => [0 => ['job_id' => (string) $jid, 'job_number' => 'NEW-1'] + $blank]]);
check($r['ok'] === true && (int) $line((int) $di['id'])['job_id'] === $jid, 'saving the invoice again keeps the line linked to its job');

Database::execute("UPDATE invoice_lines SET job_number = 'STALE' WHERE invoice_id IN (?, ?)", [(int) $di['id'], $vid]);
$sql = trim(preg_replace('/^--.*$/m', '', (string) file_get_contents(BASE_PATH . '/database/migrations/042_invoice_lines_follow_job_number.sql')));
Database::execute(rtrim($sql, ';'));
check($line((int) $di['id'])['job_number'] === 'NEW-1' && $line($vid)['job_number'] === 'STALE', 'migration 042 repairs old copies on invoices that are not voided, and leaves voided ones alone');
