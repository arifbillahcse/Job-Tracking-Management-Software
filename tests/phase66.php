<?php

declare(strict_types=1);

/**
 * v1.53.0 (client video, 7 Dec): "the balance due on the invoice never changes" - the Bal. Due of a line on an open invoice follows its job;
 * migration 037 brings the open invoices in line once. Also the trip sheets keep their column titles in view. Included by tests/run.php.
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\InvoiceService;

section('An open invoice follows the job balance');
fresh_db();
fresh_session();
Clock::fake('2026-12-07');
\App\Core\Config::set('app.one_invoice_per_job', true);
sign_in(make_user('Admin', 'p66-admin@example.com'));
call('GET', '/jobs/create');
call('POST', '/jobs', job_input(['job_number' => '200', 'customer_first_name' => 'Jose', 'customer_last_name' => 'Ruiz', 'grand_total' => '27500', 'deposit' => '7000', 'paid' => '12000', 'discount' => '2000']));
$job = (int) Database::fetchValue("SELECT id FROM jobs WHERE job_number = '200'");
check(number_format((float) Database::fetchValue('SELECT balance FROM jobs WHERE id = ?', [$job]), 2, '.', '') === '6500.00', 'the job starts at a 6,500.00 balance (20,500 - 12,000 - 2,000)');
$line = ['job_number' => '200', 'party' => 'Prime', 'customer' => 'Jose Ruiz', 'phone' => '', 'from' => 'A', 'to' => 'B', 'cf' => '100', 'rate' => '2', 'balance' => '6500', 'original' => '', 'remarks' => ''];
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', ['type' => 'DI', 'carrier' => 'KEN', 'driver' => 'Jose', 'invoice_date' => '2026-12-07', 'labor' => '100', 'lines' => [0 => $line, 1 => array_merge($line, ['job_number' => 'WALK-IN', 'customer' => 'Walk in', 'balance' => '50'])]]);
$inv = (int) Database::fetchValue('SELECT MAX(id) FROM invoices');
check($inv > 0 && count(InvoiceService::lines($inv)) === 2 && number_format((float) Database::fetchValue('SELECT total FROM invoices WHERE id = ?', [$inv]), 2, '.', '') === '6050.00', 'an invoice with job 200 (6,500) and a walk-in line (50): total 6,550 - 400 CF Pay - 100 labor = 6,050');
$fig = static fn (): array => Database::fetchOne('SELECT subtotal, total FROM invoices WHERE id = ?', [$inv]);

$edit = static function (array $o) use ($job): void {
    call('GET', '/jobs/' . $job . '/edit');
    call('POST', '/jobs/' . $job, job_input($o + ['job_number' => '200', 'customer_first_name' => 'Jose', 'customer_last_name' => 'Ruiz', 'grand_total' => '27500', 'deposit' => '7000', 'paid' => '12000', 'loaded_at' => (string) Database::fetchValue('SELECT updated_at FROM jobs WHERE id = ?', [$job])]));
};
$edit(['discount' => '4000', 'paid_at_delivery' => '4000']);
$lines = InvoiceService::lines($inv);
check(number_format((float) Database::fetchValue('SELECT balance FROM jobs WHERE id = ?', [$job]), 2, '.', '') === '500.00', "the client's example: discount 4,000 and paid at delivery 4,000 leave 500.00");
check(number_format((float) $lines[0]['balance'], 2, '.', '') === '500.00' && number_format((float) $lines[1]['balance'], 2, '.', '') === '50.00', 'the job line on the open invoice now shows 500.00; a line that is not a job is left alone');
check(number_format((float) $fig()['subtotal'], 2, '.', '') === '550.00' && number_format((float) $fig()['total'], 2, '.', '') === '50.00', 'the invoice subtotal (500 + 50) and total (550 - 400 CF Pay - 100 labor = 50) follow');
check(str_contains(plain(call('GET', '/invoices/' . $inv)->body()), '$500.00'), 'the invoice page shows it');
check(last_audit('invoice_updated') !== null && str_contains((string) last_audit('invoice_updated')['new_values'], 'a job balance changed'), 'the change is in the audit log');

$edit(['discount' => '4000', 'paid_at_delivery' => '4500']);
check(number_format((float) InvoiceService::lines($inv)[0]['balance'], 2, '.', '') === '0.00', 'paid in full: the invoice line goes to 0.00');

Database::execute("UPDATE invoices SET paid_on = '2026-12-07' WHERE id = ?", [$inv]);
$edit(['discount' => '0', 'paid_at_delivery' => '0']);
check(number_format((float) InvoiceService::lines($inv)[0]['balance'], 2, '.', '') === '0.00', 'a paid invoice is a record and is not changed any more');

section('Migration 037 brings open invoices in line once');
Database::execute("UPDATE invoices SET paid_on = NULL WHERE id = ?", [$inv]);
Database::execute("UPDATE invoice_lines SET balance = '6500.00' WHERE invoice_id = ? AND sort_order = 1", [$inv]);
$sql = (string) file_get_contents(BASE_PATH . '/database/migrations/037_open_invoice_lines_follow_job_balance.sql');
preg_match_all('/^UPDATE .*$/m', $sql, $m);
check(count($m[0]) === 3 && !preg_match('/\b(DROP|DELETE|ALTER)\b/i', $sql), 'it is three UPDATEs and drops or deletes nothing');
foreach ($m[0] as $statement) {
    Database::connect()->exec(rtrim($statement, ';'));
}
$jobBalance = number_format((float) Database::fetchValue('SELECT balance FROM jobs WHERE id = ?', [$job]), 2, '.', '');
check(number_format((float) InvoiceService::lines($inv)[0]['balance'], 2, '.', '') === $jobBalance, 'the open invoice line takes the job balance (' . $jobBalance . ')');
$f = $fig();
check(number_format((float) $f['subtotal'], 2, '.', '') === number_format((float) $jobBalance + 50, 2, '.', '') && number_format((float) $f['total'], 2, '.', '') === number_format((float) $jobBalance + 50 - 500, 2, '.', ''), 'and its subtotal and total are worked out again');

section('Trip sheets keep their column titles in view');
$t = call('GET', '/trips/create')->body();
check(str_contains($t, 'table-responsive jt-sticky-head'), 'the trip form table has a frozen header');
check(str_contains((string) file_get_contents(BASE_PATH . '/public/assets/css/app.css'), '.jt-sticky-head > table > thead th'), 'the style that freezes it is there');
