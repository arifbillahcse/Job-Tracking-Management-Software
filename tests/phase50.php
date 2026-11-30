<?php

declare(strict_types=1);

/**
 * v1.33.0 (Phase 4 of the client's sheets): a driver has a role (Driver, Foreman, Helper); a Foreman is kept in the Foremen list that trips
 * use, in both directions. Included by tests/run.php (after phase49.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Repositories\ForemanRepository;
use App\Services\DriverService;

section('Driver role: the page');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p50-admin@example.com');
sign_in($admin);
$form = call('GET', '/drivers/create')->body();
check(str_contains($form, 'name="role"') && str_contains($form, '<option value="foreman"') && str_contains($form, '<option value="helper"') && str_contains($form, 'selected>Driver<'), 'the form has a Role (Driver is the default, Foreman, Helper)');
call('GET', '/drivers/create');
call('POST', '/drivers', ['name' => 'Joe Smith', 'phone' => '555-0100', 'role' => 'driver']);
call('GET', '/drivers/create');
call('POST', '/drivers', ['name' => 'Hasan', 'phone' => '555-0111', 'role' => 'foreman']);
call('GET', '/drivers/create');
call('POST', '/drivers', ['name' => 'Helen', 'role' => 'helper']);
call('GET', '/drivers/create');
call('POST', '/drivers', ['name' => 'No Role']);
check(DriverService::findByName('joe smith')['role'] === 'driver' && DriverService::findByName('Hasan')['role'] === 'foreman' && DriverService::findByName('Helen')['role'] === 'helper' && DriverService::findByName('No Role')['role'] === 'driver', 'the role is saved (none given = Driver)');
call('GET', '/drivers/create');
call('POST', '/drivers', ['name' => 'Bad Role', 'role' => 'boss']);
check(DriverService::findByName('Bad Role') === null, 'an unknown role is refused');
$list = call('GET', '/drivers')->body();
check(str_contains($list, '>Role<') && str_contains($list, '>Foreman<') && str_contains($list, '>Helper<'), 'the list shows each role');
$only = call('GET', '/drivers', [], ['role' => 'foreman'])->body();
check(str_contains($only, 'Hasan') && !str_contains($only, 'Joe Smith') && !str_contains($only, 'Helen'), 'the list can be filtered by role');
check(count(DriverService::search('', 'helper')) === 1 && count(DriverService::search('has', 'foreman')) === 1 && count(DriverService::search('has', 'helper')) === 0, 'search and role work together');
check(in_array('Hasan', DriverService::choices(), true) && in_array('Helen', DriverService::choices(), true), 'every role is offered in the job\'s Driver name box');

section('Driver role: a Foreman is in the Foremen list');
$f = Database::fetchOne("SELECT * FROM foremen WHERE LOWER(name) = 'hasan'");
check($f !== null && (int) $f['active'] === 1 && $f['phone'] === '555-0111', 'a driver made a Foreman is a foreman too (active, with the phone)');
check(Database::fetchValue("SELECT COUNT(*) FROM foremen WHERE LOWER(name) IN ('joe smith', 'helen')") == 0, 'drivers and helpers are not foremen');
check(count(array_filter((new ForemanRepository())->options(), static fn (array $o): bool => $o['name'] === 'Hasan')) === 1, 'the trip and job pick-lists offer him');
$id = (int) DriverService::findByName('Hasan')['id'];
call('GET', "/drivers/{$id}/edit");
call('POST', "/drivers/{$id}", ['name' => 'Hasan', 'phone' => '555-0111', 'role' => 'helper', 'rename_jobs' => '1']);
check((int) Database::fetchValue("SELECT active FROM foremen WHERE id = ?", [(int) $f['id']]) === 0 && (int) Database::fetchValue('SELECT COUNT(*) FROM foremen') === 1, 'changing the role away from Foreman deactivates the foreman (not deleted)');
call('GET', "/drivers/{$id}/edit");
call('POST', "/drivers/{$id}", ['name' => 'Hasan', 'phone' => '555-0111', 'role' => 'foreman']);
check((int) Database::fetchValue("SELECT active FROM foremen WHERE id = ?", [(int) $f['id']]) === 1 && (int) Database::fetchValue('SELECT COUNT(*) FROM foremen') === 1, 'making him a Foreman again reactivates the same foreman (no duplicate)');
call('GET', "/drivers/{$id}/edit");
call('POST', "/drivers/{$id}", ['name' => 'Hasan Ali', 'phone' => '555-0111', 'role' => 'foreman', 'rename_jobs' => '1']);
check(Database::fetchValue('SELECT name FROM foremen WHERE id = ?', [(int) $f['id']]) === 'Hasan Ali' && (int) Database::fetchValue('SELECT COUNT(*) FROM foremen') === 1, 'renaming a Foreman driver renames the foreman (his trips follow)');

section('Driver role: the other way round');
call('GET', '/foremen/create');
call('POST', '/foremen', ['name' => 'Fred Foreman', 'phone' => '555-0222']);
$d = DriverService::findByName('Fred Foreman');
check($d !== null && $d['role'] === 'foreman' && $d['phone'] === '555-0222', 'a foreman added on the Foremen page is also a driver with the role Foreman');
$fid = (int) Database::fetchValue("SELECT id FROM foremen WHERE name = 'Fred Foreman'");
call('GET', "/foremen/{$fid}/edit");
call('POST', "/foremen/{$fid}", ['name' => 'Fred F', 'phone' => '555-0222']);
check(DriverService::findByName('Fred F') !== null && DriverService::findByName('Fred Foreman') === null && (int) Database::fetchValue("SELECT COUNT(*) FROM drivers WHERE role = 'foreman' AND LOWER(name) LIKE 'fred%'") === 1, 'renaming a foreman renames the driver (not a second one)');
call('GET', '/drivers/create');
call('POST', '/drivers', ['name' => 'Was Helper', 'role' => 'helper']);
call('GET', '/foremen/create');
call('POST', '/foremen', ['name' => 'Was Helper']);
check(DriverService::findByName('Was Helper')['role'] === 'foreman', 'a helper added as a foreman becomes a Foreman');

section('Driver role: existing foremen are copied into Drivers');
fresh_db();
fresh_session();
$admin = make_user('Admin', 'p50b-admin@example.com');
sign_in($admin);
$now = gmdate('Y-m-d H:i:s');
Database::execute('INSERT INTO foremen (name, phone, active, created_at, updated_at) VALUES (?, ?, 1, ?, ?), (?, NULL, 0, ?, ?)', ['Joseph', '555-0300', $now, $now, 'Old Foreman', $now, $now]);
Database::execute("INSERT INTO drivers (name, phone, role, created_at, updated_at) VALUES ('JOSEPH', NULL, 'driver', ?, ?), ('Plain', NULL, 'driver', ?, ?)", [$now, $now, $now, $now]);
foreach (array_slice(array_filter(array_map('trim', explode(";\n", (string) file_get_contents(BASE_PATH . '/database/migrations/029_driver_role.sql')))), 0) as $sql) {
    if (preg_match('/^(INSERT|UPDATE)/', ltrim(preg_replace('/^--.*$/m', '', $sql) ?? ''))) {
        Database::connect()->exec(trim(preg_replace('/^--.*$/m', '', $sql) ?? ''));
    }
}
check(DriverService::findByName('Joseph')['role'] === 'foreman' && DriverService::findByName('Old Foreman')['role'] === 'foreman' && DriverService::findByName('Plain')['role'] === 'driver' && (int) Database::fetchValue("SELECT COUNT(*) FROM drivers WHERE LOWER(name) = 'joseph'") === 1, 'the migration makes an existing foreman a driver with the role Foreman (an existing same-name driver gets the role, no second record)');
