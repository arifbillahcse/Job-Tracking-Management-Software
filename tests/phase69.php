<?php

declare(strict_types=1);

/**
 * v1.55.0 (client, on a trip's "Jobs on this trip": "I would like it sorted by date, oldest on top, newest [at the bottom]"):
 * the entries of a trip are listed by their date on the trip page, the trip form and the trips CSV; entries with no date come last.
 * Included by tests/run.php (after phase68.php).
 */

use App\Core\Clock;
use App\Core\Database;

section('Trip entries are sorted by date, oldest on top');
fresh_db();
fresh_session();
Clock::fake('2026-12-09');
sign_in(make_user('Admin', 'p69-admin@example.com'));
$joe = (new \App\Repositories\ForemanRepository())->create(['name' => 'Joe', 'phone' => null]);
foreach (['S-4', 'S-3', 'S-1', 'S-2', 'S-5'] as $no) {
    mk_job(['job_number' => $no, 'customer_first_name' => 'C' . $no, 'customer_last_name' => 'X']);
}
$row = static fn (string $no, string $date): array => ['job_number' => $no, 'job_date' => $date, 'activity' => 'pickup', 'bh' => '', 'diesel' => '', 'hotels' => '', 'helper' => '', 'misc' => '', 'commission' => '', 'extra' => '', 'remark' => ''];
call('GET', '/trips/create');
call('POST', '/trips', ['trip_number' => 'TR-69', 'foreman_id' => (string) $joe, 'begins_on' => '2026-12-01', 'ends_on' => '2026-12-06', 'notes' => '', 'rows' => [
    $row('S-4', '2026-12-04'), $row('S-3', '2026-12-03'), $row('S-1', '2026-12-01'), $row('S-2', '2026-12-02'),
]]);
$id = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'TR-69'");
check($id > 0, 'a trip is saved with its entries typed out of date order');
Database::execute("INSERT INTO trip_jobs (trip_id, job_id, sort_order, job_number, customer_name, job_date) VALUES (?, ?, 0, 'S-5', 'CS-5 X', NULL)", [$id, (int) Database::fetchValue("SELECT id FROM jobs WHERE job_number = 'S-5'")]);
$order = array_column((new \App\Repositories\TripRepository())->rows($id), 'job_number');
check($order === ['S-1', 'S-2', 'S-3', 'S-4', 'S-5'], 'the entries come oldest first, newest last, an entry with no date at the end (' . implode(', ', $order) . ')');
$pos = static fn (string $html): array => array_map(static fn (string $no): int => (int) strpos($html, 'value="' . $no . '"'), ['S-1', 'S-2', 'S-3', 'S-4']);
$form = $pos(call('GET', '/trips/' . $id . '/edit')->body());
check($form[0] > 0 && $form[0] < $form[1] && $form[1] < $form[2] && $form[2] < $form[3], 'the trip form shows them in date order');
$show = call('GET', '/trips/' . $id)->body();
$p = array_map(static fn (string $no): int => (int) strpos($show, '>' . $no . '<'), ['S-1', 'S-2', 'S-3', 'S-4']);
check($p[0] > 0 && $p[0] < $p[1] && $p[1] < $p[2] && $p[2] < $p[3], 'the trip page shows them in date order');
