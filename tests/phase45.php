<?php

declare(strict_types=1);

/**
 * v1.27.0: the rate of an invoice line keeps 4 decimals (like the old application), so a rate such as 3.125 is exact, can be typed, shown,
 * exported and edited without changing the fee. Included by tests/run.php (after phase44's slot, phase43.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\InvoiceService;

section('Rate with 4 decimals: reading and working out');
check(InvoiceService::parseRate('3.125')['tt'] === 31250 && InvoiceService::parseRate('2.5')['tt'] === 25000 && InvoiceService::parseRate('3.1250')['tt'] === 31250 && InvoiceService::parseRate('-0.0001')['tt'] === -1 && InvoiceService::parseRate('')['value'] === '', 'a rate is read in ten-thousandths (3.125 = 31250, -0.0001 = -1, empty = none)');
foreach (['3.12345', 'abc', '1,5', '123456', '1.'] as $bad) {
    check(InvoiceService::parseRate($bad)['error'] !== null, 'refused as a rate: ' . $bad);
}
check(InvoiceService::feeCents(80000, 31250) === 250000 && InvoiceService::feeCents(90000, 25000) === 225000 && InvoiceService::feeCents(1, 5000) === 1 && InvoiceService::feeCents(-100, 5000) === -50 && InvoiceService::feeCents(0, 31250) === 0, 'fee = CF x rate in whole cents (800 x 3.125 = 2500.00; rounded half up)');
check(InvoiceService::rateText('3.1250') === '3.125' && InvoiceService::rateText('2.5000') === '2.50' && InvoiceService::rateText('2') === '2.00' && InvoiceService::rateText('0.3333') === '0.3333' && InvoiceService::rateText(null) === '' && InvoiceService::rateMoney('3.1250') === '$3.125' && InvoiceService::rateMoney('-2') === '-$2.00', 'a rate is shown with the decimals it has, at least 2');

section('Rate with 4 decimals: typed invoice, edit, show and export');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p45-admin@example.com');
sign_in($admin);
$line = static fn (array $o = []): array => $o + ['job_number' => '4001', 'party' => 'Prime', 'customer' => 'Ann Lee', 'phone' => '', 'from' => 'A', 'to' => 'B', 'cf' => '800', 'rate' => '3.125', 'balance' => '3000', 'remarks' => ''];
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', ['type' => 'DI', 'driver' => 'Joe', 'carrier' => 'KEN', 'invoice_date' => '2026-11-20', 'lines' => [0 => $line(), 1 => $line(['job_number' => '4002', 'rate' => '2.5', 'cf' => '100', 'balance' => '300'])]]);
$id = (int) Database::fetchValue("SELECT id FROM invoices WHERE driver = 'Joe'");
$inv = InvoiceService::find($id);
check($inv !== null && number_format((float) $inv['carrier_fee'], 2, '.', '') === '2750.00' && number_format((float) $inv['total'], 2, '.', '') === '550.00', 'CF Pay is exact: 800 x 3.125 + 100 x 2.5 = 2750.00, total 3300 - 2750 = 550.00');
$saved = InvoiceService::lines($id);
check(number_format((float) $saved[0]['rate'], 4, '.', '') === '3.1250' && number_format((float) $saved[0]['fee'], 2, '.', '') === '2500.00', 'the line keeps its rate as 3.1250 and its fee as 2500.00');
$show = call('GET', '/invoices/' . $id)->body();
check(str_contains($show, '$3.125') && str_contains($show, '$2.50'), 'the invoice shows $3.125 and $2.50');
$edit = call('GET', '/invoices/' . $id . '/edit')->body();
check(str_contains($edit, 'value="3.125"') && str_contains($edit, 'value="2.50"'), 'the edit page shows 3.125 and 2.50');

// Edit the lines without touching the rate: nothing changes.
$post = ['driver' => 'Joe', 'carrier' => '', 'invoice_date' => '2026-11-20', 'labor' => '', 'pads' => '', 'paid' => '', 'lines' => [0 => $line(), 1 => $line(['job_number' => '4002', 'rate' => '2.50', 'cf' => '100', 'balance' => '300'])]];
call('GET', '/invoices/' . $id . '/edit');
call('POST', '/invoices/' . $id . '/lines', $post);
$after = InvoiceService::find($id);
check(number_format((float) $after['total'], 2, '.', '') === '550.00' && number_format((float) $after['carrier_fee'], 2, '.', '') === '2750.00', 'saving the lines again keeps the total at 550.00');
call('GET', '/invoices/' . $id . '/edit');
call('POST', '/invoices/' . $id . '/lines', ['lines' => [0 => $line(['rate' => '3.12345'])]] + $post);
check(number_format((float) InvoiceService::find($id)['total'], 2, '.', '') === '550.00', 'five decimals are refused and nothing changes');

$csv = call('GET', '/invoices/export', [], ['kind' => 'lines'])->content();
check(str_contains($csv, ',3.125,') && str_contains($csv, ',2.50,'), 'the lines CSV has the rate as 3.125 and 2.50');

section('Rate with 4 decimals: an imported invoice can be edited without changing its fee');
$old = [
    'companies' => [], 'drivers' => [], 'exact' => true,
    'invoices' => [[
        'type' => 'DI', 'seq' => 900, 'party' => 'Joe', 'date' => '2026-11-10', 'paid' => '', 'paid_date' => '', 'labor' => '0', 'pads' => '0', 'remarks' => '', 'total' => '', 'subtotal' => '', 'fee' => '',
        'lines' => [['job_number' => '5001', 'other' => 'Prime', 'customer' => 'Cy Poe', 'phone' => '', 'from' => 'A', 'to' => 'B', 'cf' => '900', 'rate' => '3.1250', 'balance' => '3000', 'new_balance' => '0', 'remarks' => '']],
    ]],
];
$r = \App\Services\OldData\OldDataImporter::run($old, true);
$imp = Database::fetchOne("SELECT id, total, carrier_fee FROM invoices WHERE type = 'DI' AND seq = 900");
check($imp !== null && number_format((float) $imp['carrier_fee'], 2, '.', '') === '2812.50' && number_format((float) InvoiceService::lines((int) $imp['id'])[0]['rate'], 4, '.', '') === '3.1250', 'the import keeps 3.1250 and the fee 2812.50 (900 x 3.125)');
call('GET', '/invoices/' . $imp['id'] . '/edit');
$rows = InvoiceService::lines((int) $imp['id']);
$editPost = ['driver' => 'Joe', 'invoice_date' => '2026-11-10', 'lines' => [0 => $line(['job_number' => '5001', 'cf' => '900', 'rate' => InvoiceService::rateText($rows[0]['rate']), 'balance' => '3000', 'party' => 'Prime', 'customer' => 'Cy Poe'])]];
call('POST', '/invoices/' . $imp['id'] . '/lines', $editPost);
$saved = Database::fetchOne('SELECT total, carrier_fee FROM invoices WHERE id = ?', [(int) $imp['id']]);
check(number_format((float) $saved['carrier_fee'], 2, '.', '') === '2812.50' && number_format((float) $saved['total'], 2, '.', '') === '187.50', 'editing it and saving leaves the fee at 2812.50 (it was 2812.50 before, not 2817.00 as 3.13 would give)');
