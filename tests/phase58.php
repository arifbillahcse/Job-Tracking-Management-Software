<?php

declare(strict_types=1);

/**
 * v1.42.0: typed invoice lines (Invoice / Driver and Invoice / Company forms) are linked to their job by the job number, so the job page lists
 * the invoice and the invoice line opens the job. Included by tests/run.php (after phase57.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\DeployCheck;
use App\Services\InvoiceService;

section('Typed invoice lines: linked to their job');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
sign_in(make_user('Admin', 'p58-admin@example.com'));
$j1 = mk_job(['job_number' => 'TL-100']);
$j2 = mk_job(['job_number' => 'TL-200']);
$line = static fn (string $no): array => ['job_number' => $no, 'party' => 'Prime', 'customer' => 'Ann Lee', 'phone' => '555-0100', 'from' => 'Austin', 'to' => 'Denver', 'cf' => '100', 'rate' => '2', 'balance' => '500', 'original' => '', 'remarks' => ''];
$post = ['type' => 'DI', 'driver' => 'Joe', 'carrier' => 'KEN', 'invoice_date' => '2026-11-20', 'labor' => '0', 'pads' => '0', 'paid' => '', 'remarks' => '', 'lines' => [0 => $line(' tl-100 '), 1 => $line('NOT-A-JOB'), 2 => $line('TL-300')]];
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $post);
$inv = (int) Database::fetchValue("SELECT id FROM invoices WHERE type = 'DI' AND driver = 'Joe'");
$lineJob = static fn (string $no): ?int => ($v = Database::fetchValue('SELECT job_id FROM invoice_lines WHERE invoice_id = ? AND job_number = ?', [$inv, $no])) === null ? null : (int) $v;
check($inv > 0 && $lineJob('tl-100') === $j1, 'a typed job number that is a job links the line to it (case and spaces ignored)');
check($lineJob('NOT-A-JOB') === null, 'a number that is not a job leaves the line unlinked');
check(str_contains(call('GET', "/jobs/{$j1}")->body(), 'href="/invoices/' . $inv . '"'), 'the job page lists the typed invoice');
check(str_contains(call('GET', "/invoices/{$inv}")->body(), 'href="/jobs/' . $j1 . '"'), 'the invoice line opens the job');

section('Typed invoice lines: later jobs, edits, old lines');
call('GET', '/jobs/create');
call('POST', '/jobs', job_input(['job_number' => 'TL-300']));
$j3 = (int) Database::fetchValue("SELECT id FROM jobs WHERE job_number = 'TL-300'");
check($j3 > 0 && $lineJob('TL-300') === $j3, 'a job added later with a number already typed on an invoice is linked to that line');
$edit = $post;
$edit['lines'] = [0 => $line('TL-200')];
call('GET', "/invoices/{$inv}/edit");
call('POST', "/invoices/{$inv}/lines", $edit);
check($lineJob('TL-200') === $j2 && InvoiceService::forJob($j1) === [], 'editing the invoice re-links its lines to the numbers now typed');
Database::execute('UPDATE invoice_lines SET job_id = NULL WHERE invoice_id = ?', [$inv]);
$rows = array_column(DeployCheck::run(), null, 'label');
check(($rows['Invoice lines whose job number is a job but not linked to it']['level'] ?? '') === 'warn', 'verify warns about a line whose number is a job but is not linked');
$sql = (string) file_get_contents(BASE_PATH . '/database/migrations/034_invoice_line_job_link.sql');
preg_match('/^UPDATE invoice_lines.*$/m', $sql, $m);
Database::connect()->exec(rtrim($m[0], ';'));
check($lineJob('TL-200') === $j2, 'the migration fills the link on lines typed before this version');
$rows = array_column(DeployCheck::run(), null, 'label');
check(($rows['Invoice lines whose job number is a job but not linked to it']['level'] ?? '') === 'ok', 'after that the check is ok');
