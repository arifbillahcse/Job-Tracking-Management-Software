<?php

declare(strict_types=1);

/**
 * v1.76.0 (client: a "Jobs in Storage" tab at the top): the jobs whose goods are in the warehouse now:
 * booked or on hold, and picked up (pickup date before today since v1.78.0, or no pickup date). Staged / in transit / delivered
 * / cancelled / future / deleted jobs are not in it. Included by tests/run.php (after phase88.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Repositories\JobRepository;
use App\Services\JobBucket;
use App\Services\JobCriteria;

section('Jobs in Storage tab');
fresh_db();
fresh_session();
Clock::fake('2026-12-16');
sign_in(make_user('Staff', 'p89-staff@example.com'));
$ids = [
    'S-OLD' => mk_job(['job_number' => 'S-OLD', 'pickup_date' => '2026-10-01', 'first_available_date' => '2026-10-01']),
    'S-NEW' => mk_job(['job_number' => 'S-NEW', 'pickup_date' => '2026-12-10', 'first_available_date' => '2026-12-20']),
    'S-TODAY' => mk_job(['job_number' => 'S-TODAY', 'pickup_date' => '2026-12-16', 'first_available_date' => '2026-12-30']),
    'S-NOPICK' => mk_job(['job_number' => 'S-NOPICK', 'pickup_date' => null, 'first_available_date' => '2026-12-01']),
    'S-HOLD' => mk_job(['job_number' => 'S-HOLD', 'pickup_date' => '2026-11-01', 'status' => 'on_hold']),
    'X-FUTURE' => mk_job(['job_number' => 'X-FUTURE', 'pickup_date' => '2026-12-20']),
    'X-HOLDFUT' => mk_job(['job_number' => 'X-HOLDFUT', 'pickup_date' => '2027-01-05', 'status' => 'on_hold']),
    'X-STAGE' => mk_job(['job_number' => 'X-STAGE', 'pickup_date' => '2026-11-01', 'status' => 'staged']),
    'X-TRANSIT' => mk_job(['job_number' => 'X-TRANSIT', 'pickup_date' => '2026-11-01', 'status' => 'in_transit']),
    'X-DELIV' => mk_job(['job_number' => 'X-DELIV', 'pickup_date' => '2026-11-01', 'status' => 'delivered', 'delivery_date' => '2026-12-01']),
    'X-CANC' => mk_job(['job_number' => 'X-CANC', 'pickup_date' => '2026-11-01', 'status' => 'cancelled']),
    'X-DELETED' => mk_job(['job_number' => 'X-DELETED', 'pickup_date' => '2026-11-01']),
];
Database::execute("UPDATE jobs SET deleted_at = '2026-12-15 10:00:00' WHERE id = ?", [$ids['X-DELETED']]);

$page = call('GET', '/jobs/in-storage');
check($page->status() === 200, 'Staff can open Jobs in Storage');
preg_match_all('~\b([SX]-[A-Z]+)\b~', plain($page->body()), $m);
$listed = array_values(array_unique($m[1]));
sort($listed);
check($listed === ['S-HOLD', 'S-NEW', 'S-NOPICK', 'S-OLD'], 'it lists the picked-up booked and on-hold jobs, and nothing staged, in transit, delivered, cancelled, future, picked up today (v1.78.0) or deleted: ' . implode(',', $listed));
$body = plain($page->body());
check(strpos($body, 'S-OLD') < strpos($body, 'S-NEW') && !str_contains($body, 'S-TODAY'), 'the longest in storage comes first; a job picked up today is not in storage yet');
check(in_array('S-TODAY', numbers(JobBucket::FUTURE), true), 'v1.78.0: a job picked up today is still a Future Job');
check(strpos($body, 'S-OLD') < strpos($body, 'S-NOPICK') && strpos($body, 'S-NOPICK') < strpos($body, 'S-NEW'), 'a job with no pickup date is placed by its 1st available date (12-01), not at the top');
check(str_contains($body, 'On Hold'), 'an on-hold job shows its status');

$repo = new JobRepository();
$count = static fn (string $b): int => $repo->count(JobCriteria::forBucket($b));
p10_set(['section_basis' => 'pickup']); // the shipped setting: sections counted from the pickup date
$hold = (int) Database::fetchValue("SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL AND status = 'on_hold' AND (pickup_date IS NULL OR pickup_date < ?)", [Clock::today()]);
check($count(JobBucket::STORAGE) === 4 && $count(JobBucket::STORAGE) === $count(JobBucket::READY) + $count(JobBucket::LATER) + $hold, 'the count is Ready for Delivery + More Than 30 Days + picked-up jobs on hold (' . $count(JobBucket::STORAGE) . ' = ' . $count(JobBucket::READY) . ' + ' . $count(JobBucket::LATER) . ' + ' . $hold . ', basis ' . JobBucket::basis() . ')');

p10_set(['section_basis' => 'first_available']);
check($count(JobBucket::STORAGE) === 4, 'counting sections from the 1st available date does not change Jobs in Storage (it follows the pickup date)');
p10_set(['section_basis' => 'pickup']);
$tabs = plain(call('GET', '/jobs')->body());
check(preg_match('~More Than 30 Days \d+ Jobs in Storage 4 Stage~', $tabs) === 1, 'the tab sits after More Than 30 Days with its count');
$side = call('GET', '/jobs/in-storage')->body();
check(preg_match('~href="/jobs/in-storage"[^>]*aria-current="page"~', $side) === 1 || str_contains($side, 'jt-tab-storage active'), 'the tab is highlighted on its page');
check(str_contains(call('GET', '/dashboard')->body(), 'href="/jobs/in-storage"'), 'the sidebar has a Jobs in Storage link');

sign_in(make_user('Admin', 'p89-admin@example.com'));
$csv = call('GET', '/jobs/export/storage');
$text = $csv->content();
check($csv->status() === 200 && str_contains($text, 'S-OLD') && str_contains($text, 'S-HOLD') && !str_contains($text, 'S-TODAY') && !str_contains($text, 'X-STAGE') && !str_contains($text, 'X-FUTURE'), 'the CSV export of Jobs in Storage has the same jobs');
Clock::fake(null);

section('Jobs in Storage: when a job moves to Ready (v1.78.1)');
fresh_db();
fresh_session();
Clock::fake('2026-12-16');
p10_set(['section_basis' => 'pickup']);
sign_in(make_user('Staff', 'p89b-staff@example.com'));
mk_job(['job_number' => 'H-FAR', 'pickup_date' => '2026-12-10', 'first_available_date' => '2027-02-20']);
mk_job(['job_number' => 'H-TBA', 'pickup_date' => '2026-12-10', 'first_available_date' => null]);
mk_job(['job_number' => 'H-READY', 'pickup_date' => '2026-12-10', 'first_available_date' => '2026-12-20']);
$s = plain(call('GET', '/jobs/in-storage')->body());
check(preg_match('~H-FAR.{0,400}Moves to Ready on 01-21-2027~s', $s) === 1, 'a job waiting for a far 1st available date says when it moves to Ready (02-20 minus 30 days)');
check(preg_match('~H-TBA.{0,400}Ready once the 1st available date is known~s', $s) === 1, 'a TBA job says it becomes Ready once the date is known');
check(preg_match('~H-READY(?:(?!H-FAR|H-TBA).){0,400}(Moves to Ready|Ready once)~s', $s) === 0, 'a job already in Ready gets no hint');
Clock::fake(null);
