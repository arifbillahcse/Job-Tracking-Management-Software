<?php

declare(strict_types=1);

/**
 * v1.34.0 (Phase 5 of the client's sheets): trip mileage (start, end, total, miles per gallon) and the Zelle, BH collected, Foreman collected
 * and Gallon columns on a trip's entries. Included by tests/run.php (after phase50.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Repositories\TripRepository;
use App\Services\TripService;
use App\Services\TripTotals;

section('Trip mileage and the collection columns');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p51-admin@example.com');
sign_in($admin);
$now = gmdate('Y-m-d H:i:s');
$joe = Database::insert('INSERT INTO foremen (name, phone, active, created_at, updated_at) VALUES (?, NULL, 1, ?, ?)', ['Joe Foreman', $now, $now]);
$j1 = mk_job(['job_number' => 'TM-1', 'customer_first_name' => 'Ann', 'customer_last_name' => 'Lee']);
$j2 = mk_job(['job_number' => 'TM-2', 'customer_first_name' => 'Bob', 'customer_last_name' => 'Ray']);

$form = call('GET', '/trips/create')->body();
check(str_contains($form, 'name="mile_start"') && str_contains($form, 'name="mile_end"') && str_contains($form, 'name="rows[0][zelle]"') && str_contains($form, 'name="rows[0][bh_collected]"') && str_contains($form, 'name="rows[0][foreman_collected]"') && str_contains($form, 'name="rows[0][gallon]"'), 'the trip form has Mile start, Mile end and Zelle, BH collected, Foreman collected, Gallon on every entry');
$post = [
    'trip_number' => 'MI-1', 'foreman_id' => (string) $joe, 'begins_on' => '2026-11-10', 'ends_on' => '2026-11-12', 'mile_start' => '10000', 'mile_end' => '10450.5',
    'rows' => [
        ['job_number' => 'TM-1', 'job_date' => '2026-11-10', 'activity' => 'pickup', 'diesel' => '100', 'zelle' => '200.50', 'bh_collected' => '300', 'foreman_collected' => '50.25', 'gallon' => '30.5'],
        ['job_number' => 'TM-2', 'job_date' => '2026-11-11', 'activity' => 'delivery', 'diesel' => '80', 'zelle' => '10', 'bh_collected' => '', 'foreman_collected' => '20', 'gallon' => '19.5'],
    ],
];
call('GET', '/trips/create');
$r = call('POST', '/trips', $post);
$tid = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'MI-1'");
$trip = (new TripService())->find($tid);
check($r->status() === 302 && $tid > 0 && number_format((float) $trip['mile_start'], 2, '.', '') === '10000.00' && number_format((float) $trip['mile_end'], 2, '.', '') === '10450.50', 'a trip is saved with its mile start and mile end');
check($trip['total_mileage'] === '450.50' && $trip['total_gallons'] === '50.000' && $trip['mpg'] === '9.01', 'total mileage = 450.50, total gallons = 50.000 (3 decimals since v1.58.0), miles per gallon = 450.50 / 50 = 9.01');
$rows = (new TripRepository())->rows($tid);
check(number_format((float) $rows[0]['zelle'], 2, '.', '') === '200.50' && number_format((float) $rows[0]['bh_collected'], 2, '.', '') === '300.00' && number_format((float) $rows[0]['foreman_collected'], 2, '.', '') === '50.25' && number_format((float) $rows[0]['gallon'], 2, '.', '') === '30.50' && $rows[1]['bh_collected'] === null, 'the four columns are saved on each entry (an empty one stays empty)');
check($trip['sheet_totals']['zelle'] === '210.50' && $trip['sheet_totals']['bh_collected'] === '300.00' && $trip['sheet_totals']['foreman_collected'] === '70.25' && $trip['sheet_totals']['gallon'] === '50.000', 'their totals are plain sums (210.50, 300.00, 70.25, gallons 50.000)');
check($trip['totals']['total'] === '180.00' && TripTotals::forRows($rows)['total'] === '180.00', 'Total expenses is still the six expense columns only (100 + 80 = 180.00), the collections are not in it');

$show = call('GET', "/trips/{$tid}")->body();
$flat = trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', $show) ?? '') ?? '');
check(str_contains($flat, 'Mileage 10,000') && str_contains($flat, '450.5 miles') || str_contains($flat, '450.50 miles') || str_contains($flat, '450.5'), 'the trip page shows the mileage and its total');
check(str_contains($flat, 'Miles per gallon 9.01') && str_contains($flat, 'Gallons 50'), 'and the gallons and the miles per gallon');
check(str_contains($flat, 'Zelle') && str_contains($flat, 'BH collected') && str_contains($flat, 'Foreman collected') && str_contains($flat, 'Gallon') && str_contains($flat, '$200.50') && str_contains($flat, '$210.50'), 'the entries table has the four columns, with their totals');

section('Trip mileage: checks and editing');
$bad = $post;
$bad['trip_number'] = 'MI-BAD';
$bad['mile_end'] = '9000';
call('GET', '/trips/create');
call('POST', '/trips', $bad);
check((int) Database::fetchValue("SELECT COUNT(*) FROM trips WHERE trip_number = 'MI-BAD'") === 0, 'a Mile end below the Mile start is refused');
foreach ([['mile_start', 'abc', 'a mile start that is not a number'], ['mile_end', '-5', 'a negative mile end'], ['rows' => 0, 'gallon', '-1', 'a negative gallon']] as $case) {
    $label = array_pop($case);
    $value = array_pop($case);
    $field = array_pop($case);
    $copy = $post;
    $copy['trip_number'] = 'MI-X';
    if ($field === 'gallon') {
        $copy['rows'][0]['gallon'] = $value;
    } else {
        $copy[$field] = $value;
    }
    call('GET', '/trips/create');
    call('POST', '/trips', $copy);
    check((int) Database::fetchValue("SELECT COUNT(*) FROM trips WHERE trip_number = 'MI-X'") === 0, 'refused: ' . $label);
}
call('GET', '/trips'); // a refused form leaves its typed values flashed for the next page; this one reads them away
$edit = call('GET', "/trips/{$tid}/edit")->body();
check(preg_match('~name="mile_start" value="10000(\.00)?"~', $edit) === 1 && preg_match('~name="rows\[0\]\[gallon\]" value="30(\.5|\.50)?"~', $edit) === 1, 'the edit form shows the saved mileage and gallons');
$current = Database::fetchOne('SELECT updated_at FROM trips WHERE id = ?', [$tid]);
$post2 = $post;
$post2['mile_end'] = '10500';
$post2['loaded_at'] = (string) $current['updated_at'];
foreach ((new TripRepository())->rows($tid) as $i => $row) {
    $post2['rows'][$i]['id'] = (string) $row['id'];
}
call('GET', "/trips/{$tid}/edit");
call('POST', "/trips/{$tid}", $post2);
$after = (new TripService())->find($tid);
check($after['total_mileage'] === '500.00' && $after['mpg'] === '10.00', 'editing the trip changes the total mileage (500.00) and the miles per gallon (10.00)');
check(last_audit('trip_updated') !== null && str_contains((string) last_audit('trip_updated')['new_values'], 'mile_end'), 'the change is audited');

section('Trip mileage: the export and who sees what');
$csv = call('GET', '/trips/export')->content();
check(str_contains($csv, 'Zelle') && str_contains($csv, 'BH Collected') && str_contains($csv, 'Foreman Collected') && str_contains($csv, 'Gallon') && str_contains($csv, '200.50'), 'the trips CSV has the four columns');
fresh_session();
make_role('Mileage Clerk', ['trips.view', 'trips.manage']);
sign_in(make_user('Mileage Clerk', 'p51-clerk@example.com'));
$clerkPage = call('GET', "/trips/{$tid}")->body();
$clerkFlat = trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', $clerkPage) ?? '') ?? '');
check(str_contains($clerkFlat, 'Mileage') && !str_contains($clerkFlat, 'Miles per gallon') && !str_contains($clerkFlat, 'Zelle') && !str_contains($clerkFlat, '$200.50'), 'someone without trips.financials sees the mileage but not the gallons, miles per gallon or the collections');
$formClerk = call('GET', "/trips/{$tid}/edit")->body();
check(str_contains($formClerk, 'name="mile_start"') && !str_contains($formClerk, 'name="rows[0][zelle]"'), 'and can edit the mileage but has no collection boxes');
