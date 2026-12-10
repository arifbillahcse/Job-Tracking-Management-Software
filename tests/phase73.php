<?php

declare(strict_types=1);

/**
 * v1.60.0 (client, on an invoice's Payment box: "I need to record payment. Sometimes people make partial payments"):
 * payments on an invoice (migration 039), the balance, and the invoice marked paid when the balance reaches 0.
 * Included by tests/run.php (after phase72.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\InvoiceService;

section('Invoices: record payments, partial or the rest');
fresh_db();
fresh_session();
Clock::fake('2026-12-10');
\App\Core\Config::set('app.one_invoice_per_job', true);
set_carriers("KEN");
sign_in(make_user('Admin', 'p73-admin@example.com'));
mk_job(['job_number' => 'PY-1', 'status' => 'staged', 'carrier_name' => 'KEN', 'driver_name' => 'Joe', 'balance' => '1063.44']);
$di = InvoiceService::saveManual(null, 'DI', ['carrier' => 'KEN', 'driver' => 'Joe', 'invoice_date' => '2026-12-10', 'lines' => [0 => ['job_number' => 'PY-1', 'party' => '', 'customer' => '', 'phone' => '', 'from' => '', 'to' => '', 'cf' => '300', 'rate' => '2', 'balance' => '1063.44', 'original' => '', 'remarks' => '']]]);
$id = (int) $di['id'];
check(number_format((float) Database::fetchValue('SELECT total FROM invoices WHERE id = ?', [$id]), 2, '.', '') === '463.44', 'an invoice with Total Due $463.44 (1063.44 - 600.00)');
$page = plain(call('GET', '/invoices/' . $id)->body());
check(str_contains($page, 'Payments Total due $463.44 Paid so far $0.00 Balance $463.44') && str_contains($page, 'Record payment'), 'its page shows the total due, paid so far and the balance, and a Record payment form');

call('POST', '/invoices/' . $id . '/payments', ['amount' => '200', 'paid_on' => '2026-12-08', 'note' => 'Zelle']);
$page = plain(call('GET', '/invoices/' . $id)->body());
check(str_contains($page, 'Payment of $200.00 recorded. Balance: $263.44.') && str_contains($page, 'Part paid · $263.44 left') && str_contains($page, 'Paid so far $200.00 Balance $263.44') && str_contains($page, '12-08-2026 $200.00 Zelle'), 'a partial payment is recorded: the invoice is part paid with $263.44 left');
check(Database::fetchValue('SELECT paid_on FROM invoices WHERE id = ?', [$id]) === null, 'and it is still open');
check(str_contains($page, 'Payments received − $200.00 Balance $263.44'), 'the invoice itself (also printed) shows the payments and the balance');

call('POST', '/invoices/' . $id . '/payments', ['amount' => '300', 'paid_on' => '2026-12-09', 'note' => '']);
check((int) Database::fetchValue('SELECT COUNT(*) FROM invoice_payments WHERE invoice_id = ?', [$id]) === 1 && str_contains(plain(call('GET', '/invoices/' . $id)->body()), 'A payment cannot be more than that'), 'a payment above the balance is refused');
call('POST', '/invoices/' . $id . '/payments', ['amount' => '50', 'paid_on' => '2026-12-11']);
check((int) Database::fetchValue('SELECT COUNT(*) FROM invoice_payments WHERE invoice_id = ?', [$id]) === 1, 'a payment dated in the future is refused');
call('POST', '/invoices/' . $id . '/payments', ['amount' => '0', 'paid_on' => '2026-12-09']);
check((int) Database::fetchValue('SELECT COUNT(*) FROM invoice_payments WHERE invoice_id = ?', [$id]) === 1, 'a zero payment is refused');

call('POST', '/invoices/' . $id . '/payments', ['amount' => '263.44', 'paid_on' => '2026-12-09', 'note' => 'check 1001']);
$page = plain(call('GET', '/invoices/' . $id)->body());
check(Database::fetchValue('SELECT paid_on FROM invoices WHERE id = ?', [$id]) === '2026-12-09' && str_contains($page, 'Nothing is left to pay: the invoice is marked as paid.') && str_contains($page, 'Paid 12-09-2026'), 'paying the rest marks the invoice paid on the date of that payment');
check(!str_contains($page, 'Record payment'), 'a paid invoice takes no more payments');

$last = (int) Database::fetchValue('SELECT MAX(id) FROM invoice_payments WHERE invoice_id = ?', [$id]);
call('POST', '/invoices/' . $id . '/payments/' . $last . '/delete');
check(Database::fetchValue('SELECT paid_on FROM invoices WHERE id = ?', [$id]) === null && str_contains(plain(call('GET', '/invoices/' . $id)->body()), 'The invoice is open again.'), 'taking a payment back opens the invoice again');
check(last_audit('invoice_payment_removed') !== null && last_audit('invoice_payment_added') !== null, 'payments added and taken back are in the audit log');

call('POST', '/invoices/' . $id . '/void', ['reason' => 'test']);
call('POST', '/invoices/' . $id . '/payments', ['amount' => '10', 'paid_on' => '2026-12-09']);
check((int) Database::fetchValue('SELECT COUNT(*) FROM invoice_payments WHERE invoice_id = ?', [$id]) === 1, 'a voided invoice takes no payment');
