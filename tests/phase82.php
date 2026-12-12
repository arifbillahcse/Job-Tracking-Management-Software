<?php

declare(strict_types=1);

/**
 * v1.69.0 (client: "replace the field Miles with Reference; we don't need miles"): a free-text Reference replaces Miles everywhere,
 * and migration 043 copies every Miles value already typed into Reference (the old column is kept, unused).
 * Included by tests/run.php (after phase81.php).
 */

use App\Core\Database;
use App\Database\Migrator;
use App\Services\Import\JobFields;

section('Migration 043: every Miles value becomes the Reference');
$dir = sys_get_temp_dir() . '/jt-mig43-' . bin2hex(random_bytes(4));
mkdir($dir);
foreach (glob(BASE_PATH . '/database/migrations/0*.sql') as $f) {
    if (basename($f) < '043') {
        copy($f, $dir . '/' . basename($f));
    }
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
Database::setConnection($pdo);
(new Migrator($dir))->migrate();
$ins = $pdo->prepare("INSERT INTO jobs (job_number, customer_first_name, customer_last_name, first_available_date, from_location, to_location, status, miles, created_at, updated_at) VALUES (?, 'A', 'B', '2026-01-01', 'X', 'Y', 'booked', ?, '2026-01-01 00:00:00', '2026-01-01 00:00:00')");
foreach ([['M-1', '593'], ['M-2', '593.00'], ['M-3', '12.5'], ['M-4', '12.50'], ['M-5', '0.75'], ['M-6', '100'], ['M-7', null], ['M-8', '99999.99'], ['M-9', '0']] as [$n, $m]) {
    $ins->execute([$n, $m]);
}
copy(BASE_PATH . '/database/migrations/043_job_reference_replaces_miles.sql', $dir . '/043_job_reference_replaces_miles.sql');
check((new Migrator($dir))->migrate() === ['043_job_reference_replaces_miles.sql'], 'only migration 043 runs on an existing database');
$ref = array_column($pdo->query('SELECT job_number, reference FROM jobs ORDER BY job_number')->fetchAll(), 'reference', 'job_number');
check($ref === ['M-1' => '593', 'M-2' => '593', 'M-3' => '12.5', 'M-4' => '12.5', 'M-5' => '0.75', 'M-6' => '100', 'M-7' => null, 'M-8' => '99999.99', 'M-9' => '0'], 'each Miles value is copied as typed (593.00 -> 593, 12.50 -> 12.5); a job without miles has no reference: ' . json_encode($ref));
$missing = (int) $pdo->query('SELECT COUNT(*) FROM jobs WHERE miles IS NOT NULL AND (reference IS NULL OR reference = \'\')')->fetchColumn();
check($missing === 0, 'no job with Miles is left without a Reference');
check((int) $pdo->query('SELECT COUNT(*) FROM jobs WHERE miles IS NOT NULL')->fetchColumn() === 8, 'the old miles values are kept (nothing deleted)');
check((new Migrator($dir))->migrate() === [], 'running it again does nothing');
Database::setConnection(null);
array_map('unlink', glob($dir . '/*'));
rmdir($dir);

section('Reference replaces Miles in the app');
fresh_db();
fresh_session();
sign_in(make_user('Admin', 'p82-admin@example.com'));
$form = call('GET', '/jobs/create')->body();
check(str_contains($form, 'name="reference"') && !str_contains($form, 'name="miles"') && !preg_match('/>\s*Miles\s*</', $form), 'the job form has Reference and no Miles');
call('POST', '/jobs', job_input(['job_number' => 'RF-1', 'reference' => 'BOL 7781-A']));
$id = (int) Database::fetchValue("SELECT id FROM jobs WHERE job_number = 'RF-1'");
check(Database::fetchValue('SELECT reference FROM jobs WHERE id = ?', [$id]) === 'BOL 7781-A', 'letters, digits and spaces are saved');
$page = plain(call('GET', '/jobs/' . $id)->body());
check(str_contains($page, 'Reference BOL 7781-A') && !preg_match('/\bMiles\b/', $page), 'the job page shows Reference and no Miles');
check(numbers('all', criteria(['q' => '7781-A'])) === ['RF-1'], 'the search box finds a job by its reference');
check(str_contains(call('GET', '/jobs')->body(), 'Search job #, reference,'), 'the placeholder mentions reference');
check(JobFields::label('reference') === 'Reference' && !isset(JobFields::all()['miles']), 'import and export use Reference');
check(JobFields::match('Miles') === 'reference' && JobFields::match('Ref #') === 'reference' && JobFields::match('Reference') === 'reference', 'an import file with a Miles or Ref # column fills Reference');
