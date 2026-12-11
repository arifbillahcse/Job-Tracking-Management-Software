<?php

declare(strict_types=1);

/**
 * v1.65.0 (client, on trip C1127: "I want to delete a job from a specific trip, not the whole trip, and not from the board; maybe I want to
 * assign it to a different foreman"; the main trip should not be deletable): Remove / Move on the trip page and the job page; a trip
 * with jobs on it cannot be deleted.
 * Included by tests/run.php (after phase77.php).
 */

use App\Core\Database;

section('A job can be taken off one trip, or moved to another foreman\'s trip; a trip with jobs cannot be deleted');
fresh_db();
fresh_session();
sign_in(make_user('Admin', 'p78-admin@example.com'));
$fr = new \App\Repositories\ForemanRepository();
$christy = $fr->create(['name' => 'Christy', 'phone' => null]);
$mike = $fr->create(['name' => 'Mike', 'phone' => null]);
$mj = mk_job(['job_number' => 'MJ13082', 'customer_first_name' => 'Lawrence', 'customer_last_name' => 'Gromley', 'broker' => 'B']);
$a1 = mk_job(['job_number' => 'A1677673', 'customer_first_name' => 'Estelle', 'customer_last_name' => 'Doyle', 'broker' => 'B']);
call('GET', '/trips/create');
call('POST', '/trips', ['trip_number' => 'C1127', 'foreman_id' => (string) $christy, 'begins_on' => '2026-11-27', 'ends_on' => '2026-12-04', 'notes' => '', 'rows' => [
    ['job_number' => 'MJ13082', 'job_date' => '2026-11-27', 'remark' => '', 'diesel' => '100'],
    ['job_number' => 'MJ13082', 'job_date' => '2026-11-28', 'remark' => '', 'diesel' => '50'],
    ['job_number' => 'A1677673', 'job_date' => '2026-11-28', 'remark' => ''],
    ['job_number' => 'MJ13082', 'job_date' => '2026-11-29', 'remark' => ''],
]]);
call('GET', '/trips/create');
call('POST', '/trips', ['trip_number' => 'M200', 'foreman_id' => (string) $mike, 'begins_on' => '2026-12-01', 'ends_on' => '', 'notes' => '', 'rows' => []]);
$c = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'C1127'");
$m = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'M200'");
$entries = static fn (int $t, ?int $job = null): int => (int) Database::fetchValue('SELECT COUNT(*) FROM trip_jobs WHERE trip_id = ?' . ($job !== null ? ' AND job_id = ' . $job : ''), [$t]);
$jobRow = static fn (int $id): array => Database::fetchOne('SELECT trip_id, foreman_id, deleted_at FROM jobs WHERE id = ?', [$id]);

$page = call('GET', '/trips/' . $c)->body();
check(str_contains($page, '/trips/' . $c . '/entries/') && str_contains($page, '>Remove</button>') && str_contains($page, '>Move</a>'), 'each entry on the trip page has Remove and Move');
check(str_contains($page, 'disabled') && str_contains($page, 'A trip with jobs cannot be deleted'), 'Delete trip is greyed out while the trip has jobs');
call('POST', '/trips/' . $c . '/delete');
check(Database::fetchValue('SELECT deleted_at FROM trips WHERE id = ?', [$c]) === null, 'and the server refuses it too');

$e = (int) Database::fetchValue("SELECT id FROM trip_jobs WHERE trip_id = ? AND job_id = ? AND job_date = '2026-11-29'", [$c, $mj]);
call('POST', '/trips/' . $c . '/entries/' . $e . '/delete');
check($entries($c, $mj) === 2 && $entries($c) === 3, 'Remove on one entry takes only that entry off (MJ13082 keeps its other two days)');
check((int) $jobRow($mj)['trip_id'] === $c, 'the job is still on the trip (it has entries left)');

$a1Entry = (int) Database::fetchValue('SELECT id FROM trip_jobs WHERE trip_id = ? AND job_id = ?', [$c, $a1]);
call('POST', '/trips/' . $c . '/entries/' . $a1Entry . '/delete');
check($entries($c, $a1) === 0 && $jobRow($a1)['trip_id'] === null && $jobRow($a1)['deleted_at'] === null && (int) $jobRow($a1)['foreman_id'] === $christy, 'removing a job\'s last entry takes it off the trip; it stays on the board with its foreman');
check(str_contains((string) Database::fetchValue("SELECT old_values FROM audit_logs WHERE action = 'trip_updated' ORDER BY id DESC LIMIT 1"), 'A1677673'), 'what was removed is kept in the audit log');

$jobPage = call('GET', '/jobs/' . $mj)->body();
check(str_contains($jobPage, '/trips/' . $c . '/jobs/' . $mj . '/remove') && str_contains($jobPage, '/trips/' . $c . '/jobs/' . $mj . '/move') && str_contains($jobPage, 'M200 &middot; Mike'), 'the job page offers Remove from trip and Move to another trip / foreman');
Database::execute("UPDATE trips SET updated_at = '2026-01-01 00:00:00' WHERE id IN (?, ?)", [$c, $m]);
call('POST', '/trips/' . $c . '/jobs/' . $mj . '/move', ['to_trip' => (string) $m, 'back' => 'job']);
$changed = Database::fetchValue("SELECT COUNT(*) FROM trips WHERE id IN (?, ?) AND updated_at <> '2026-01-01 00:00:00'", [$c, $m]) == 2;
check($entries($c, $mj) === 0 && $entries($m, $mj) === 2, 'Move takes all its entries to trip M200');
check((float) Database::fetchValue('SELECT SUM(diesel) FROM trip_jobs WHERE trip_id = ?', [$m]) === 150.0, 'with their expenses');
check((int) $jobRow($mj)['trip_id'] === $m && (int) $jobRow($mj)['foreman_id'] === $mike, 'the job now belongs to trip M200 and foreman Mike');
check(array_unique(array_map('intval', array_column(Database::fetchAll('SELECT foreman_id FROM trip_jobs WHERE trip_id = ?', [$m]), 'foreman_id'))) === [$mike], 'its entries count for Mike in By foreman');
call('POST', '/trips/' . $m . '/jobs/' . $mj . '/move', ['to_trip' => (string) $m]);
check($entries($m, $mj) === 2, 'moving to the same trip does nothing');

check($changed, 'Move marks the trips as changed (an edit form opened before cannot save over them)');

call('POST', '/trips/' . $c . '/delete');
check(Database::fetchValue('SELECT deleted_at FROM trips WHERE id = ?', [$c]) !== null, 'once it is empty, the trip can be deleted');
check($jobRow($mj)['deleted_at'] === null && $jobRow($a1)['deleted_at'] === null, 'no job was deleted along the way');

$staff = make_user('Staff', 'p78-staff@example.com');
sign_in($staff);
$r = call('POST', '/trips/' . $m . '/jobs/' . $mj . '/remove');
check($r->status() === 403 && $entries($m, $mj) === 2, 'a user who may not manage trips cannot remove a job from a trip');
