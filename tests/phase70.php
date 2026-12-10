<?php

declare(strict_types=1);

/**
 * v1.56.0 (client, on the trip sheet: "where it says BH change it to BH collected, where it says Foreman change it to Foreman collected;
 * so we can delete this column [the BH collected / Foreman collected at the end]"). The amounts are typed where BH and Foreman were;
 * the old BH (text) and Foreman (pay) are no longer typed, but what a row holds in them is kept on save and still shown.
 * Included by tests/run.php (after phase69.php).
 */

use App\Core\Clock;
use App\Core\Database;

section('Trips: BH collected and Foreman collected where BH and Foreman were');
fresh_db();
fresh_session();
Clock::fake('2026-12-09');
sign_in(make_user('Admin', 'p70-admin@example.com'));
$joe = (new \App\Repositories\ForemanRepository())->create(['name' => 'Joe', 'phone' => null]);
mk_job(['job_number' => 'BC-1', 'customer_first_name' => 'Ann', 'customer_last_name' => 'Lee']);
$f = call('GET', '/trips/create')->body();
$pos = static fn (string $n): int => (int) strpos($f, $n);
check($pos('rows[0][to_location]') < $pos('rows[0][bh_collected]') && $pos('rows[0][bh_collected]') < $pos('rows[0][foreman_collected]') && $pos('rows[0][foreman_collected]') < $pos('rows[0][diesel]') && $pos('rows[0][zelle]') > $pos('rows[0][diesel]'), 'the form has BH collected and Foreman collected where BH and Foreman were, Zelle and Gallon after the expenses');
check(substr_count($f, 'name="rows[0][bh_collected]"') === 1 && substr_count($f, 'name="rows[0][foreman_collected]"') === 1 && !str_contains($f, 'name="rows[0][bh]"') && !str_contains($f, 'name="rows[0][foreman_pay]"') && !str_contains($f, '>BH<') && !str_contains($f, '>Foreman<'), 'each is there once; the old BH and Foreman boxes are gone');

call('POST', '/trips', ['trip_number' => 'BC-T', 'foreman_id' => (string) $joe, 'begins_on' => '2026-12-01', 'ends_on' => '2026-12-02', 'notes' => '', 'rows' => [
    ['job_number' => 'BC-1', 'job_date' => '2026-12-01', 'activity' => 'pickup', 'bh_collected' => '1200.50', 'foreman_collected' => '300', 'diesel' => '', 'hotels' => '', 'helper' => '', 'misc' => '', 'commission' => '', 'extra' => '', 'remark' => ''],
]]);
$id = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'BC-T'");
$row = Database::fetchOne('SELECT * FROM trip_jobs WHERE trip_id = ?', [$id]);
check((float) $row['bh_collected'] === 1200.5 && (float) $row['foreman_collected'] === 300.0, 'what is typed there is saved as BH collected and Foreman collected');
$pt = plain(call('GET', '/trips/' . $id)->body());
check(str_contains($pt, 'BH collected Foreman collected Diesel') && str_contains($pt, '$1,200.50 $300.00'), 'the trip page shows them in the same place');

// a row saved before v1.56.0 with the old BH text and Foreman pay keeps them when the trip is saved again
Database::execute("UPDATE trip_jobs SET bh = 'cash 50', foreman_pay = 75 WHERE trip_id = ?", [$id]);
$edit = call('GET', '/trips/' . $id . '/edit')->body();
check(str_contains(plain($edit), 'old BH: cash 50') && str_contains(plain($edit), 'old Foreman: 75'), 'the form shows the old values small under the new boxes');
preg_match('/name="loaded_at" value="([^"]+)"/', $edit, $m);
call('POST', '/trips/' . $id, ['loaded_at' => $m[1] ?? '', 'trip_number' => 'BC-T', 'foreman_id' => (string) $joe, 'begins_on' => '2026-12-01', 'ends_on' => '2026-12-02', 'notes' => 'saved again', 'rows' => [
    ['id' => (string) $row['id'], 'job_number' => 'BC-1', 'job_date' => '2026-12-01', 'activity' => 'pickup', 'bh' => 'cash 50', 'foreman_pay' => '75.00', 'bh_collected' => '1200.50', 'foreman_collected' => '310', 'diesel' => '', 'hotels' => '', 'helper' => '', 'misc' => '', 'commission' => '', 'extra' => '', 'remark' => ''],
]]);
$after = Database::fetchOne('SELECT * FROM trip_jobs WHERE trip_id = ?', [$id]);
check($after['bh'] === 'cash 50' && (float) $after['foreman_pay'] === 75.0 && (float) $after['foreman_collected'] === 310.0, 'saving again keeps the old BH and Foreman (nothing is lost) and saves the new amount');

section('Trips: Gallon right after Diesel (v1.57.0)');
$f = call('GET', '/trips/create')->body();
$p = static fn (string $n): int => (int) strpos($f, $n);
check($p('rows[0][diesel]') < $p('rows[0][gallon]') && $p('rows[0][gallon]') < $p('rows[0][hotels]') && substr_count($f, 'name="rows[0][gallon]"') === 1, 'the trip form has Gallon right after Diesel, once');
check(str_contains(plain(call('GET', '/trips/' . $id)->body()), 'Diesel Gallon Hotels Helpers MISC Commission Extra Zelle Remarks'), 'the trip page too');
$csv = call('GET', '/trips/export')->content();
$head = str_getcsv(explode("\n", substr($csv, 3))[0]);
check(array_search('Gallon', $head, true) === array_search('Diesel', $head, true) + 1, 'and the trips CSV');
