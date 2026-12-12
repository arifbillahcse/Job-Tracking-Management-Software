<?php

declare(strict_types=1);

/**
 * v1.37.0 (relationships, step 2: Driver): jobs.driver_id links a job to its driver (a foreman or helper is a driver with that role). The driver
 * name on the job is kept; the link is filled from it and follows it. Included by tests/run.php (after phase53.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Repositories\JobRepository;
use App\Services\DeployCheck;
use App\Services\DriverService;

section('Driver link: the migration fills it from the name');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p54-admin@example.com');
sign_in($admin);
set_carriers('KEN');
$now = gmdate('Y-m-d H:i:s');
Database::execute("INSERT INTO drivers (name, role, created_at, updated_at) VALUES ('Hasan', 'driver', ?, ?), ('Joe', 'foreman', ?, ?)", [$now, $now, $now, $now]);
$hasan = (int) DriverService::findByName('Hasan')['id'];
$joe = (int) DriverService::findByName('Joe')['id'];
$j1 = mk_job(['job_number' => 'DL-1', 'status' => 'staged', 'driver_name' => 'HASAN']);
$j2 = mk_job(['job_number' => 'DL-2', 'status' => 'in_transit', 'driver_name' => 'Nobody Known']);
$j3 = mk_job(['job_number' => 'DL-3', 'status' => 'booked']);
Database::execute('UPDATE jobs SET driver_id = NULL');
$sql = (string) file_get_contents(BASE_PATH . '/database/migrations/032_job_driver_link.sql');
preg_match('/^UPDATE jobs SET driver_id.*$/m', $sql, $m);
Database::connect()->exec(rtrim($m[0], ';'));
$link = static fn (int $id): ?int => ($v = Database::fetchValue('SELECT driver_id FROM jobs WHERE id = ?', [$id])) === null ? null : (int) $v;
$name = static fn (int $id): ?string => Database::fetchValue('SELECT driver_name FROM jobs WHERE id = ?', [$id]);
check($link($j1) === $hasan && $name($j1) === 'HASAN', 'a job whose driver is in the list is linked to him (letter case ignored), the name is kept as typed');
check($link($j2) === null && $name($j2) === 'Nobody Known' && $link($j3) === null, 'a driver name not in the list, or no driver, leaves the link empty');

section('Driver link: it follows the job');
$j4 = mk_job(['job_number' => 'DL-4', 'status' => 'booked']);
call('POST', "/jobs/{$j4}/status", ['to' => 'staged', 'carrier_name' => 'KEN', 'driver_name' => 'joe']);
check($link($j4) === $joe, 'staging a job with a driver (a foreman here) links it');
$job = (new JobRepository())->find($j4);
call('GET', "/jobs/{$j4}/edit");
call('POST', "/jobs/{$j4}", job_input(['job_number' => 'DL-4', 'carrier_name' => 'KEN', 'driver_name' => 'Hasan', 'loaded_at' => (string) $job['updated_at']]));
check($link($j4) === $hasan, 'changing the driver on the edit form moves the link');
$job = (new JobRepository())->find($j4);
call('GET', "/jobs/{$j4}/edit");
call('POST', "/jobs/{$j4}", job_input(['job_number' => 'DL-4', 'carrier_name' => 'KEN', 'driver_name' => 'Brand New Driver', 'driver_phone' => '555-0100', 'loaded_at' => (string) $job['updated_at']]));
$bn = DriverService::findByName('Brand New Driver');
check($bn !== null && $link($j4) === (int) $bn['id'], 'a new driver typed on a job is saved in Drivers and the job is linked to him');

section('Driver link: Drivers page, renames, removals');
$j5 = mk_job(['job_number' => 'DL-5', 'status' => 'in_transit', 'driver_name' => 'Later Driver']);
call('GET', '/drivers/create');
call('POST', '/drivers', ['name' => 'Later Driver']);
$later = (int) DriverService::findByName('Later Driver')['id'];
check($link($j5) === $later, 'adding that driver to the list links his jobs');
call('GET', "/drivers/{$later}/edit");
call('POST', "/drivers/{$later}", ['name' => 'Later Driver Jr']);
check($link($j5) === $later && $name($j5) === 'Later Driver' && DriverService::jobCount('Later Driver Jr') === 1, 'renaming without renaming the jobs keeps the job linked and counted');
check(str_contains(call('GET', '/drivers')->body(), 'href="/jobs?driver_id=' . $later . '"'), 'the job count on the Drivers page links by the driver');
$list = call('GET', '/jobs', [], ['driver_id' => (string) $later])->body();
check(str_contains($list, 'DL-5') && !str_contains($list, 'DL-1') && str_contains($list, 'Driver: Later Driver Jr') && str_contains($list, 'name="driver_id"'), 'that list shows exactly his jobs and says which driver');
call('GET', "/drivers/{$later}/edit");
call('POST', "/drivers/{$later}/delete");
check($link($j5) === null && $name($j5) === 'Later Driver', 'removing a driver unlinks his jobs; they keep the name');

section('Driver link: checks');
Database::execute('UPDATE jobs SET driver_id = NULL WHERE id = ?', [$j1]);
$rows = array_column(DeployCheck::run(), null, 'label');
check(($rows['Jobs whose driver is in the list but not linked to them']['level'] ?? '') === 'warn' && ($rows['Job list with driver_id=1']['level'] ?? '') === 'ok', 'verify warns when a job is not linked to a driver in the list, and runs the driver filter');
check(DriverService::relinkJobs() >= 1 && $link($j1) === $hasan, 'relinking fills the missing link');
$rows = array_column(DeployCheck::run(), null, 'label');
check(($rows['Jobs whose driver is in the list but not linked to them']['level'] ?? '') === 'ok' && ($rows['Jobs linked to a driver that is not in the list']['level'] ?? '') === 'ok', 'after that both driver checks are ok');
