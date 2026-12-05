<?php

declare(strict_types=1);

/**
 * v1.30.0 (Phase 1 of the client's sheets): the Carriers page and table (name, address, phone, US DOT, MC), which is also the list the Carrier
 * box offers; the old Settings list is copied into it once. Included by tests/run.php (after phase46.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\CarrierList;
use App\Services\CarrierService;
use App\Services\SettingsService;

section('Carriers page: add, search, change, remove');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p47-admin@example.com');
sign_in($admin);
$page = call('GET', '/carriers')->body();
check(str_contains($page, 'No carriers yet') && str_contains(call('GET', '/dashboard')->body(), 'href="/carriers"'), 'the Carriers page is empty at first and has a menu item');
$new = ['name' => 'Acme Haulers', 'address' => '1 Main St, Aurora CO', 'phone' => '(555) 010-0100', 'dot_number' => '2521000', 'mc_number' => 'MC-1'];
check(str_contains(call('GET', '/carriers/create')->body(), 'name="dot_number"') && str_contains(call('GET', '/carriers/create')->body(), 'name="mc_number"'), 'the form has name, address, phone, US DOT and MC');
call('GET', '/carriers/create');
$r = call('POST', '/carriers', $new);
$row = CarrierService::findByName('acme haulers');
check($r->status() === 302 && $row !== null && $row['phone'] === '(555) 010-0100' && $row['dot_number'] === '2521000' && $row['mc_number'] === 'MC-1' && $row['address'] === '1 Main St, Aurora CO', 'a carrier is saved with its details');
check(CarrierList::all() === ['Acme Haulers'] && CarrierList::required() === true, 'it is on the list the Carrier box offers');
$list = call('GET', '/carriers')->body();
check(str_contains($list, 'Acme Haulers') && str_contains($list, '2521000') && str_contains($list, 'MC-1') && str_contains($list, '1 Main St'), 'the page shows the details');
check((int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'carrier_created'") === 1, 'adding is audited');

$count = static fn (): int => (int) Database::fetchValue('SELECT COUNT(*) FROM carriers');
foreach ([[['name' => 'ACME HAULERS'], 'the same name in other letter case'], [['name' => 'Bad<Name>'], 'a name with < or >'], [['name' => ''], 'no name'], [['name' => 'X', 'phone' => 'call me'], 'a bad phone'], [['name' => 'Y', 'dot_number' => '<1>'], 'a bad DOT'], [['name' => str_repeat('n', 101)], 'a name over 100 characters']] as [$input, $label]) {
    call('GET', '/carriers/create');
    call('POST', '/carriers', $input);
    check($count() === 1, 'refused: ' . $label);
}
call('GET', '/carriers/create');
call('POST', '/carriers', ['name' => 'Zed Trucking', 'phone' => '555-0222', 'dot_number' => '999']);
check(count(CarrierService::search('')) === 2 && count(CarrierService::search('2521000')) === 1 && count(CarrierService::search('555-0222')) === 1 && count(CarrierService::search('zed')) === 1 && count(CarrierService::search('aurora')) === 1, 'search finds a name, a phone, a DOT and an address');
check(CarrierService::search('%') === [] && CarrierService::search('_') === [], 'a % or _ is not a wildcard');

section('Carriers page: rename, remove, jobs');
$j1 = mk_job(['job_number' => 'CA-1', 'status' => 'staged', 'carrier_name' => 'Acme Haulers']);
$j2 = mk_job(['job_number' => 'CA-2', 'status' => 'in_transit', 'carrier_name' => 'acme haulers']);
$j3 = mk_job(['job_number' => 'CA-3', 'status' => 'staged', 'carrier_name' => 'Ghost Co']);
check(CarrierService::jobCount('Acme Haulers') === 2 && str_contains(preg_replace('/\s+/', ' ', strip_tags(call('GET', '/carriers')->body())) ?? '', 'Acme Haulers'), 'the page counts the jobs of a carrier (letter case ignored)');
$unl = call('GET', '/carriers')->body();
check(str_contains($unl, 'Ghost Co') && str_contains($unl, 'href="/carriers/create?name=Ghost+Co"'), 'a carrier name on a job that is not in the list is offered with an "Add to the list" link');
check(str_contains(call('GET', '/carriers/create', [], ['name' => 'Ghost Co'])->body(), 'value="Ghost Co"'), 'the link fills the name');
$id = (int) $row['id'];
check(str_contains(call('GET', "/carriers/{$id}/edit")->body(), 'as Carrier: 2 jobs'), 'the edit page says how many jobs it has');
call('GET', "/carriers/{$id}/edit");
call('POST', "/carriers/{$id}", ['name' => 'Acme Haulers LLC', 'rename_jobs' => '1'] + $new);
$jobs = Database::fetchAll('SELECT carrier_name FROM jobs WHERE id IN (' . $j1 . ',' . $j2 . ') ORDER BY id');
check(CarrierList::find('acme haulers llc') === 'Acme Haulers LLC' && CarrierList::find('Acme Haulers') === null && $jobs[0]['carrier_name'] === 'Acme Haulers LLC' && $jobs[1]['carrier_name'] === 'Acme Haulers LLC', 'renaming with the box ticked changes the carrier on its jobs too');
call('GET', "/carriers/{$id}/edit");
call('POST', "/carriers/{$id}", ['name' => 'Acme Haulers', 'phone' => '555-7777'] + $new);
check(Database::fetchValue('SELECT carrier_name FROM jobs WHERE id = ?', [$j1]) === 'Acme Haulers LLC' && CarrierService::find($id)['name'] === 'Acme Haulers' && CarrierService::find($id)['phone'] === '555-7777', 'renaming with the box not ticked leaves the jobs');
check((int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'carrier_updated'") === 2, 'changes are audited');
call('GET', "/carriers/{$id}/edit");
call('POST', "/carriers/{$id}", ['name' => 'Zed Trucking'] + $new);
check(CarrierService::find($id)['name'] === 'Acme Haulers', 'a name taken by another carrier is refused on rename');
call('GET', "/carriers/{$id}/edit");
call('POST', "/carriers/{$id}/delete");
check(CarrierService::find($id) === null && CarrierList::all() === ['Zed Trucking'] && Database::fetchValue('SELECT carrier_name FROM jobs WHERE id = ?', [$j1]) === 'Acme Haulers LLC', 'removing a carrier takes it off the list and leaves the jobs as they are');
check(call('GET', '/carriers/999999/edit')->status() === 404 && call('POST', '/carriers/999999/delete')->status() === 404, 'an unknown carrier is a 404');

section('Carrier list: the old Settings list is copied once');
fresh_db();
fresh_session();
$admin = make_user('Admin', 'p47b-admin@example.com');
sign_in($admin);
Database::execute("UPDATE settings SET setting_value = ? WHERE setting_key = 'carriers'", ["KEN,\nDINOCA\nken\nBad<One>\n  Big   Haulers ;"]);
SettingsService::flush();
check(CarrierList::all() === ['KEN', 'DINOCA', 'Big Haulers'], 'the old list is copied: a comma at a line end and a repeat go, a bad name is skipped, spaces are tidied');
check((string) SettingsService::get('carriers', 'x') === '' && $count() === 3, 'the old setting is emptied, so it happens once');
check(CarrierList::all() === ['KEN', 'DINOCA', 'Big Haulers'], 'reading again changes nothing');
Database::execute("UPDATE settings SET setting_value = ? WHERE setting_key = 'carriers'", ["KEN\nNew One"]);
SettingsService::flush();
check(CarrierList::all() === ['KEN', 'DINOCA', 'Big Haulers', 'New One'], 'a posted old-style list is merged, not duplicated');
Database::execute("UPDATE settings SET setting_value = ? WHERE setting_key = 'carriers'", ["Later One"]);
SettingsService::flush();
$post = array_diff_key(SettingsService::editable(), ['carriers' => 1]);
call('GET', '/settings');
call('POST', '/settings', $post);
check(CarrierList::find('later one') === 'Later One', 'saving Settings (the form no longer has a carrier box) does not lose a list that was not copied yet');

section('Carriers: who may');
$staff = make_user('Staff', 'p47-staff@example.com');
sign_in($staff);
check(call('GET', '/carriers')->status() === 403 && call('GET', '/carriers/create')->status() === 403 && call('POST', '/carriers', ['name' => 'Nope'])->status() === 403 && CarrierService::findByName('Nope') === null, 'Staff cannot see or add carriers');
check(has_perm('Manager', 'carriers.manage') && !has_perm('Staff', 'carriers.manage'), 'Managers hold carriers.manage by default, Staff do not');
