<?php

declare(strict_types=1);

/**
 * v1.38.0 (relationships, step 3: Broker): jobs.broker_id links a job to its broker company (Companies list). The broker name on the job is kept;
 * the link is filled from it and follows it. Included by tests/run.php (after phase54.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Repositories\JobRepository;
use App\Services\CompanyService;
use App\Services\DeployCheck;

section('Broker link: the migration fills it from the name');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p55-admin@example.com');
sign_in($admin);
$now = gmdate('Y-m-d H:i:s');
Database::execute("INSERT INTO carriers (name, created_at, updated_at) VALUES ('Prime Moving', ?, ?), ('Next Level', ?, ?)", [$now, $now, $now, $now]);
$prime = (int) CompanyService::findByName('Prime Moving')['id'];
$next = (int) CompanyService::findByName('Next Level')['id'];
$j1 = mk_job(['job_number' => 'BL-1', 'broker' => 'PRIME MOVING']);
$j2 = mk_job(['job_number' => 'BL-2', 'broker' => 'Some Broker']);
$j3 = mk_job(['job_number' => 'BL-3']);
Database::execute('UPDATE jobs SET broker_id = NULL');
$sql = (string) file_get_contents(BASE_PATH . '/database/migrations/035_merge_companies_into_carriers.sql'); // since v1.43.0 the list is the carriers table
preg_match('/^UPDATE jobs SET broker_id.*$/m', $sql, $m);
Database::connect()->exec(rtrim($m[0], ';'));
$link = static fn (int $id): ?int => ($v = Database::fetchValue('SELECT broker_id FROM jobs WHERE id = ?', [$id])) === null ? null : (int) $v;
$name = static fn (int $id): ?string => Database::fetchValue('SELECT broker FROM jobs WHERE id = ?', [$id]);
check($link($j1) === $prime && $name($j1) === 'PRIME MOVING', 'a job whose broker is in Companies is linked to it (letter case ignored), the name is kept as typed');
check($link($j2) === null && $name($j2) === 'Some Broker' && $link($j3) === null, 'a broker not in Companies, or no broker, leaves the link empty');

section('Broker link: it follows the job');
call('GET', '/jobs/create');
call('POST', '/jobs', job_input(['job_number' => 'BL-4', 'broker' => 'next level']));
$j4 = (int) Database::fetchValue("SELECT id FROM jobs WHERE job_number = 'BL-4'");
check($j4 > 0 && $link($j4) === $next, 'a new job with a broker in Companies is linked to it');
$job = (new JobRepository())->find($j4);
call('GET', "/jobs/{$j4}/edit");
call('POST', "/jobs/{$j4}", job_input(['job_number' => 'BL-4', 'broker' => 'Prime Moving', 'loaded_at' => (string) $job['updated_at']]));
check($link($j4) === $prime, 'changing the broker on the edit form moves the link');
$job = (new JobRepository())->find($j4);
call('GET', "/jobs/{$j4}/edit");
call('POST', "/jobs/{$j4}", job_input(['job_number' => 'BL-4', 'broker' => 'Not In List', 'loaded_at' => (string) $job['updated_at']]));
check($link($j4) === null && $name($j4) === 'Not In List', 'a broker not in Companies empties the link and keeps the name');

section('Broker link: Companies page, renames, removals');
call('GET', '/carriers/create');
call('POST', '/carriers', ['name' => 'Some Broker']);
$sb = (int) CompanyService::findByName('Some Broker')['id'];
check($link($j2) === $sb, 'adding that company links its jobs');
call('GET', "/carriers/{$sb}/edit");
call('POST', "/carriers/{$sb}", ['name' => 'Some Broker LLC']);
check($link($j2) === $sb && $name($j2) === 'Some Broker' && CompanyService::jobCount('Some Broker LLC') === 1, 'renaming without renaming the jobs keeps the job linked and counted');
check(str_contains(call('GET', '/carriers')->body(), 'href="/invoices?company=Some+Broker+LLC"'), 'the Carriers / Companies page lists it with its invoices');
$list = call('GET', '/jobs', [], ['broker_id' => (string) $sb])->body();
check(str_contains($list, 'BL-2') && !str_contains($list, 'BL-1') && str_contains($list, 'Broker: Some Broker LLC') && str_contains($list, 'name="broker_id"'), 'that list shows exactly its jobs and says which broker');
call('GET', "/carriers/{$sb}/edit");
call('POST', "/carriers/{$sb}/delete");
check($link($j2) === null && $name($j2) === 'Some Broker', 'removing a company unlinks its jobs; they keep the name');

section('Broker link: checks');
Database::execute('UPDATE jobs SET broker_id = NULL WHERE id = ?', [$j1]);
$rows = array_column(DeployCheck::run(), null, 'label');
check(($rows['Jobs whose broker company is in the list but not linked to it']['level'] ?? '') === 'warn' && ($rows['Job list with broker_id=1']['level'] ?? '') === 'ok', 'verify warns when a job is not linked to a company in the list, and runs the broker filter');
check(CompanyService::relinkJobs() >= 1 && $link($j1) === $prime, 'relinking fills the missing link');
$rows = array_column(DeployCheck::run(), null, 'label');
check(($rows['Jobs whose broker company is in the list but not linked to it']['level'] ?? '') === 'ok' && ($rows['Jobs linked to a broker company that is not in the list']['level'] ?? '') === 'ok', 'after that both broker checks are ok');
