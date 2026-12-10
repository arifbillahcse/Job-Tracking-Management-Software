<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;

/**
 * Payments received on an invoice (v1.60.0, client: "I need to record payment. Sometimes people make partial payments").
 *
 * The amount owed is the invoice's Total Due as a positive amount (whoever owes it: "Carrier owes company" or "Company owes carrier").
 * Balance = owed - the sum of the payments. A payment is above 0 and at most the balance, so an invoice is never overpaid from here.
 * When the payments reach the amount owed the invoice is marked paid on the date of that last payment; when a payment is taken back
 * and something is owed again, a paid invoice is opened again. Voided invoices take no payments.
 */
final class InvoicePaymentService
{
    /** @return array<int,array<string,mixed>> oldest first */
    public static function forInvoice(int $invoiceId): array
    {
        return Database::fetchAll(
            'SELECT p.id, p.amount, p.paid_on, p.note, p.created_at, u.name AS recorded_by
             FROM invoice_payments p LEFT JOIN users u ON u.id = p.created_by
             WHERE p.invoice_id = ? ORDER BY p.paid_on ASC, p.id ASC',
            [$invoiceId]
        );
    }

    /**
     * @param array<string,mixed> $invoice
     * @return array{owed:string,paid:string,balance:string,count:int}
     */
    public static function summary(array $invoice): array
    {
        $owed = abs((int) round((float) $invoice['total'] * 100));
        $row = Database::fetchOne('SELECT COALESCE(SUM(amount), 0) AS s, COUNT(*) AS n FROM invoice_payments WHERE invoice_id = ?', [(int) $invoice['id']]) ?? ['s' => 0, 'n' => 0];
        $paid = (int) round((float) $row['s'] * 100);
        $fmt = static fn (int $c): string => number_format($c / 100, 2, '.', '');
        return ['owed' => $fmt($owed), 'paid' => $fmt($paid), 'balance' => $fmt($owed - $paid), 'count' => (int) $row['n']];
    }

    /** @return array{ok:bool,error?:string,amount?:string,balance?:string,paid?:bool} */
    public static function record(int $invoiceId, mixed $amount, mixed $paidOn, mixed $note): array
    {
        $invoice = InvoiceService::find($invoiceId);
        if ($invoice === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if (InvoiceService::status($invoice) === 'void') {
            return ['ok' => false, 'error' => 'A voided invoice cannot take a payment.'];
        }
        $amount = is_scalar($amount) ? trim(str_replace([',', '$'], '', (string) $amount)) : '';
        $paidOn = is_scalar($paidOn) ? trim((string) $paidOn) : '';
        $note = is_scalar($note) ? trim((string) $note) : '';
        if (preg_match('/^(\d{1,10}(\.\d{1,2})?|\.\d{1,2})$/', $amount) !== 1 || (float) $amount <= 0) {
            return ['ok' => false, 'error' => 'Enter the amount paid as a plain amount above zero, such as 200 or 200.50.'];
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $paidOn);
        if ($date === false || $date->format('Y-m-d') !== $paidOn) {
            return ['ok' => false, 'error' => 'Choose the date of the payment.'];
        }
        if ($paidOn > Clock::today()) {
            return ['ok' => false, 'error' => 'The payment date cannot be in the future.'];
        }
        if (mb_strlen($note) > 255) {
            return ['ok' => false, 'error' => 'The note can be at most 255 characters.'];
        }
        $cents = (int) round((float) $amount * 100);
        $number = InvoiceService::number($invoice);

        return Database::transaction(static function () use ($invoiceId, $invoice, $cents, $paidOn, $note, $number): array {
            $s = self::summary($invoice);
            $balance = (int) round((float) $s['balance'] * 100);
            if ($balance <= 0) {
                return ['ok' => false, 'error' => 'Nothing is left to pay on ' . $number . '.'];
            }
            if ($cents > $balance) {
                return ['ok' => false, 'error' => 'The balance of ' . $number . ' is ' . fmt_money($s['balance']) . '. A payment cannot be more than that.'];
            }
            $money = number_format($cents / 100, 2, '.', '');
            Database::execute(
                'INSERT INTO invoice_payments (invoice_id, amount, paid_on, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$invoiceId, $money, $paidOn, $note === '' ? null : $note, Auth::id(), gmdate('Y-m-d H:i:s')]
            );
            $left = $balance - $cents;
            AuditService::record('invoice_payment_added', 'invoice', $invoiceId, ['paid' => $s['paid']], [
                'number' => $number, 'amount' => $money, 'paid_on' => $paidOn, 'paid' => number_format(((int) round((float) $s['paid'] * 100) + $cents) / 100, 2, '.', ''), 'balance' => number_format($left / 100, 2, '.', ''),
            ]);
            $nowPaid = false;
            if ($left === 0 && ($invoice['paid_on'] ?? null) === null) {
                Database::execute('UPDATE invoices SET paid_on = ?, updated_at = ? WHERE id = ?', [$paidOn, gmdate('Y-m-d H:i:s'), $invoiceId]);
                AuditService::record('invoice_paid', 'invoice', $invoiceId, ['paid_on' => ''], ['number' => $number, 'paid_on' => $paidOn, 'reason' => 'the payments reached the total due']);
                $nowPaid = true;
            }
            return ['ok' => true, 'amount' => $money, 'balance' => number_format($left / 100, 2, '.', ''), 'paid' => $nowPaid];
        });
    }

    /** Take back a payment recorded by mistake. @return array{ok:bool,error?:string,amount?:string,reopened?:bool} */
    public static function remove(int $invoiceId, int $paymentId): array
    {
        $invoice = InvoiceService::find($invoiceId);
        $payment = Database::fetchOne('SELECT id, amount, paid_on FROM invoice_payments WHERE id = ? AND invoice_id = ?', [$paymentId, $invoiceId]);
        if ($invoice === null || $payment === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if (InvoiceService::status($invoice) === 'void') {
            return ['ok' => false, 'error' => 'A voided invoice cannot be changed.'];
        }
        $number = InvoiceService::number($invoice);
        return Database::transaction(static function () use ($invoiceId, $invoice, $payment, $paymentId, $number): array {
            $before = self::summary($invoice);
            Database::execute('DELETE FROM invoice_payments WHERE id = ? AND invoice_id = ?', [$paymentId, $invoiceId]);
            $after = self::summary($invoice);
            AuditService::record('invoice_payment_removed', 'invoice', $invoiceId, ['paid' => $before['paid']], [
                'number' => $number, 'amount' => number_format((float) $payment['amount'], 2, '.', ''), 'paid_on' => (string) $payment['paid_on'], 'paid' => $after['paid'], 'balance' => $after['balance'],
            ]);
            $reopened = false;
            if (($invoice['paid_on'] ?? null) !== null && (float) $after['balance'] > 0) {
                Database::execute('UPDATE invoices SET paid_on = NULL, updated_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $invoiceId]);
                AuditService::record('invoice_reopened', 'invoice', $invoiceId, ['number' => $number, 'paid_on' => (string) $invoice['paid_on']], ['paid_on' => '', 'reason' => 'a payment was taken back']);
                $reopened = true;
            }
            return ['ok' => true, 'amount' => number_format((float) $payment['amount'], 2, '.', ''), 'reopened' => $reopened];
        });
    }
}
