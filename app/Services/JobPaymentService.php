<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;

/**
 * Customer payments on a job (v1.62.0, client: "here also I want payment record; sometimes the customer pays some money and keeps
 * paying, to reduce the balance due").
 *
 * The job's Paid is the running total: recording a payment adds its amount to Paid and removing one takes it off again, and the
 * Balance due is worked out with the usual rule (Total to BH - Paid - Discount - Paid at delivery). What was already in Paid before the
 * first payment was recorded stays part of Paid ("paid before"). Once a job has payments, the Paid box of the job form is locked so the
 * two cannot drift apart. A payment is above 0 and at most the Balance due, so a job is never overpaid from here.
 */
final class JobPaymentService
{
    /** @return array<int,array<string,mixed>> oldest first */
    public static function forJob(int $jobId): array
    {
        return Database::fetchAll(
            'SELECT p.id, p.amount, p.paid_on, p.note, p.created_at, u.name AS recorded_by
             FROM job_payments p LEFT JOIN users u ON u.id = p.created_by
             WHERE p.job_id = ? ORDER BY p.paid_on ASC, p.id ASC',
            [$jobId]
        );
    }

    public static function count(int $jobId): int
    {
        return (int) Database::fetchValue('SELECT COUNT(*) FROM job_payments WHERE job_id = ?', [$jobId]);
    }

    /**
     * @param array<string,mixed> $job
     * @return array{paid:string,recorded:string,before:string,balance:string,count:int}
     */
    public static function summary(array $job): array
    {
        $row = Database::fetchOne('SELECT COALESCE(SUM(amount), 0) AS s, COUNT(*) AS n FROM job_payments WHERE job_id = ?', [(int) $job['id']]) ?? ['s' => 0, 'n' => 0];
        $c = static fn (mixed $v): int => (int) round((float) ($v ?? 0) * 100);
        $f = static fn (int $v): string => number_format($v / 100, 2, '.', '');
        return [
            'paid' => $f($c($job['paid'] ?? 0)),
            'recorded' => $f($c($row['s'])),
            'before' => $f($c($job['paid'] ?? 0) - $c($row['s'])),
            'balance' => $f($c($job['balance'] ?? 0)),
            'count' => (int) $row['n'],
        ];
    }

