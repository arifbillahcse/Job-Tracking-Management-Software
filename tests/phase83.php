<?php

declare(strict_types=1);

/**
 * v1.70.0 (client: "when jobs in transit, carrier and driver required please"): a job going to Stage or In Transit needs a carrier AND
 * a driver, a staged job missing either is asked for them on its way to In Transit, and editing a Stage / In Transit job cannot empty
 * them. Jobs saved before without them are flagged on their page; nothing is changed in them. Delivered jobs and the import are as before.
 * Included by tests/run.php (after phase82.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Repositories\JobRepository;

section('Stage / In Transit: carrier and driver are required');
fresh_db();
fresh_session();
Clock::fake('2026-12-12');
sign_in(make_user('Admin', 'p83-admin@example.com'));
set_carriers("KEN\nDINOCA");
$mk = static fn (string $n): int => mk_job(['job_number' => $n, 'pickup_date' => '2026-12-01', 'first_available_date' => '2026-12-01', 'status' => 'booked', 'broker' => 'B']);
$status = static fn (int $id, array $post): mixed => call('POST', "/jobs/{$id}/status", $post);
$state = static fn (int $id): array => Database::fetchAll('SELECT status, carrier_name, driver_name, driver_phone FROM jobs WHERE id = ?', [$id])[0];

$a = $mk('RQ-1');
$page = call('GET', "/jobs/{$a}")->body();
check((bool) preg_match('~name="driver_name" required~', $page) && str_contains($page, 'Pick or type the carrier and the driver'), 'the Stage / In Transit dialog marks the driver as required');
foreach (['staged', 'in_transit'] as $to) {
    $status($a, ['to' => $to, 'carrier_name' => 'KEN']);
    check($state($a)['status'] === 'booked' && isset($_SESSION['_flash_next']['errors']['driver_name']), "Booked -> {$to} with a carrier but no driver is refused");
    $status($a, ['to' => $to, 'driver_name' => 'Dan Miller']);
    check($state($a)['status'] === 'booked' && isset($_SESSION['_flash_next']['errors']['carrier_name']), "Booked -> {$to} with a driver but no carrier is refused");
}
$status($a, ['to' => 'staged', 'carrier_name' => 'KEN', 'driver_name' => 'Dan Miller']);
check($state($a)['status'] === 'staged' && $state($a)['driver_name'] === 'Dan Miller' && $state($a)['driver_phone'] === null, 'with both it moves (the driver phone stays optional)');
$status($a, ['to' => 'in_transit']);
check($state($a)['status'] === 'in_transit', 'a staged job with both goes In Transit with one click, as before');

// A staged job saved before v1.70.0 with a carrier but no driver is asked for the driver on its way to In Transit.
$b = $mk('RQ-2');
Database::execute("UPDATE jobs SET status = 'staged', carrier_name = 'KEN', driver_name = NULL WHERE id = ?", [$b]);
check(str_contains(plain(call('GET', "/jobs/{$b}")->body()), 'Driver missing'), 'its page says the driver is missing');
$status($b, ['to' => 'in_transit']);
check($state($b)['status'] === 'staged', 'Move to In Transit asks for the driver instead of moving');
$status($b, ['to' => 'in_transit', 'carrier_name' => 'KEN', 'driver_name' => 'Ray Cole']);
check($state($b)['status'] === 'in_transit' && $state($b)['driver_name'] === 'Ray Cole', 'and moves once the driver is given');

// Editing: a Stage / In Transit job cannot be saved without both.
$edit = static function (int $id, array $over): void {
    $j = (new JobRepository())->find($id);
    call('GET', "/jobs/{$id}/edit");
    call('POST', "/jobs/{$id}", job_input(['job_number' => $j['job_number'], 'first_available_date' => '2026-12-01', 'loaded_at' => (string) $j['updated_at']] + $over));
};
$form = call('GET', "/jobs/{$a}/edit")->body();
check((bool) preg_match('~<input[^>]*name="carrier_name"[^>]*required~s', $form) && (bool) preg_match('~<input[^>]*name="driver_name"[^>]*required~s', $form) && str_contains($form, 'must have a carrier and a driver'), 'the edit form marks Carrier and Driver as required');
$edit($a, ['carrier_name' => 'KEN', 'driver_name' => '']);
check($state($a)['driver_name'] === 'Dan Miller' && isset($_SESSION['_flash_next']['errors']['driver_name']), 'the driver cannot be emptied on an In Transit job');
$edit($a, ['carrier_name' => '', 'driver_name' => 'Dan Miller']);
check($state($a)['carrier_name'] === 'KEN' && isset($_SESSION['_flash_next']['errors']['carrier_name']), 'nor the carrier');
$edit($a, ['carrier_name' => 'DINOCA', 'driver_name' => 'Ray Cole']);
check($state($a)['carrier_name'] === 'DINOCA' && $state($a)['driver_name'] === 'Ray Cole', 'they can still be changed');

// Delivered jobs and other moves are as before.
$c = $mk('RQ-3');
Database::execute("UPDATE jobs SET status = 'delivered', carrier_name = 'KEN', driver_name = NULL, loaded_date = '2026-12-01', delivery_date = '2026-12-05', delivered_at = '2026-12-05 00:00:00' WHERE id = ?", [$c]);
check(!str_contains(plain(call('GET', "/jobs/{$c}")->body()), 'missing'), 'a delivered job without a driver is not flagged');
$edit($c, ['notes' => 'delivered, no driver', 'loaded_date' => '2026-12-01', 'delivery_date' => '2026-12-05']);
check(Database::fetchValue('SELECT notes FROM jobs WHERE id = ?', [$c]) === 'delivered, no driver', 'and can be edited without one');
$d = $mk('RQ-4');
$status($d, ['to' => 'on_hold', 'note' => 'customer asked']);
check($state($d)['status'] === 'on_hold', 'On hold needs no carrier');
