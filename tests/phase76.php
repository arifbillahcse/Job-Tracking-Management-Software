<?php

declare(strict_types=1);

/**
 * v1.63.0 (client, on job X6276399 / trip C1127: "when I edit and enter a new job id it does not update; after going to the trip it shows
 * the old one"): a trip entry keeps a copy of its job's number and customer; renaming the job now updates it, a trip whose entry still
 * shows an old number can be saved again, migration 041 repairs old copies, and a refused job save says why at the top of the form.
 * Included by tests/run.php (after phase75.php).
 */

use App\Core\Database;

section('Renaming a job updates its trip entries');
fresh_db();
fresh_session();
sign_in(make_user('Admin', 'p76-admin@example.com'));
$christy = (new \App\Repositories\ForemanRepository())->create(['name' => 'Christy', 'phone' => null]);
$id = mk_job(['job_number' => 'X6276399', 'customer_first_name' => 'Kenny', 'customer_last_name' => 'Snyder', 'broker' => null]);
call('GET', '/trips/create');
call('POST', '/trips', ['trip_number' => 'C1127', 'foreman_id' => (string) $christy, 'begins_on' => '2026-12-01', 'ends_on' => '', 'notes' => '', 'rows' => [
    ['job_number' => 'X6276399', 'job_date' => '2026-12-01', 'activity' => 'pickup', 'remark' => ''],
    ['job_number' => 'X6276399', 'job_date' => '2026-12-03', 'activity' => 'delivery', 'remark' => ''],
]]);
$tid = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'C1127'");
$loaded = static fn (string $t): string => (string) Database::fetchValue("SELECT updated_at FROM {$t} WHERE id = ?", [$t === 'jobs' ? $id : $tid]);

call('POST', '/jobs/' . $id, job_input(['job_number' => 'X7000001', 'customer_first_name' => 'Kenny', 'customer_last_name' => 'Snyder', 'broker' => '', 'loaded_at' => $loaded('jobs')]));
check(Database::fetchValue('SELECT job_number FROM jobs WHERE id = ?', [$id]) === 'X6276399', 'with no broker the save is refused (v1.62.0 rule)');
$form = call('GET', '/jobs/' . $id . '/edit')->body();
check(str_contains($form, 'The job was not saved.') && str_contains($form, 'Broker is required.'), 'and the top of the form says so (not only next to the Broker box)');

call('POST', '/jobs/' . $id, job_input(['job_number' => 'X7000001', 'customer_first_name' => 'Ken', 'customer_last_name' => 'Snyder', 'broker' => 'Prime', 'loaded_at' => $loaded('jobs')]));
check(Database::fetchValue('SELECT job_number FROM jobs WHERE id = ?', [$id]) === 'X7000001', 'with a broker the new job number is saved');
$copies = Database::fetchAll('SELECT job_number, customer_name FROM trip_jobs WHERE trip_id = ?', [$tid]);
check(array_unique(array_column($copies, 'job_number')) === ['X7000001'] && array_unique(array_column($copies, 'customer_name')) === ['Ken Snyder'], 'both trip entries now show the new number and customer');
$page = call('GET', '/trips/' . $tid)->body();
check(str_contains($page, 'X7000001') && !str_contains($page, 'X6276399'), 'the trip page shows the new number');

section('A trip whose entry still shows an old number can be saved (renamed before 1.63.0)');
Database::execute("UPDATE trip_jobs SET job_number = 'X6276399' WHERE trip_id = ?", [$tid]); // as left by an older version
$rows = (new \App\Repositories\TripRepository())->rows($tid);
$post = array_map(static fn (array $r): array => ['id' => (string) $r['id'], 'job_number' => (string) $r['job_number'], 'job_date' => (string) $r['job_date'], 'activity' => (string) $r['activity'], 'remark' => ''], $rows);
call('POST', '/trips/' . $tid, ['trip_number' => 'C1127', 'foreman_id' => (string) $christy, 'begins_on' => '2026-12-01', 'ends_on' => '', 'notes' => 'saved again', 'loaded_at' => $loaded('trips'), 'rows' => $post]);
check(Database::fetchValue('SELECT notes FROM trips WHERE id = ?', [$tid]) === 'saved again', 'the trip is saved (the entry stays linked to its job)');
check(array_unique(array_column(Database::fetchAll('SELECT job_number FROM trip_jobs WHERE trip_id = ?', [$tid]), 'job_number')) === ['X7000001'] && count(Database::fetchAll('SELECT id FROM trip_jobs WHERE trip_id = ?', [$tid])) === 2, 'and its entries take the job\'s current number; none is lost');

$other = mk_job(['job_number' => 'X6276399', 'customer_first_name' => 'New', 'customer_last_name' => 'Job']);
Database::execute("UPDATE trip_jobs SET job_number = 'X6276399' WHERE trip_id = ?", [$tid]);
$rows = (new \App\Repositories\TripRepository())->rows($tid);
$post = array_map(static fn (array $r): array => ['id' => (string) $r['id'], 'job_number' => (string) $r['job_number'], 'job_date' => (string) $r['job_date'], 'activity' => (string) $r['activity'], 'remark' => ''], $rows);
call('POST', '/trips/' . $tid, ['trip_number' => 'C1127', 'foreman_id' => (string) $christy, 'begins_on' => '2026-12-01', 'ends_on' => '', 'notes' => 'again', 'loaded_at' => $loaded('trips'), 'rows' => $post]);
check(array_unique(array_map('intval', array_column(Database::fetchAll('SELECT job_id FROM trip_jobs WHERE trip_id = ?', [$tid]), 'job_id'))) === [$id], 'even when a new job now uses the old number, the entries stay with their own job');

section('Migration 041 repairs entries renamed before 1.63.0');
Database::execute("UPDATE trip_jobs SET job_number = 'OLD-1' WHERE trip_id = ?", [$tid]);
$sql = (string) file_get_contents(BASE_PATH . '/database/migrations/041_trip_entries_follow_job_number.sql');
$stmt = trim(preg_replace('/^--.*$/m', '', $sql));
Database::execute(rtrim($stmt, ';'));
check(array_unique(array_column(Database::fetchAll('SELECT job_number FROM trip_jobs WHERE trip_id = ?', [$tid]), 'job_number')) === ['X7000001'], 'the old copies get the job\'s current number');
