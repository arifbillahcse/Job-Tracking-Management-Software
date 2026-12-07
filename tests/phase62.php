<?php

declare(strict_types=1);

/**
 * v1.49.0 (client: "paid at delivery should reduce balance due"): Balance due = Total to BH - Paid - Discount - Paid at delivery, and
 * migration 036 takes Paid at delivery off the stored balance of existing jobs. Included by tests/run.php (after phase61.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\JobService;

section('Paid at delivery reduces the Balance due');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
sign_in(make_user('Admin', 'p62-admin@example.com'));
$money = ['grand_total' => '27500', 'deposit' => '7000', 'paid' => '12000', 'discount' => '1999.97', 'paid_at_delivery' => '4000'];
$d = JobService::deriveMoney($money);
check($d['bh_total'] === '20500.00' && $d['balance'] === '2500.03', "the client's job: 20,500.00 - 12,000.00 - 1,999.97 - 4,000.00 = 2,500.03");
check(JobService::deriveMoney(['bh_total' => '1000', 'paid_at_delivery' => '1200'])['balance'] === '-200.00', 'paid more than owed gives a credit (a negative balance)');
check(JobService::deriveMoney(['balance' => '500', 'paid_at_delivery' => '100'])['balance'] === '500', 'with no Total to BH a typed balance is kept, as before');
call('GET', '/jobs/create');
call('POST', '/jobs', job_input(['job_number' => 'PD-1'] + $money + ['balance' => '6500.03']));
$job = Database::fetchOne("SELECT * FROM jobs WHERE job_number = 'PD-1'");
check($job !== null && number_format((float) $job['balance'], 2, '.', '') === '2500.03', 'saving the job stores Balance due 2,500.03 (a balance typed in the form is ignored)');
$flat = trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', call('GET', '/jobs/' . $job['id'])->body()) ?? '') ?? '');
check(str_contains($flat, 'Balance $2,500.03') && str_contains($flat, 'Paid at delivery $4,000.00'), 'the job page shows it');
$form = call('GET', '/jobs/' . $job['id'] . '/edit')->body();
check(str_contains($form, 'data-money="paid_at_delivery"') && str_contains($form, 'Taken off the Balance due.'), 'the form works it out as you type and says so');

section('Paid at delivery: migration 036 fixes the stored balances');
$now = gmdate('Y-m-d H:i:s');
$a = mk_job(['job_number' => 'PD-A']);
$b = mk_job(['job_number' => 'PD-B']);
$c = mk_job(['job_number' => 'PD-C']);
Database::execute("UPDATE jobs SET bh_total = '20500.00', paid = '12000.00', discount = '1999.97', paid_at_delivery = '4000.00', balance = '6500.03' WHERE id = ?", [$a]); // old rule
Database::execute("UPDATE jobs SET bh_total = NULL, paid_at_delivery = '100.00', balance = '500.00' WHERE id = ?", [$b]);                                      // typed balance
Database::execute("UPDATE jobs SET bh_total = '800.00', paid = '100.00', paid_at_delivery = NULL, balance = '700.00' WHERE id = ?", [$c]);                      // nothing at delivery
$sql = (string) file_get_contents(BASE_PATH . '/database/migrations/036_paid_at_delivery_reduces_balance.sql');
preg_match_all('/^UPDATE .*$/m', $sql, $m);
check(count($m[0]) === 1 && !preg_match('/\b(DROP|DELETE|ALTER)\b/i', $sql), 'the migration is one UPDATE and drops or deletes nothing');
Database::connect()->exec(rtrim($m[0][0], ';'));
$bal = static fn (int $id): string => number_format((float) Database::fetchValue('SELECT balance FROM jobs WHERE id = ?', [$id]), 2, '.', '');
check($bal($a) === '2500.03', 'a job worked out the old way now has 6,500.03 - 4,000.00 = 2,500.03');
check($bal($b) === '500.00' && $bal($c) === '700.00', 'a typed balance and a job with no Paid at delivery are left as they were');
