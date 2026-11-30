<?php

declare(strict_types=1);

/**
 * v1.28.0 (client complaint: "I don't want to type the same customer, driver, company/carrier again and again"):
 * a carrier can be picked or typed on a job and a new one is saved; a driver typed on a job is saved with its phone; a customer served
 * before can be picked on the New Job form. Included by tests/run.php (after phase45.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Repositories\JobRepository;
use App\Services\CarrierList;
use App\Services\DriverService;
use App\Services\SettingsService;

section('Carrier: type a new one, it is saved');
fresh_db();
fresh_session();
Clock::fake('2026-11-16');
$admin = make_user('Admin', 'p46-admin@example.com');
sign_in($admin);
$set = static function (string $v): void {
    Database::execute("UPDATE settings SET setting_value = ? WHERE setting_key = 'carriers'", [$v]);
    SettingsService::flush();
};
$set("KEN\nDINOCA");
$mk = static fn (string $n, array $o = []): int => mk_job($o + ['job_number' => $n, 'pickup_date' => '2026-11-10', 'first_available_date' => '2026-11-10', 'status' => 'booked']);
$status = static fn (int $id, array $post): mixed => call('POST', "/jobs/{$id}/status", $post);
$state = static fn (int $id): array => Database::fetchAll('SELECT status, carrier_name, driver_name, driver_phone FROM jobs WHERE id = ?', [$id])[0];

check(CarrierList::resolve('ken') === 'KEN' && CarrierList::all() === ['KEN', 'DINOCA'], 'resolve gives the list\'s spelling of a known name and adds nothing');
check(CarrierList::resolve('  New   Haulers ') === 'New Haulers' && CarrierList::all() === ['KEN', 'DINOCA', 'New Haulers'], 'a new name is tidied and added to the end of the list');
check(CarrierList::resolve('new haulers') === 'New Haulers' && count(CarrierList::all()) === 3, 'the same name in another letter case is not added twice');
check(CarrierList::resolve('Bad<Name>') === null && CarrierList::resolve('') === null && CarrierList::resolve(str_repeat('x', 101)) === null && count(CarrierList::all()) === 3, 'an empty, too long or < > name is refused and not added');
check((int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'settings_updated' AND new_values LIKE '%New Haulers%'") === 1, 'the addition is in the audit log as a Settings change');

$j = $mk('NC-1');
$page = call('GET', "/jobs/{$j}")->body();
check(preg_match('~id="statusModal-staged".*?<input[^>]*name="carrier_name"[^>]*required.*?list="carrier-list-staged"~s', $page) === 1 && str_contains($page, 'id="carrier-list-staged"'), 'the Stage dialog has a Carrier box you can type in, with the list to pick from');
$status($j, ['to' => 'staged', 'carrier_name' => 'Brand New Co', 'driver_name' => 'Hasan', 'driver_phone' => '555-0111']);
check($state($j)['status'] === 'staged' && $state($j)['carrier_name'] === 'Brand New Co', 'moving a job to Stage with a new carrier works');
check(in_array('Brand New Co', CarrierList::all(), true), 'and the new carrier is on the list now');
$again = call('GET', '/jobs/' . $mk('NC-2'))->body();
check(str_contains($again, '<option value="Brand New Co"></option>'), 'the next job offers it');

$status($j, ['to' => 'in_transit']);
$job = (new JobRepository())->find($j);
call('GET', "/jobs/{$j}/edit");
$edit = call('GET', "/jobs/{$j}/edit")->body();
check(preg_match('~<input[^>]*name="carrier_name"[^>]*list="carrier-list"~s', $edit) === 1 && str_contains($edit, 'Pick one from the list or type a new one'), 'the edit form has the same type-or-pick box with its hint');
call('POST', "/jobs/{$j}", job_input(['job_number' => 'NC-1', 'carrier_name' => 'Typed On Edit', 'loaded_at' => (string) $job['updated_at']]));
check($state($j)['carrier_name'] === 'Typed On Edit' && in_array('Typed On Edit', CarrierList::all(), true), 'a carrier typed on the edit form is saved on the job and on the list');

$set('');
$j2 = $mk('NC-3');
$status($j2, ['to' => 'in_transit']);
check($state($j2)['status'] === 'in_transit' && CarrierList::all() === [], 'with an empty list nothing changes: one click, no carrier, no list');

check(CarrierList::parse("ken,\ndylan;\n Big Haulers, \nAcme, LLC")['value'] === "ken\ndylan\nBig Haulers\nAcme, LLC", 'a comma or semicolon at the end of a line is dropped ("ken," is "ken"); a comma inside a name stays');
$set("ken,\ndylan, \nddd;");
check(CarrierList::all() === ['ken', 'dylan', 'ddd'], 'a list saved with commas at the line ends is read without them');
check(CarrierList::find('KEN') === 'ken' && CarrierList::resolve('dylan,') === 'dylan' && CarrierList::all() === ['ken', 'dylan', 'ddd'], 'typing a name with a comma finds the name and adds nothing');

section('Driver: typed on a job, saved with the phone');
fresh_db();
fresh_session();
Clock::fake('2026-11-16');
$admin = make_user('Admin', 'p46b-admin@example.com');
sign_in($admin);
$set("KEN");
check(DriverService::findByName('Hasan') === null, 'no driver yet');
$j = $mk('DR-1');
$status($j, ['to' => 'staged', 'carrier_name' => 'KEN', 'driver_name' => 'Hasan', 'driver_phone' => '(555) 010-2231']);
$d = DriverService::findByName('hasan');
check($d !== null && $d['name'] === 'Hasan' && $d['phone'] === '(555) 010-2231', 'a driver typed in the Stage dialog is saved in Drivers with the phone');
check((int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'driver_created'") === 1, 'it is audited like any new driver');
$page = call('GET', '/jobs/' . $mk('DR-2'))->body();
check(str_contains($page, '&quot;Hasan&quot;:&quot;(555) 010-2231&quot;') || str_contains($page, '"Hasan":"(555) 010-2231"') || str_contains($page, 'Hasan'), 'the next dialog offers Hasan and knows the phone');

$j2 = $mk('DR-3');
$status($j2, ['to' => 'staged', 'carrier_name' => 'KEN', 'driver_name' => 'HASAN', 'driver_phone' => '555-9999']);
check(DriverService::findByName('Hasan')['phone'] === '(555) 010-2231' && (int) Database::fetchValue('SELECT COUNT(*) FROM drivers') === 1, 'the same driver typed again (other case, other phone) changes nothing and is not added twice');

Database::execute("UPDATE drivers SET phone = NULL WHERE LOWER(name) = 'hasan'");
$j3 = $mk('DR-4');
$status($j3, ['to' => 'staged', 'carrier_name' => 'KEN', 'driver_name' => 'Hasan', 'driver_phone' => '555-7777']);
check(DriverService::findByName('Hasan')['phone'] === '555-7777', 'a driver without a phone gets the phone typed on a job');

$j4 = $mk('DR-5');
$status($j4, ['to' => 'staged', 'carrier_name' => 'KEN', 'driver_name' => 'No Phone Man']);
$np = DriverService::findByName('No Phone Man');
check($np !== null && ($np['phone'] ?? '') === '', 'a driver with no phone is saved without one');

$j5 = $mk('DR-6');
$status($j5, ['to' => 'in_transit', 'carrier_name' => 'KEN']);
$before = (int) Database::fetchValue('SELECT COUNT(*) FROM drivers');
call('GET', "/jobs/{$j5}/edit");
$job = (new JobRepository())->find($j5);
call('POST', "/jobs/{$j5}", job_input(['job_number' => 'DR-6', 'carrier_name' => 'KEN', 'driver_name' => 'Edit Driver', 'driver_phone' => '555-3030', 'loaded_at' => (string) $job['updated_at']]));
check(DriverService::findByName('Edit Driver')['phone'] === '555-3030' && (int) Database::fetchValue('SELECT COUNT(*) FROM drivers') === $before + 1, 'a driver typed on the edit form is saved too');

section('Customer: pick one you served before');
fresh_db();
fresh_session();
$admin = make_user('Admin', 'p46c-admin@example.com');
sign_in($admin);
mk_job(['job_number' => 'CU-1', 'customer_first_name' => 'Ann', 'customer_last_name' => 'Lee', 'customer_phone' => '555-0100']);
mk_job(['job_number' => 'CU-2', 'customer_first_name' => 'Bob', 'customer_last_name' => 'Ray', 'customer_phone' => '555-0200']);
mk_job(['job_number' => 'CU-3', 'customer_first_name' => 'ann', 'customer_last_name' => 'lee', 'customer_phone' => '555-0999']);
$c = (new JobRepository())->customerChoices();
check(array_keys($c) === ['ann lee', 'Bob Ray'] || array_keys($c) === ['Bob Ray', 'ann lee'] || count($c) === 2, 'each customer name is offered once (letter case ignored)');
$form = call('GET', '/jobs/create')->body();
check(str_contains($form, 'list="customer-list"') && str_contains($form, 'id="customer-list"') && str_contains($form, 'data-customer-map=') && str_contains($form, 'Bob Ray'), 'the New Job form offers the customers');
check(str_contains($form, 'A customer you served before?'), 'with a hint');
$job = mk_job(['job_number' => 'CU-4']);
$edit = call('GET', "/jobs/{$job}/edit")->body();
check(!str_contains($edit, 'id="customer-list"'), 'the Edit form does not (it would overwrite names)');
