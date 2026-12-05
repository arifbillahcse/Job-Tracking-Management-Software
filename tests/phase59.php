<?php

declare(strict_types=1);

/**
 * v1.43.0: companies and carriers are one list (client: "company and carrier is same"). Migration 035 copies the companies into the carriers
 * list, fills empty details, re-points the links and gives roles that managed companies the carriers permission; the companies table stays.
 * Included by tests/run.php (after phase58.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\CarrierService;
use App\Services\CompanyService;

section('One list: the migration merges companies into carriers');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p59-admin@example.com');
sign_in($admin);
set_carriers('');
$now = gmdate('Y-m-d H:i:s');
Database::execute("INSERT INTO carriers (name, address, created_at, updated_at) VALUES ('KEN Moving', '1 Carrier Rd', ?, ?)", [$now, $now]);
Database::execute("INSERT INTO companies (name, address, city, phone, dot_number, mc_number, created_at, updated_at) VALUES ('ken moving', '9 Company St', 'Atlanta', '555-0100', 'DOT-1', 'MC-1', ?, ?), ('Prime Co', '2 Main St', 'Austin', '555-0200', 'DOT-2', 'MC-2', ?, ?)", [$now, $now, $now, $now]);
$j1 = mk_job(['job_number' => 'M-1', 'status' => 'staged', 'carrier_name' => 'prime co', 'broker' => 'KEN MOVING']);
$j2 = mk_job(['job_number' => 'M-2', 'broker' => 'Prime Co']);
Database::execute('UPDATE jobs SET broker_id = 999, carrier_id = NULL'); // broker_id pointing at an old company row
make_role('CompanyKeeper', ['dashboard.view', 'jobs.view', 'companies.manage']);
$sql = (string) file_get_contents(BASE_PATH . '/database/migrations/035_merge_companies_into_carriers.sql');
preg_match_all('/^(UPDATE|INSERT) .*$/m', $sql, $m);
foreach ($m[0] as $statement) {
    Database::connect()->exec(rtrim($statement, ';'));
}
$ken = CarrierService::findByName('KEN Moving');
$prime = CarrierService::findByName('prime co');
check((int) Database::fetchValue('SELECT COUNT(*) FROM carriers') === 2 && $prime !== null && $prime['city'] === 'Austin' && $prime['dot_number'] === 'DOT-2', 'a company that is not a carrier is copied in with all its details');
check($ken['address'] === '1 Carrier Rd' && $ken['phone'] === '555-0100' && $ken['city'] === 'Atlanta' && $ken['mc_number'] === 'MC-1', 'the same name (any case) stays one entry: its own details are kept, empty ones are filled from the company');
check((int) Database::fetchValue('SELECT COUNT(*) FROM companies') === 2, 'the old companies table is left as it was');
$job = static fn (int $id): array => Database::fetchOne('SELECT carrier_id, broker_id FROM jobs WHERE id = ?', [$id]);
check((int) $job($j1)['broker_id'] === (int) $ken['id'] && (int) $job($j1)['carrier_id'] === (int) $prime['id'] && (int) $job($j2)['broker_id'] === (int) $prime['id'], 'job links now point at the one list (as broker and as carrier)');
$keeper = (int) Database::fetchValue("SELECT id FROM roles WHERE name = 'CompanyKeeper'");
check((int) Database::fetchValue("SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? AND p.name = 'carriers.manage'", [$keeper]) === 1, 'a role that managed companies can now manage the one list');

section('One list: the pages');
$menu = call('GET', '/dashboard')->body();
check(str_contains($menu, 'Carriers / Companies') && !str_contains($menu, 'href="/companies"'), 'the menu has one Carriers / Companies item and no Companies item');
check(str_contains((string) call('GET', '/companies')->getHeader('Location'), '/carriers'), 'the old Companies address opens the one list');
$page = call('GET', '/carriers')->body();
check(str_contains($page, 'Prime Co') && str_contains($page, 'Austin') && str_contains($page, 'href="/invoices?company=Prime+Co"'), 'the list shows the city and an Invoices button');
check(CompanyService::snapshot('Prime Co') !== null && str_contains((string) CompanyService::snapshot('Prime Co'), 'DOT-2'), 'a company invoice takes its details from the one list');
call('GET', "/carriers/{$prime['id']}/edit");
call('POST', "/carriers/{$prime['id']}", ['name' => 'Prime Company', 'city' => 'Dallas', 'rename_jobs' => '1']);
check(Database::fetchValue('SELECT carrier_name FROM jobs WHERE id = ?', [$j1]) === 'Prime Company' && Database::fetchValue('SELECT broker FROM jobs WHERE id = ?', [$j2]) === 'Prime Company' && CarrierService::find((int) $prime['id'])['city'] === 'Dallas', 'renaming with the box ticked renames it as carrier and as company on the jobs');

section('One list: invoices of a carrier / company');
$k = mk_job(['job_number' => 'M-3', 'status' => 'in_transit', 'carrier_name' => 'KEN Moving', 'driver_name' => 'Dan', 'broker' => 'Other Broker', 'cf' => '10', 'carrier_rate' => '2.00', 'balance' => '50.00', 'loaded_date' => '2026-11-05']);
call('GET', '/invoices');
call('POST', '/invoices', ['carrier' => 'KEN Moving']);
$list = call('GET', '/invoices', [], ['company' => 'ken moving'])->body();
check(str_contains($list, '>DI-1</a>'), 'its Invoices button also finds the driver invoices where it is the carrier');
