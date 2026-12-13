<?php

declare(strict_types=1);

/**
 * v1.68.0 (client: "search by customer, foreman, phone, reference, job lot, carrier, driver on the All Jobs search box; put it in the placeholder"):
 * phones match whatever the punctuation, a foreman on any of the job's trip entries counts, and the placeholder names the fields.
 * Included by tests/run.php (after phase80.php).
 */

use App\Core\Database;

section('All Jobs search: customer, foreman, phone, job lot, carrier, driver');
fresh_db();
fresh_session();
sign_in(make_user('Admin', 'p81-admin@example.com'));
$fr = new \App\Repositories\ForemanRepository();
$christy = $fr->create(['name' => 'Christy Vale', 'phone' => null]);
$mike = $fr->create(['name' => 'Mike Ortega', 'phone' => null]);
$a = mk_job(['job_number' => 'S81-A', 'customer_first_name' => 'Lawrence', 'customer_last_name' => 'Gromley', 'customer_phone' => '(555) 123-4567',
    'carrier_name' => 'Blue Line Carriers', 'driver_name' => 'Hank Pruitt', 'driver_phone' => '555.987.6543', 'job_lot' => 'LOT-7781', 'broker' => 'Atlas Brokers']);
$b = mk_job(['job_number' => 'S81-B', 'customer_first_name' => 'Estelle', 'customer_last_name' => 'Doyle', 'customer_phone' => '+1 444 222 1111', 'broker' => 'B']);
Database::execute('UPDATE jobs SET foreman_id = ? WHERE id = ?', [$christy, $a]);
call('GET', '/trips/create');
call('POST', '/trips', ['trip_number' => 'T81', 'foreman_id' => (string) $mike, 'begins_on' => '2026-12-01', 'ends_on' => '', 'notes' => '', 'rows' => [
    ['job_number' => 'S81-B', 'job_date' => '2026-12-02', 'activity' => 'pickup'],
]]);
$find = static fn (string $q): array => numbers('all', criteria(['q' => $q]));

check($find('Gromley') === ['S81-A'] && $find('estelle doyle') === ['S81-B'], 'customer name');
check($find('Christy') === ['S81-A'], 'the job\'s foreman');
check(in_array('S81-B', $find('Ortega'), true), 'a foreman on one of the job\'s trip entries');
check($find('555-123-4567') === ['S81-A'] && $find('5551234567') === ['S81-A'] && $find('(555) 123') === ['S81-A'] && $find('1234567') === ['S81-A'], 'customer phone, whatever the punctuation');
check($find('4442221111') === ['S81-B'], 'a phone stored with +1 and spaces');
check($find('9876543') === ['S81-A'] && $find('555-987-6543') === ['S81-A'], 'driver phone');
check($find('LOT-7781') === ['S81-A'] && $find('7781') === ['S81-A'], 'job lot');
check($find('Blue Line') === ['S81-A'] && $find('Pruitt') === ['S81-A'], 'carrier and driver');
check($find('S81-B') === ['S81-B'] && $find('Atlas') === ['S81-A'], 'job # and broker');
check($find('Christy Gromley') === ['S81-A'] && $find('Christy Doyle') === [], 'every word must match somewhere');
check($find('100%') === [] && $find('_') === [], 'LIKE wildcards are still taken literally');

$body = call('GET', '/jobs')->body();
check(str_contains($body, 'placeholder="Search job #, reference, customer, phone, foreman, carrier, driver, job lot, broker, trip'), 'the placeholder names what it searches');
check(call('GET', '/jobs', [], ['q' => '555-123-4567'])->status() === 200 && str_contains(call('GET', '/jobs', [], ['q' => '555-123-4567'])->body(), 'S81-A'), 'the search box finds it on the page');

// v1.71.1: a foreman on an entry of a deleted trip does not count.
Database::execute("UPDATE trips SET deleted_at = '2026-12-05 00:00:00' WHERE trip_number = 'T81'");
Database::execute("UPDATE jobs SET foreman_id = NULL, trip_id = NULL WHERE job_number = 'S81-B'"); // only the entry links it to Mike
check(!in_array('S81-B', $find('Ortega'), true), 'a foreman on an entry of a deleted trip does not find the job');
