<?php

declare(strict_types=1);

/**
 * v1.77.0 (client: "some jobs don't have available date. need to be optional/TBA"): the 1st available date may be
 * left empty (TBA). A TBA job, or one whose 1st available date is more than the Ready limit away, is never Ready for
 * Delivery: once picked up it waits in Jobs in Storage; before pickup it stays in Future Jobs. Included by
 * tests/run.php (after phase89.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\ImportService;
use App\Services\JobBucket;
use App\Services\StorageFeeService;

section('1st available date: optional (TBA)');
fresh_db();
fresh_session();
Clock::fake('2026-12-16');
p10_set(['section_basis' => 'pickup']);
$staff = make_user('Staff', 'p90-staff@example.com');
sign_in($staff);

// The form saves an empty 1st available date as TBA (NULL).
$r = call('POST', '/jobs', job_input(['job_number' => 'TBA-FORM', 'first_available_date' => '', 'pickup_date' => '2026-12-01']));
$row = Database::fetchOne("SELECT id, first_available_date FROM jobs WHERE job_number = 'TBA-FORM'");
check($row !== null && $row['first_available_date'] === null, 'a job saved with no 1st available date is stored as TBA (empty), not refused (status ' . $r->status() . ')');
$show = plain(call('GET', '/jobs/' . (int) $row['id'])->body());
check(preg_match('~1st Available Date\s*TBA~i', $show) === 1 || str_contains($show, 'TBA'), 'the job page shows TBA');
check(!str_contains(call('GET', '/jobs/' . (int) $row['id'] . '/edit')->body(), 'name="first_available_date" required'), 'the edit form does not require the date');
$bad = call('POST', '/jobs', job_input(['job_number' => 'TBA-BAD', 'first_available_date' => 'next week']));
check(Database::fetchValue("SELECT COUNT(*) FROM jobs WHERE job_number = 'TBA-BAD'") == 0, 'a date that is not a date is still refused');

$ids = [
    'R-OK' => mk_job(['job_number' => 'R-OK', 'pickup_date' => '2026-12-01', 'first_available_date' => '2026-12-20']),
    'T-PICKED' => mk_job(['job_number' => 'T-PICKED', 'pickup_date' => '2026-12-05', 'first_available_date' => null]),
    'T-OLD' => mk_job(['job_number' => 'T-OLD', 'pickup_date' => '2026-09-01', 'first_available_date' => null]),
    'F-FAR' => mk_job(['job_number' => 'F-FAR', 'pickup_date' => '2026-12-10', 'first_available_date' => '2027-03-01']),
    'T-FUTURE' => mk_job(['job_number' => 'T-FUTURE', 'pickup_date' => '2026-12-28', 'first_available_date' => null]),
];
$in = static fn (string $bucket, string $number): bool => in_array($number, numbers($bucket), true);

check($in(JobBucket::READY, 'R-OK'), 'a picked-up job available within 30 days is Ready for Delivery');
foreach (['T-PICKED', 'TBA-FORM'] as $n) {
    check(!$in(JobBucket::READY, $n) && !$in(JobBucket::LATER, $n) && $in(JobBucket::STORAGE, $n), "a picked-up TBA job ($n) is in Jobs in Storage, not Ready or More Than 30 Days");
}
check(!$in(JobBucket::READY, 'T-OLD') && $in(JobBucket::LATER, 'T-OLD') && $in(JobBucket::STORAGE, 'T-OLD'), 'a TBA job picked up more than 30 days ago is in More Than 30 Days (it carries the storage fee) and Jobs in Storage, never Ready');
check(!$in(JobBucket::READY, 'F-FAR') && $in(JobBucket::STORAGE, 'F-FAR'), 'a picked-up job whose 1st available date is more than 30 days away is in Jobs in Storage, not Ready');
check($in(JobBucket::FUTURE, 'T-FUTURE') && !$in(JobBucket::STORAGE, 'T-FUTURE'), 'a TBA job not yet picked up stays in Future Jobs');

foreach ($ids + ['TBA-FORM' => (int) $row['id']] as $number => $id) {
    $job = Database::fetchOne('SELECT * FROM jobs WHERE id = ?', [$id]);
    $sections = array_values(array_filter([JobBucket::FUTURE, JobBucket::READY, JobBucket::LATER], static fn ($b) => $in($b, $number)));
    $expect = $sections[0] ?? JobBucket::STORAGE;
    check(JobBucket::of($job) === $expect, "the section shown on the job page agrees with the lists for $number (" . JobBucket::of($job) . " vs $expect)");
}
check(JobBucket::availability(['status' => 'booked', 'first_available_date' => null])['text'] === 'TBA', 'the availability chip reads TBA');
check(fmt_available(null) === 'TBA' && fmt_available('') === 'TBA' && fmt_available('2026-12-20') !== 'TBA', 'fmt_available prints TBA only for an empty date');

// The Ready limit from Settings decides "more than 30 days".
p10_set(['ready_threshold_days' => '90']);
if (JobBucket::threshold() === 90) {
    check($in(JobBucket::READY, 'F-FAR'), 'with a 90-day Ready limit the far job is Ready again');
}
p10_set(['ready_threshold_days' => '30']);

// Under the 1st-available basis a TBA job is never Ready or More Than 30 Days either.
p10_set(['section_basis' => 'first_available']);
check(!$in(JobBucket::READY, 'T-PICKED') && !$in(JobBucket::LATER, 'T-PICKED'), 'counting sections from the 1st available date, a TBA job is not Ready or More Than 30 Days');
p10_set(['section_basis' => 'pickup']);

// Sorting by 1st available date puts TBA last.
$page = plain(call('GET', '/jobs/in-storage', [], ['sort' => 'available', 'dir' => 'asc'])->body());
check(strpos($page, 'F-FAR') !== false && strpos($page, 'T-PICKED') !== false && strpos($page, 'F-FAR') < strpos($page, 'T-PICKED'), 'sorting by 1st available date lists TBA jobs after the dated ones');
check(str_contains($page, 'TBA'), 'the list shows TBA for the empty date');
check(call('GET', '/dashboard')->status() === 200 && call('GET', '/jobs')->status() === 200, 'the dashboard and job lists open with TBA jobs');

// The storage fee of a TBA job is counted from its pickup date.
p10_set(['storage_fee_basis' => 'first_available']);
$t = Database::fetchOne('SELECT * FROM jobs WHERE id = ?', [$ids['T-OLD']]);
check(StorageFeeService::baseDate($t) === '2026-09-01', 'with the fee counted from the 1st available date, a TBA job counts from its pickup date');
p10_set(['storage_fee_basis' => 'pickup']);

// Import: "TBA" in the 1st available column is read as empty.
$import = new ImportService();
$staged = $import->stage(upload_of(tmp_file(csv_text([
    ['Job #', 'Customer First Name', 'Customer Last Name', 'Pickup Date', '1st Available Date', 'From', 'To', 'CF', 'Balance'],
    ['IMP-TBA', 'Ada', 'Smith', '2026-12-01', 'TBA', 'Austin, TX', 'Denver, CO', '900', '100'],
    ['IMP-NONE', 'Bo', 'Lee', '2026-12-01', '', 'Austin, TX', 'Denver, CO', '900', '100'],
])), 'jobs.csv'), (int) $staff['id']);
check(($staged['ok'] ?? false) === true, 'a file with TBA and empty 1st available dates is accepted');
if (($staged['ok'] ?? false) === true) {
    $done = $import->commit((int) $staged['batch'], (int) $staff['id']);
    check(($done['imported'] ?? 0) === 2, 'both rows are imported');
    check(Database::fetchValue("SELECT COUNT(*) FROM jobs WHERE job_number IN ('IMP-TBA','IMP-NONE') AND first_available_date IS NULL") == 2, 'TBA is saved as an empty date');
}
Clock::fake(null);

section('Pickup date required on the job form (v1.77.1)');
fresh_session();
sign_in(make_user('Staff', 'p90b-staff@example.com'));
call('POST', '/jobs', job_input(['job_number' => 'PK-NONE', 'pickup_date' => '']));
check(Database::fetchValue("SELECT COUNT(*) FROM jobs WHERE job_number = 'PK-NONE'") == 0, 'a new job without a pickup date is refused');
check(str_contains(plain(call('GET', '/jobs/create')->body()), 'Pickup date') && preg_match('~name="pickup_date"[^>]*\srequired~', call('GET', '/jobs/create')->body()) === 1, 'the form marks the pickup date as required');
$pk = mk_job(['job_number' => 'PK-OLD', 'pickup_date' => null, 'broker' => 'B']);
$la = static function () use ($pk): string { preg_match('/name="loaded_at" value="([^"]+)"/', call('GET', '/jobs/' . $pk . '/edit')->body(), $m); return $m[1] ?? ''; };
$r = call('POST', '/jobs/' . $pk, job_input(['job_number' => 'PK-OLD', 'pickup_date' => '', 'loaded_at' => $la()]));
check(str_contains(plain($r->body()), 'Pickup date') && preg_match('~is required~i', plain($r->body())) === 1 || $r->status() === 302, 'saving without a pickup date shows a message');
check(Database::fetchValue('SELECT pickup_date FROM jobs WHERE id = ?', [$pk]) === null && Database::fetchValue("SELECT notes FROM jobs WHERE id = ?", [$pk]) !== 'Handle with care', 'an old job with no pickup date cannot be saved until one is entered');
call('POST', '/jobs/' . $pk, job_input(['job_number' => 'PK-OLD', 'pickup_date' => '2026-12-01', 'loaded_at' => $la()]));
check(Database::fetchValue('SELECT pickup_date FROM jobs WHERE id = ?', [$pk]) === '2026-12-01', 'with a pickup date it saves');
