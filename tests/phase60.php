<?php

declare(strict_types=1);

/**
 * v1.44.0 (client chat): one invoice menu, Invoice / Carrier (the DI form); Carrier Statement and Invoice / Company are off the menu (their
 * pages still work); Carriers / Companies is called Carriers; the carrier and the driver of an invoice are required; a Job # fills the rest of
 * the line (the lookup below); a job can be on an invoice only once. Included by tests/run.php (after phase59.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\InvoiceService;

section('Invoice / Carrier: menu and names');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p60-admin@example.com');
sign_in($admin);
$menu = call('GET', '/dashboard')->body();
check(str_contains($menu, '<span>Invoice / Carrier</span>') && str_contains($menu, 'href="/invoices/driver"'), 'the menu has Invoice / Carrier (the DI form)');
check(!str_contains($menu, 'Invoice / Driver') && !str_contains($menu, 'Invoice / Company') && !str_contains($menu, 'Carrier Statement'), 'Invoice / Driver, Invoice / Company and Carrier Statement are off the menu');
check(str_contains($menu, '<span>Carriers</span>') && !str_contains($menu, 'Carriers / Companies'), 'Carriers / Companies is called Carriers');
check(call('GET', '/jobs/statement')->status() === 200 && call('GET', '/invoices/company')->status() === 200, 'the old pages still open (nothing is deleted)');
check(str_contains(call('GET', '/invoices/driver')->body(), 'Invoice / Carrier'), 'the list is called Invoice / Carrier');
$form = call('GET', '/invoices/new', [], ['type' => 'DI'])->body();
check(str_contains($form, 'New carrier invoice') && str_contains($form, 'data-job-lookup="/invoices/job-lookup"') && str_contains($form, 'data-job-number') && str_contains($form, 'data-job-note'), 'the form is a new carrier invoice and its Job # boxes look the job up');
check(!str_contains($form, 'data-invoice-errors'), 'no error box when nothing went wrong');
check(preg_match('~for="f-carrier">Carrier <span class="text-danger"~', $form) === 1, 'the carrier is marked as required');

section('Invoice / Carrier: a Job # fills the line');
$job = mk_job(['job_number' => 'AP-77', 'status' => 'staged', 'customer_first_name' => 'Ann', 'customer_last_name' => 'Lee', 'customer_phone' => '555-0100',
    'from_location' => 'Austin, TX', 'to_location' => 'Denver, CO', 'broker' => 'Prime Co', 'carrier_name' => 'KEN', 'driver_name' => 'Joe', 'balance' => '1500', 'cf' => '800', 'carrier_rate' => '2.5']);
$r = call('GET', '/invoices/job-lookup', [], ['number' => ' ap-77 ']);
$data = json_decode($r->body(), true);
check($r->status() === 200 && is_array($data) && $data['found'] === true && $data['job_id'] === $job, 'the lookup finds the job by its number (any case, spaces trimmed)');
check($data['company'] === 'Prime Co' && $data['customer'] === 'Ann Lee' && $data['phone'] === '555-0100' && $data['from'] === 'Austin, TX' && $data['to'] === 'Denver, CO' && $data['balance'] === '1500.00', 'it gives the company, customer, phone, from, to and balance');
check($data['carrier'] === 'KEN' && $data['driver'] === 'Joe' && $data['cf'] === '800.00' && $data['rate'] !== '' && $data['invoices'] === [], 'and the carrier, driver, CF and rate, and no invoice yet');
check(json_decode(call('GET', '/invoices/job-lookup', [], ['number' => 'NOPE'])->body(), true) === ['found' => false], 'an unknown number says not found');
check(json_decode(call('GET', '/invoices/job-lookup', [], ['number' => ''])->body(), true) === ['found' => false], 'an empty number says not found');

$line = static fn (array $o = []): array => $o + ['job_number' => 'AP-77', 'party' => 'Prime Co', 'customer' => 'Ann Lee', 'phone' => '555-0100', 'from' => 'Austin, TX', 'to' => 'Denver, CO', 'cf' => '800', 'rate' => '2', 'balance' => '1500', 'original' => '', 'remarks' => ''];
$count = static fn (): int => (int) Database::fetchValue('SELECT COUNT(*) FROM invoices');
$shown = static fn (): string => plain(call('GET', '/invoices/new', [], ['type' => 'DI'])->body()); // errors are shown on the form after the redirect

section('Invoice / Carrier: carrier and driver required, a job only once');
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', ['type' => 'DI', 'driver' => 'Joe', 'carrier' => '', 'invoice_date' => '2026-11-20', 'lines' => [0 => $line()]]);
check($count() === 0 && str_contains($shown(), 'Enter the carrier of this invoice.'), 'no carrier: refused, nothing saved');
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', ['type' => 'DI', 'driver' => '', 'carrier' => 'KEN', 'invoice_date' => '2026-11-20', 'lines' => [0 => $line()]]);
check($count() === 0 && str_contains($shown(), 'Enter the driver of this invoice.'), 'no driver: refused, nothing saved');
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', ['type' => 'DI', 'driver' => 'Joe', 'carrier' => 'KEN', 'invoice_date' => '2026-11-20', 'lines' => [0 => $line(), 1 => $line(['job_number' => 'ap-77 '])]]);
check($count() === 0 && str_contains($shown(), 'Line 2: job ap-77 is already on line 1 of this invoice. A job can be on an invoice only once.'), 'the same Job # twice on one invoice: refused (any case)');
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', ['type' => 'DI', 'driver' => 'Joe', 'carrier' => 'KEN', 'invoice_date' => '2026-11-20', 'lines' => [0 => $line(), 1 => $line(['job_number' => '', 'customer' => 'Walk-in'])]]);
$id = (int) Database::fetchValue('SELECT MAX(id) FROM invoices');
$saved = Database::fetchOne('SELECT * FROM invoices WHERE id = ?', [$id]);
check($count() === 1 && $saved['type'] === 'DI' && (int) $saved['seq'] === 1 && $saved['carrier'] === 'KEN', 'with both it is saved as DI-1, numbered as before');
check((int) InvoiceService::lines($id)[0]['job_id'] === $job, 'the line is linked to its job');
check(json_decode(call('GET', '/invoices/job-lookup', [], ['number' => 'AP-77'])->body(), true)['invoices'] === ['DI-1'], 'the lookup now says the job is already on DI-1');
check(json_decode(call('GET', '/invoices/job-lookup', [], ['number' => 'AP-77', 'invoice' => (string) $id])->body(), true)['invoices'] === [], 'but not while editing DI-1 itself');
check(str_contains(call('GET', '/invoices/' . $id . '/edit')->body(), 'data-invoice-id="' . $id . '"'), 'the edit form tells the lookup which invoice it is');

section('Invoice / Carrier: who may look a job up');
make_role('Viewer60', ['dashboard.view', 'invoices.view']);
sign_in(make_user('Viewer60', 'p60-viewer@example.com'));
check(call('GET', '/invoices/job-lookup', [], ['number' => 'AP-77'])->status() === 403, 'a role that may only see invoices cannot use the lookup');
