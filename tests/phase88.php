<?php

declare(strict_types=1);

/**
 * v1.75.0 (client: "the storage fee stops after delivery, ensure it"): a delivered job's storage fee is frozen.
 * It never counts to today (even with no delivery date), and Settings changes or payments never move it;
 * only an edit to that job's own CF, dates or override works it out again. Reopening restarts the clock.
 * Included by tests/run.php (after phase87.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Repositories\JobRepository;
use App\Services\JobService;
use App\Services\JobWorkflowService;
use App\Services\StorageFeeService;
use App\Services\StoragePaymentService;

section('Storage fee stops at delivery');
fresh_db();
fresh_session();
Clock::fake('2026-12-15');
$admin = make_user('Admin', 'p88-admin@example.com');
sign_in($admin);
p10_set(['storage_fee_basis' => 'pickup', 'storage_fee_mode' => 'monthly', 'storage_fee_rate' => '0.6', 'storage_fee_after_days' => '30']);
$fee = static fn (int $id): string => p10_fee($id);
$set = static fn (int $id, string $sql, array $p = []) => Database::execute("UPDATE jobs SET {$sql} WHERE id = ?", [...$p, $id]);

// 1. delivered with no delivery date: never counted to today
$a = mk_job(['job_number' => 'F-A', 'cf' => '1000', 'pickup_date' => '2026-08-01', 'first_available_date' => '2026-08-01']);
$set($a, "status = 'delivered', delivery_date = NULL, delivered_at = NULL, storage_fee = '600.00', storage_rate = '0.6'");
$row = (new JobRepository())->find($a);
check(StorageFeeService::assess($row)['fee'] === '600.00', 'no delivery date and no delivered time: assess keeps the fee the job already has');
Clock::fake('2027-06-15');
StorageFeeService::settle($a, true);
check($fee($a) === '600.00', 'six months later, even a full re-check leaves it at 600 (it used to count to today)');
check(StorageFeeService::assess(['storage_fee' => '0.00'] + $row)['fee'] === '0.00', 'an imported delivered job without a date stays at 0, not "up to today"');

check(str_contains(storage_fee_note(['storage_fee' => '0.00'] + $row), 'no delivery date'), 'such a job\'s note asks for the delivery date');

// 2. delivered_at stands in for a missing delivery date
$set($a, "delivered_at = '2026-10-05 14:00:00'");
StorageFeeService::settle($a, true);
check($fee($a) === '1200.00', 'with only the delivered time (2026-10-05): counted to that day (2 months = 1200), not to today');
Clock::fake('2026-12-15');

// 3. a normal delivery through the workflow, then Settings changes do not move it
$b = mk_job(['job_number' => 'F-B', 'cf' => '1200', 'pickup_date' => '2026-09-01', 'first_available_date' => '2026-09-01', 'status' => 'in_transit']);
$r = (new JobWorkflowService())->change($b, 'delivered', ['note' => '']);
check(($r['ok'] ?? false) === true && Database::fetchValue('SELECT status FROM jobs WHERE id = ?', [$b]) === 'delivered', 'the job is marked delivered');
$frozen = $fee($b);
check($frozen === '2160.00', 'delivered on 2026-12-15, 105 days after pickup: 1200 x 0.6 x 3 months = 2160');
Clock::fake('2027-05-01');
StorageFeeService::refresh();
p10_set(['storage_fee_mode' => 'once']);
p10_set(['storage_fee_rate' => '0.9', 'storage_fee_after_days' => '10', 'storage_fee_basis' => 'first_available', 'storage_fee_mode' => 'monthly']);
StorageFeeService::settle($b);
check($fee($b) === $frozen, 'months later, after changing the mode, rate, days and basis, the delivered fee is still 2160');
p10_set(['storage_fee_rate' => '0.6', 'storage_fee_after_days' => '30', 'storage_fee_basis' => 'pickup']);

// 4. a storage payment does not grow it
$pay = StoragePaymentService::record($b, '1200', '2027-05-01', 'paid part');
check(($pay['ok'] ?? false) === true && $fee($b) === $frozen && StoragePaymentService::due((new JobRepository())->find($b)) === '960.00', 'a payment of 1200 leaves the fee at 2160 and 960 due');

// 5. the note says it stopped
$note = storage_fee_note((new JobRepository())->find($b));
check(str_contains($note, 'Stopped at delivery on') && str_contains($note, '× 3 months') && str_contains($note, 'no longer grows'), 'the job page says the fee stopped at delivery: ' . $note);

// 6. editing that job's CF works it out again, as of the delivery date
$svc = new JobService();
$job = (new JobRepository())->find($b);
$up = $svc->update($b, ['cf' => '1000'] + $job, (string) $job['updated_at']);
check(($up['ok'] ?? false) === true && $fee($b) === '1800.00', 'changing the CF of a delivered job recalculates it to the delivery date (1000 x 0.6 x 3 = 1800)');
$job = (new JobRepository())->find($b);
$svc->update($b, ['notes' => 'called the customer'] + $job, (string) $job['updated_at']);
check($fee($b) === '1800.00', 'an edit to something else (notes) leaves the fee alone');

// 7. an override on a delivered job still works
$job = (new JobRepository())->find($b);
$svc->update($b, ['storage_fee_override' => '500'] + $job, (string) $job['updated_at']);
check($fee($b) === '500.00', 'a manual override on a delivered job is used');

// 8. reopening restarts the clock
$c = mk_job(['job_number' => 'F-C', 'cf' => '1000', 'pickup_date' => '2027-01-01', 'first_available_date' => '2027-01-01', 'status' => 'in_transit']);
(new JobWorkflowService())->change($c, 'delivered', ['note' => '']);
$atDelivery = $fee($c);
Clock::fake('2027-08-01');
$r = (new JobWorkflowService())->change($c, 'in_transit', ['note' => 'back on the truck']);
check(($r['ok'] ?? false) === true && (float) $fee($c) > (float) $atDelivery, 'reopening a delivered job lets the fee grow again (' . $atDelivery . ' -> ' . $fee($c) . ')');
Clock::fake(null);

// verify points at delivered jobs that have no delivery date
$find = static fn (): array => array_values(array_filter(\App\Services\DeployCheck::run(), static fn (array $r): bool => str_contains($r['label'], 'Delivered jobs with no delivery date')));
$d0 = mk_job(['job_number' => 'F-D0', 'status' => 'delivered', 'delivery_date' => null]);
$hit = $find();
$nd = (int) Database::fetchValue("SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL AND status = 'delivered' AND delivery_date IS NULL");
check($nd >= 1 && count($hit) === 1 && $hit[0]['level'] === 'warn' && str_contains(json_encode($hit[0]), $nd . ' job'), 'php cli/verify.php warns about the delivered job with no delivery date');

