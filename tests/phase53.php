<?php

declare(strict_types=1);

/**
 * v1.36.0 (relationships, step 1: Carrier): jobs.carrier_id links a job to its carrier. The carrier name on the job is kept; the link is filled
 * from it, follows it when it changes, and is never needed for the old behaviour to work. Included by tests/run.php (after phase52.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Repositories\JobRepository;
use App\Services\CarrierService;
use App\Services\DeployCheck;

section('Carrier link: the migration fills it from the name');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p53-admin@example.com');
sign_in($admin);
$now = gmdate('Y-m-d H:i:s');
Database::execute("INSERT INTO carriers (name, created_at, updated_at) VALUES ('Acme Haulers', ?, ?), ('Other Co', ?, ?)", [$now, $now, $now, $now]);
$acme = (int) CarrierService::findByName('Acme Haulers')['id'];
$other = (int) CarrierService::findByName('Other Co')['id'];
$j1 = mk_job(['job_number' => 'CL-1', 'status' => 'staged', 'carrier_name' => 'acme haulers']);
$j2 = mk_job(['job_number' => 'CL-2', 'status' => 'in_transit', 'carrier_name' => 'Unknown Truck']);
$j3 = mk_job(['job_number' => 'CL-3', 'status' => 'booked']);
Database::execute('UPDATE jobs SET carrier_id = NULL');
$sql = (string) file_get_contents(BASE_PATH . '/database/migrations/031_job_carrier_link.sql');
preg_match('/^UPDATE jobs SET carrier_id.*$/m', $sql, $m);
Database::connect()->exec(rtrim($m[0], ';'));
$link = static fn (int $id): ?int => ($v = Database::fetchValue('SELECT carrier_id FROM jobs WHERE id = ?', [$id])) === null ? null : (int) $v;
$name = static fn (int $id): ?string => Database::fetchValue('SELECT carrier_name FROM jobs WHERE id = ?', [$id]);
check($link($j1) === $acme && $name($j1) === 'acme haulers', 'a job whose carrier is in the list is linked to it (letter case ignored), its name is kept as typed');
check($link($j2) === null && $name($j2) === 'Unknown Truck' && $link($j3) === null, 'a carrier name not in the list, or no carrier, leaves the link empty and the name as it is');

section('Carrier link: it follows the job');
set_carriers('');
Database::execute("INSERT INTO carriers (name, created_at, updated_at) VALUES ('KEN', ?, ?)", [$now, $now]);
$ken = (int) CarrierService::findByName('KEN')['id'];
$j4 = mk_job(['job_number' => 'CL-4', 'status' => 'booked']);
call('POST', "/jobs/{$j4}/status", ['to' => 'staged', 'carrier_name' => 'ken', 'driver_name' => 'Hasan']);
check($link($j4) === $ken && $name($j4) === 'KEN', 'moving a job to Stage with a carrier links it');
call('POST', "/jobs/{$j4}/status", ['to' => 'staged', 'carrier_name' => 'x']);
$job = (new JobRepository())->find($j4);
call('GET', "/jobs/{$j4}/edit");
call('POST', "/jobs/{$j4}", job_input(['job_number' => 'CL-4', 'carrier_name' => 'Acme Haulers', 'driver_name' => 'Dan Miller', 'loaded_at' => (string) $job['updated_at']]));
check($link($j4) === (int) CarrierService::findByName('Acme Haulers')['id'], 'changing the carrier on the edit form moves the link to the new carrier');
$job = (new JobRepository())->find($j4);
call('GET', "/jobs/{$j4}/edit");
call('POST', "/jobs/{$j4}", job_input(['job_number' => 'CL-4', 'carrier_name' => 'Brand New Carrier', 'driver_name' => 'Dan Miller', 'loaded_at' => (string) $job['updated_at']]));
$bn = CarrierService::findByName('Brand New Carrier');
check($bn !== null && $link($j4) === (int) $bn['id'], 'a new carrier typed on a job is added to the list and the job is linked to it');

section('Carrier link: Carriers page, renames, removals');
$j5 = mk_job(['job_number' => 'CL-5', 'status' => 'in_transit', 'carrier_name' => 'Later Co']);
check($link($j5) === null, 'a job with a carrier that is not in the list yet has no link');
call('GET', '/carriers/create');
call('POST', '/carriers', ['name' => 'Later Co']);
$later = (int) CarrierService::findByName('Later Co')['id'];
check($link($j5) === $later, 'adding that carrier to the list links its jobs');
call('GET', "/carriers/{$later}/edit");
call('POST', "/carriers/{$later}", ['name' => 'Later Company']);
check($link($j5) === $later && $name($j5) === 'Later Co' && CarrierService::jobCount('Later Company') === 1, 'renaming without renaming the jobs: the job keeps its old name AND its link, and still counts for the carrier');
$cp = call('GET', '/carriers')->body();
check(str_contains($cp, 'href="/jobs?carrier_id=' . $later . '"'), 'the job count on the Carriers page links by the carrier (not by a name that may match others)');
$list = call('GET', '/jobs', [], ['carrier_id' => (string) $later])->body();
check(str_contains($list, 'CL-5') && !str_contains($list, 'CL-1') && str_contains($list, 'Carrier: Later Company') && str_contains($list, 'name="carrier_id"'), 'that list shows exactly its jobs, says which carrier, and keeps the filter when other filters change');
check(!str_contains(call('GET', '/jobs', [], ['carrier_id' => (string) $ken])->body(), 'CL-1'), 'another carrier does not show it');
call('GET', "/carriers/{$later}/edit");
call('POST', "/carriers/{$later}/delete");
check($link($j5) === null && $name($j5) === 'Later Co', 'removing a carrier from the list unlinks its jobs; they keep the name');

section('Carrier link: import, legacy list, checks');
Database::execute("UPDATE settings SET setting_value = 'Imported Co' WHERE setting_key = 'carriers'");
\App\Services\SettingsService::flush();
$j6 = mk_job(['job_number' => 'CL-6', 'status' => 'in_transit', 'carrier_name' => 'IMPORTED CO']);
Database::execute('UPDATE jobs SET carrier_id = NULL WHERE id = ?', [$j6]);
\App\Services\CarrierList::all(); // the old Settings list is copied into the table and its jobs are linked
check($link($j6) === (int) CarrierService::findByName('Imported Co')['id'], 'a carrier copied from the old Settings list links the jobs that carry its name');
Database::execute('UPDATE jobs SET carrier_id = NULL WHERE id = ?', [$j1]);
$rows = array_column(DeployCheck::run(), null, 'label');
check(($rows['Jobs whose carrier is in the list but not linked to it']['level'] ?? '') === 'warn' && ($rows['Job list with carrier_id=1']['level'] ?? '') === 'ok', 'verify warns when a job is not linked to a carrier that is in the list, and runs the carrier filter');
check(CarrierService::relinkJobs() >= 1 && $link($j1) === (int) CarrierService::findByName('Acme Haulers')['id'], 'relinking fills the missing link');
$rows = array_column(DeployCheck::run(), null, 'label');
check(($rows['Jobs whose carrier is in the list but not linked to it']['level'] ?? '') === 'ok' && ($rows['Jobs linked to a carrier that is not in the list']['level'] ?? '') === 'ok', 'after that both carrier checks are ok');
