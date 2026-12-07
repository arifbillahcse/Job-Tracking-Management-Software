<?php

declare(strict_types=1);

/**
 * v1.31.0 (Phase 2 of the client's sheets): the job's Discount (taken off the Balance due) and Paid at delivery (recorded only).
 * Included by tests/run.php (after phase47.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Repositories\JobRepository;
use App\Services\JobService;

section('Discount and Paid at delivery: the sums');
check(JobService::deriveMoney(['grand_total' => '1000', 'deposit' => '200', 'paid' => '100'])['balance'] === '700.00', 'without a discount the balance is as before (1000 - 200 - 100 = 700.00)');
$m = JobService::deriveMoney(['grand_total' => '1000', 'deposit' => '200', 'paid' => '100', 'discount' => '50']);
check($m['bh_total'] === '800.00' && $m['balance'] === '650.00', 'the discount comes off the balance only (Total to BH stays 800.00; balance 800 - 100 - 50 = 650.00)');
check(JobService::deriveMoney(['grand_total' => '100', 'deposit' => '0', 'paid' => '100', 'discount' => '25'])['balance'] === '-25.00', 'a discount on a paid job gives a credit (-25.00)');
check(JobService::deriveMoney(['grand_total' => '1000', 'deposit' => '200', 'paid' => '100', 'discount' => '50', 'paid_at_delivery' => '300'])['balance'] === '350.00', 'Paid at delivery comes off the balance too (v1.49.0): 800 - 100 - 50 - 300');
check(JobService::deriveMoney(['bh_total' => '500', 'discount' => '20'])['balance'] === '480.00', 'with only a typed Total to BH the discount still comes off');

section('Discount and Paid at delivery: the form');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p48-admin@example.com');
sign_in($admin);
$form = call('GET', '/jobs/create')->body();
check(str_contains($form, 'name="discount"') && str_contains($form, 'data-money="discount"') && str_contains($form, 'name="paid_at_delivery"') && str_contains($form, 'Calculated: Total to BH - Paid - Discount - Paid at delivery') && str_contains($form, 'data-money="paid_at_delivery"'), 'the form has Discount (part of the live balance) and Paid at delivery');
call('GET', '/jobs/create');
$r = call('POST', '/jobs', job_input(['job_number' => 'DS-1', 'grand_total' => '1000', 'deposit' => '200', 'paid' => '100', 'discount' => '50', 'paid_at_delivery' => '300', 'balance' => '999']));
$job = Database::fetchOne("SELECT * FROM jobs WHERE job_number = 'DS-1'");
check($r->status() === 302 && $job !== null && number_format((float) $job['discount'], 2, '.', '') === '50.00' && number_format((float) $job['paid_at_delivery'], 2, '.', '') === '300.00', 'a job is saved with its discount and paid at delivery');
check(number_format((float) $job['balance'], 2, '.', '') === '350.00', 'the balance is worked out on the server (800 - 100 - 50 - 300 = 350.00), a balance typed in the form is ignored');
$show = call('GET', '/jobs/' . $job['id'])->body();
$flat = trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', $show) ?? '') ?? '');
check(str_contains($flat, 'Discount $50.00') && str_contains($flat, 'Paid at delivery $300.00') && str_contains($flat, 'Balance $350.00'), 'the job page shows Discount, Balance and Paid at delivery');
$edit = call('GET', '/jobs/' . $job['id'] . '/edit')->body();
check(str_contains($edit, 'name="discount"') && preg_match('~name="discount" value="50(\.00)?"~', $edit) === 1, 'the edit form has the saved discount');

call('GET', '/jobs/' . $job['id'] . '/edit');
call('POST', '/jobs/' . $job['id'], job_input(['job_number' => 'DS-1', 'grand_total' => '1000', 'deposit' => '200', 'paid' => '100', 'discount' => '', 'loaded_at' => (string) $job['updated_at']]));
$after = Database::fetchOne('SELECT * FROM jobs WHERE id = ?', [$job['id']]);
check($after['discount'] === null && number_format((float) $after['balance'], 2, '.', '') === '700.00', 'emptying the discount puts the balance back (700.00)');
check(last_audit('job_updated') !== null && str_contains((string) last_audit('job_updated')['new_values'], 'discount'), 'the change is audited');

section('Discount and Paid at delivery: checks');
$count = static fn (): int => (int) Database::fetchValue('SELECT COUNT(*) FROM jobs');
$before = $count();
foreach ([['discount', '-5', 'a negative discount'], ['discount', 'abc', 'a discount that is not a number'], ['paid_at_delivery', '-1', 'a negative Paid at delivery'], ['discount', '99999999999', 'a huge discount']] as [$field, $value, $label]) {
    call('GET', '/jobs/create');
    call('POST', '/jobs', job_input(['job_number' => 'DS-X', 'grand_total' => '100', $field => $value]));
    check($count() === $before, 'refused: ' . $label);
}

section('Discount and Paid at delivery: who may');
$staff = make_user('Staff', 'p48-staff@example.com');
sign_in($staff);
call('GET', '/jobs/create');
call('POST', '/jobs', job_input(['job_number' => 'DS-2', 'grand_total' => '500', 'discount' => '20', 'paid_at_delivery' => '5']));
$s = Database::fetchOne("SELECT discount, paid_at_delivery FROM jobs WHERE job_number = 'DS-2'");
check($s !== null && $s['discount'] === null && $s['paid_at_delivery'] === null, 'Staff (no financial rights) cannot set either: the values are ignored');
$page = call('GET', '/jobs/' . Database::fetchValue("SELECT id FROM jobs WHERE job_number = 'DS-1'"))->body();
check(!str_contains($page, 'Discount') && !str_contains($page, 'Paid at delivery'), 'and do not see them on a job');
