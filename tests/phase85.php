<?php

declare(strict_types=1);

/**
 * v1.72.0 (client: "a pickup can take a couple of days, so I assign the same job again and again on the same trip, which is
 * good, but the Total to BH should be only 1 time"): within one trip a job's Total to BH counts once, on its first entry by date.
 * Included by tests/run.php (after phase84.php).
 */

use App\Core\Database;
use App\Services\TripService;

section('Trip: the same job on several days counts its Total to BH once');
fresh_db();
fresh_session();
$admin = make_user('Admin', 'p85-admin@example.com');
sign_in($admin);
$f = (new \App\Repositories\ForemanRepository())->create(['name' => 'Christy', 'phone' => null]);
foreach ([['P85-A', '2000'], ['P85-B', '900']] as [$n, $g]) {
    call('POST', '/jobs', job_input(['job_number' => $n, 'grand_total' => $g, 'deposit' => '', 'balance' => '', 'storage_fee_override' => '']));
}
check((float) Database::fetchValue("SELECT bh_total FROM jobs WHERE job_number = 'P85-A'") === 2000.0, 'job A has Total to BH 2000, job B 900');
call('POST', '/trips', ['trip_number' => 'T85', 'foreman_id' => (string) $f, 'begins_on' => '2026-12-01', 'ends_on' => '', 'notes' => '']);
$t = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'T85'");
// added out of date order on purpose; the 12/04 entry has a Total to BH typed by hand
foreach ([['P85-A', '2026-12-03', ''], ['P85-A', '2026-12-01', ''], ['P85-B', '2026-12-02', ''], ['P85-A', '2026-12-02', ''], ['P85-A', '2026-12-04', '500']] as [$n, $d, $typed]) {
    call('POST', "/trips/{$t}/jobs", ['job_number' => $n, 'job_date' => $d, 'activity' => 'pickup', 'total_to_bh' => $typed]);
}
check((int) Database::fetchValue('SELECT COUNT(*) FROM trip_jobs WHERE trip_id = ?', [$t]) === 5, 'all five entries are on the trip (the same job on four days is still allowed)');

$trip = (new TripService())->find($t);
check($trip['sheet_totals']['total_to_bh'] === '2900.00', 'the trip total counts job A once (2000) plus job B (900) = 2900, not 2000 x 4 + 900: ' . $trip['sheet_totals']['total_to_bh']);
$a = array_values(array_filter($trip['rows'], static fn (array $r): bool => $r['job_number'] === 'P85-A'));
check($a[0]['job_date'] === '2026-12-01' && (float) $a[0]['total_to_bh'] === 2000.0 && !isset($a[0]['total_to_bh_counted_on']), 'it counts on the first day (12/01), whatever order the entries were added in');
check($a[1]['total_to_bh'] === null && $a[2]['total_to_bh'] === null && $a[3]['total_to_bh'] === null
    && $a[1]['total_to_bh_counted_on'] === '2026-12-01' && $a[3]['total_to_bh_counted_on'] === '2026-12-01', 'the later days of the same job show no amount and point to the day it is counted on, a hand-typed 500 included');
check((float) Database::fetchValue("SELECT total_to_bh FROM trip_jobs WHERE trip_id = ? AND job_date = '2026-12-04'", [$t]) === 500.0, 'nothing is deleted: the typed 500 is still stored on its entry');
$b = array_values(array_filter($trip['rows'], static fn (array $r): bool => $r['job_number'] === 'P85-B'));
check((float) $b[0]['total_to_bh'] === 900.0, 'another job on the same trip counts normally');

$html = call('GET', "/trips/{$t}")->body();
check(substr_count($html, 'counted on ') === 3 && str_contains(plain($html), '$2,900.00'), 'the trip page shows "counted on" under the three later entries and the total $2,900.00');

// every entry of the job already has the amount stored (e.g. after Edit Trip filled the boxes): still once
Database::execute("UPDATE trip_jobs SET total_to_bh = '2000.00' WHERE trip_id = ? AND job_number = 'P85-A'", [$t]);
check((new TripService())->find($t)['sheet_totals']['total_to_bh'] === '2900.00', 'also when every entry of the job has the amount stored on it');

// another trip with the same job counts it there too (once per trip)
call('POST', '/trips', ['trip_number' => 'T86', 'foreman_id' => (string) $f, 'begins_on' => '2026-12-10', 'ends_on' => '', 'notes' => '']);
$t2 = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'T86'");
call('POST', "/trips/{$t2}/jobs", ['job_number' => 'P85-A', 'job_date' => '2026-12-11', 'activity' => 'delivery']);
check((new TripService())->find($t2)['sheet_totals']['total_to_bh'] === '2000.00', 'a different trip counts the job on its own sheet');

// the CSV export follows the trip page
$lines = array_map('str_getcsv', array_filter(explode("\n", substr(call('GET', '/trips/export')->content(), 3))));
$col = array_search('Total to BH', $lines[0], true);
$t85 = array_values(array_filter(array_slice($lines, 1), static fn (array $l): bool => $l[0] === 'T85' && $l[3] === 'P85-A'));
check(count($t85) === 4 && array_values(array_filter(array_column($t85, $col))) === ['2000.00'], 'the export has job A\'s Total to BH once on trip T85: ' . json_encode(array_column($t85, $col)));
check(in_array('2000.00', array_column(array_filter(array_slice($lines, 1), static fn (array $l): bool => $l[0] === 'T86'), $col), true), 'and once on trip T86');

// an entry not linked to a job (its job deleted and purged, or unknown) is grouped by its job number
check(TripService::sameJobKey(['job_id' => null, 'job_number' => ' ab-1 ']) === TripService::sameJobKey(['job_id' => null, 'job_number' => 'AB-1']) && TripService::sameJobKey(['job_id' => null, 'job_number' => '']) === null, 'entries without a job link are matched by job number; an entry with neither always counts');

section('Sidebar: Deleted Jobs (the Trash)');
fresh_session();
sign_in($admin);
$nav = (string) preg_replace('~.*?(<nav.*?</nav>).*~s', '$1', call('GET', '/jobs/trash')->body());
check(str_contains($nav, 'href="/jobs/trash"') && str_contains($nav, 'Deleted Jobs'), 'the sidebar has Deleted Jobs for someone who may delete and restore jobs');
check((bool) preg_match('#class="jt-nav-link active" href="/jobs/trash"#', $nav) && !preg_match('#class="jt-nav-link active" href="/jobs"#', $nav), 'on the Trash page, Deleted Jobs is highlighted (not All Jobs)');
$nav = (string) preg_replace('~.*?(<nav.*?</nav>).*~s', '$1', call('GET', '/jobs')->body());
check((bool) preg_match('#class="jt-nav-link active" href="/jobs"#', $nav) && !preg_match('#class="jt-nav-link active" href="/jobs/trash"#', $nav), 'on All Jobs, All Jobs is highlighted');
$staff = make_user('Staff', 'p85-staff@example.com');
fresh_session();
sign_in($staff);
check(!str_contains(call('GET', '/jobs')->body(), 'href="/jobs/trash"'), 'Staff (no delete / restore permission) does not see the link');
