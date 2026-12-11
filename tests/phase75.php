<?php

declare(strict_types=1);

/**
 * v1.62.0 (client):
 *  - on a job's Paid / Balance due: "here also I want payment record; sometimes the customer pays some money and keeps paying, to reduce
 *    the balance due": a Payments box on the job page; each payment is added to Paid and the Balance due goes down;
 *  - "I want the broker to be required": the job form refuses a job with no broker (a CSV import keeps it optional).
 * Included by tests/run.php (after phase74.php).
 */

use App\Core\Clock;
use App\Core\Database;

section('Job payments: the customer pays in parts and the Balance due goes down');
fresh_db();
fresh_session();
Clock::fake('2026-12-11');
\App\Core\Config::set('app.one_invoice_per_job', true);
set_carriers('BH Relocation inc');
sign_in(make_user('Admin', 'p75-admin@example.com'));
$id = mk_job(['job_number' => 'JP-1', 'status' => 'staged', 'carrier_name' => 'BH Relocation inc', 'driver_name' => 'Kenth', 'broker' => 'Prime', 'grand_total' => '3046', 'deposit' => '0', 'bh_total' => '3046', 'paid' => '1000', 'discount' => '1000', 'balance' => '1046']);
$job = static fn (): array => Database::fetchOne('SELECT paid, balance, updated_at FROM jobs WHERE id = ?', [$id]);
$page = call('GET', '/jobs/' . $id)->body();
check(str_contains($page, 'id="payments"') && str_contains($page, '/jobs/' . $id . '/payments'), 'the job page has a Payments box with a Record payment form');

$inv = \App\Services\InvoiceService::saveManual(null, 'DI', ['carrier' => 'BH Relocation inc', 'driver' => 'Kenth', 'invoice_date' => '2026-12-10', 'lines' => [0 => ['job_number' => 'JP-1', 'party' => '', 'customer' => '', 'phone' => '', 'from' => '', 'to' => '', 'cf' => '100', 'rate' => '', 'balance' => '', 'original' => '', 'remarks' => '']]]);
check($inv['ok'] === true, 'the job is on an open carrier invoice');

call('POST', '/jobs/' . $id . '/payments', ['amount' => '300', 'paid_on' => '2026-12-05', 'note' => 'Zelle']);
check((float) $job()['paid'] === 1300.0 && (float) $job()['balance'] === 746.0, 'a payment of 300 is added to Paid (1000 -> 1300) and the Balance due goes down (1046 -> 746)');
call('POST', '/jobs/' . $id . '/payments', ['amount' => '46', 'paid_on' => '2026-12-11', 'note' => '']);
check((float) $job()['balance'] === 700.0, 'a second payment lowers it again (700)');
check((float) Database::fetchValue('SELECT balance FROM invoice_lines WHERE invoice_id = ?', [$inv['id']]) === 700.0, 'the Bal. Due on the open invoice follows');
call('POST', '/jobs/' . $id . '/payments', ['amount' => '701', 'paid_on' => '2026-12-11']);
check((float) $job()['balance'] === 700.0, 'a payment above the Balance due is refused');
call('POST', '/jobs/' . $id . '/payments', ['amount' => '10', 'paid_on' => '2026-12-12']);
check((float) $job()['balance'] === 700.0, 'a payment dated in the future is refused');
call('POST', '/jobs/' . $id . '/payments', ['amount' => '0', 'paid_on' => '2026-12-11']);
check(Database::fetchValue('SELECT COUNT(*) FROM job_payments WHERE job_id = ?', [$id]) == 2, 'a zero payment is refused; two payments are listed');
$page = call('GET', '/jobs/' . $id)->body();
check(str_contains($page, 'Zelle') && str_contains($page, '$1,000.00 before the payments below'), 'the page lists the payments and what was paid before them');

$form = call('GET', '/jobs/' . $id . '/edit')->body();
check((bool) preg_match('/id="paid"[^>]*readonly/', $form), 'with payments recorded, Paid is locked on the job form');
$input = job_input(['job_number' => 'JP-1', 'broker' => 'Prime', 'grand_total' => '3046', 'deposit' => '0', 'paid' => '5', 'discount' => '1000', 'loaded_at' => $job()['updated_at'], 'carrier_name' => 'BH Relocation inc', 'driver_name' => 'Kenth', 'notes' => 'edited p75']);
call('POST', '/jobs/' . $id, $input);
check(Database::fetchValue('SELECT notes FROM jobs WHERE id = ?', [$id]) === 'edited p75', 'the job form is saved');
check((float) $job()['paid'] === 1346.0 && (float) $job()['balance'] === 700.0, 'a Paid posted from the form does not overwrite the payments (Paid stays 1346)');

$pid = (int) Database::fetchValue('SELECT id FROM job_payments WHERE job_id = ? ORDER BY id LIMIT 1', [$id]);
call('POST', '/jobs/' . $id . '/payments/' . $pid . '/delete');
check((float) $job()['paid'] === 1046.0 && (float) $job()['balance'] === 1000.0, 'removing the 300 payment takes it off Paid and the Balance due goes up (1000)');
check(last_audit('job_payment_added') !== null && last_audit('job_payment_removed') !== null, 'payments added and removed are in the audit log');

$staff = make_user('Staff', 'p75-staff@example.com');
sign_in($staff);
$r = call('POST', '/jobs/' . $id . '/payments', ['amount' => '5', 'paid_on' => '2026-12-11']);
check($r->status() === 403 && Database::fetchValue('SELECT COUNT(*) FROM job_payments WHERE job_id = ?', [$id]) == 1, 'staff who may not change money cannot record a payment');

section('The broker is required on the job form');
fresh_db();
fresh_session();
sign_in(make_user('Admin', 'p75-broker@example.com'));
$form = call('GET', '/jobs/create')->body();
check((bool) preg_match('/id="broker"[^>]*required/', $form), 'the Broker box is marked required');
call('POST', '/jobs', job_input(['job_number' => 'BR-1', 'broker' => '']));
check(Database::fetchValue("SELECT COUNT(*) FROM jobs WHERE job_number = 'BR-1'") == 0, 'a new job with no broker is refused');
call('POST', '/jobs', job_input(['job_number' => 'BR-2', 'broker' => 'Top Nation']));
check(Database::fetchValue("SELECT broker FROM jobs WHERE job_number = 'BR-2'") === 'Top Nation', 'with a broker it is saved');