    /** @return array{ok:bool,error?:string,job_number?:string,amount?:string,balance?:string} */
    public static function record(int $jobId, mixed $amount, mixed $paidOn, mixed $note): array
    {
        $job = Database::fetchOne('SELECT id, job_number FROM jobs WHERE id = ? AND deleted_at IS NULL', [$jobId]);
        if ($job === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $amount = is_scalar($amount) ? trim(str_replace([',', '$'], '', (string) $amount)) : '';
        $paidOn = is_scalar($paidOn) ? trim((string) $paidOn) : '';
        $note = is_scalar($note) ? trim((string) $note) : '';
        if (preg_match('/^(\d{1,10}(\.\d{1,2})?|\.\d{1,2})$/', $amount) !== 1 || (float) $amount <= 0) {
            return ['ok' => false, 'error' => 'Enter the amount paid as a plain amount above zero, such as 200 or 200.50.'];
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $paidOn);
        if ($date === false || $date->format('Y-m-d') !== $paidOn) {
            return ['ok' => false, 'error' => 'Choose the date the customer paid.'];
        }
        if ($paidOn > Clock::today()) {
            return ['ok' => false, 'error' => 'The payment date cannot be in the future.'];
        }
        if (mb_strlen($note) > 255) {
            return ['ok' => false, 'error' => 'The note can be at most 255 characters.'];
        }
        $cents = (int) round((float) $amount * 100);
        $number = (string) $job['job_number'];

        return Database::transaction(static function () use ($jobId, $cents, $paidOn, $note, $number): array {
            $current = self::moneyRow($jobId);
            $balance = (int) round((float) ($current['balance'] ?? 0) * 100);
            if ($balance <= 0) {
                return ['ok' => false, 'error' => 'Nothing is owed on job ' . $number . ' (Balance due ' . fmt_money(number_format($balance / 100, 2, '.', '')) . ').'];
            }
            if ($cents > $balance) {
                return ['ok' => false, 'error' => 'The Balance due of job ' . $number . ' is ' . fmt_money(number_format($balance / 100, 2, '.', '')) . '. A payment cannot be more than that.'];
            }
            $money = number_format($cents / 100, 2, '.', '');
            Database::execute(
                'INSERT INTO job_payments (job_id, amount, paid_on, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$jobId, $money, $paidOn, $note === '' ? null : $note, Auth::id(), gmdate('Y-m-d H:i:s')]
            );
            $after = self::applyPaid($jobId, $current, $cents);
            AuditService::record('job_payment_added', 'job', $jobId, ['paid' => $after['old_paid'], 'balance' => $after['old_balance']], [
                'job' => $number, 'amount' => $money, 'paid_on' => $paidOn, 'paid' => $after['paid'], 'balance' => $after['balance'],
            ]);
            return ['ok' => true, 'job_number' => $number, 'amount' => $money, 'balance' => $after['balance']];
        });
    }

    /** Take back a payment recorded by mistake. @return array{ok:bool,error?:string,job_number?:string,amount?:string,balance?:string} */
    public static function remove(int $jobId, int $paymentId): array
    {
        $payment = Database::fetchOne(
            'SELECT p.id, p.amount, p.paid_on, j.job_number FROM job_payments p JOIN jobs j ON j.id = p.job_id WHERE p.id = ? AND p.job_id = ? AND j.deleted_at IS NULL',
            [$paymentId, $jobId]
        );
        if ($payment === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        return Database::transaction(static function () use ($jobId, $paymentId, $payment): array {
            $current = self::moneyRow($jobId);
            $cents = (int) round((float) $payment['amount'] * 100);
            Database::execute('DELETE FROM job_payments WHERE id = ? AND job_id = ?', [$paymentId, $jobId]);
            $after = self::applyPaid($jobId, $current, -$cents);
            $money = number_format($cents / 100, 2, '.', '');
            AuditService::record('job_payment_removed', 'job', $jobId, ['paid' => $after['old_paid'], 'balance' => $after['old_balance']], [
                'job' => (string) $payment['job_number'], 'amount' => $money, 'paid_on' => (string) $payment['paid_on'], 'paid' => $after['paid'], 'balance' => $after['balance'],
            ]);
            return ['ok' => true, 'job_number' => (string) $payment['job_number'], 'amount' => $money, 'balance' => $after['balance']];
        });
    }

    /** @return array<string,mixed> */
    private static function moneyRow(int $jobId): array
    {
        return Database::fetchOne('SELECT grand_total, deposit, bh_total, paid, discount, paid_at_delivery, balance FROM jobs WHERE id = ?', [$jobId]) ?? [];
    }

    /**
     * Paid += $deltaCents (never below 0), Balance due worked out again with the job's money rules, and the Bal. Due of its open
     * carrier invoices follows (as when the job is saved).
     *
     * @param array<string,mixed> $current
     * @return array{old_paid:string,old_balance:string,paid:string,balance:string}
     */
    private static function applyPaid(int $jobId, array $current, int $deltaCents): array
    {
        $f = static fn (int $v): string => number_format($v / 100, 2, '.', '');
        $oldPaid = (int) round((float) ($current['paid'] ?? 0) * 100);
        $oldBalance = (int) round((float) ($current['balance'] ?? 0) * 100);
        $paid = max(0, $oldPaid + $deltaCents);
        $row = JobService::deriveMoney(['paid' => $f($paid)] + $current);
        $balance = ($row['bh_total'] ?? null) === null || $row['bh_total'] === ''
            ? $oldBalance - ($paid - $oldPaid) // no Total to BH: the typed balance goes down by the payment
            : (int) round((float) $row['balance'] * 100);
        Database::execute('UPDATE jobs SET paid = ?, balance = ?, updated_at = ?, updated_by = ? WHERE id = ?', [$f($paid), $f($balance), gmdate('Y-m-d H:i:s'), Auth::id(), $jobId]);
        InvoiceService::syncJobBalances($jobId);
        return ['old_paid' => $f($oldPaid), 'old_balance' => $f($oldBalance), 'paid' => $f($paid), 'balance' => $f($balance)];
    }
}
