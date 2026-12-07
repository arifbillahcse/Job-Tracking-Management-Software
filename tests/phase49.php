<?php

declare(strict_types=1);

/**
 * v1.32.0 (Phase 3 of the client's sheets): the "Original" amount on a closing-sheet (invoice) line. Included by tests/run.php (after phase48.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\InvoiceService;

\App\Core\Config::set('app.one_invoice_per_job', false); // written for the rules before v1.51.0 (company invoices made from a carrier invoice)

section('Original on an invoice line');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p49-admin@example.com');
sign_in($admin);
$line = static fn (array $o = []): array => $o + ['job_number' => '6001', 'party' => 'Prime', 'customer' => 'Ann Lee', 'phone' => '', 'from' => 'A', 'to' => 'B', 'cf' => '100', 'rate' => '2', 'balance' => '500', 'original' => '', 'remarks' => ''];
$make = static function (array $lines, string $driver = 'Joe'): int {
    call('GET', '/invoices/new', [], ['type' => 'DI']);
    call('POST', '/invoices/new', ['type' => 'DI', 'driver' => $driver, 'carrier' => 'KEN', 'invoice_date' => '2026-11-20', 'lines' => $lines]);
    return (int) Database::fetchValue('SELECT MAX(id) FROM invoices');
};
$form = call('GET', '/invoices/new', [], ['type' => 'DI'])->body();
check(str_contains($form, 'name="lines[0][original]"') && str_contains($form, 'aria-label="Original"') && str_contains($form, '>Original<'), 'the typed-invoice form has an Original box on every line');

$id = $make([0 => $line(['original' => '650.50']), 1 => $line(['job_number' => '6002', 'balance' => '300', 'original' => '-20'])]);
$saved = InvoiceService::lines($id);
check(number_format((float) $saved[0]['original'], 2, '.', '') === '650.50' && number_format((float) $saved[1]['original'], 2, '.', '') === '-20.00', 'Original is saved on the line (a minus is allowed)');
$inv = InvoiceService::find($id);
check(number_format((float) $inv['subtotal'], 2, '.', '') === '800.00' && number_format((float) $inv['total'], 2, '.', '') === '400.00', 'it is not part of any sum (subtotal 800.00, total 800 - 400 fee = 400.00)');
$show = call('GET', '/invoices/' . $id)->body();
$flat = trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', $show) ?? '') ?? '');
check(str_contains($flat, 'Bal. Due Original Remarks') && str_contains($flat, '$650.50') && str_contains($flat, '-$20.00'), 'the invoice shows an Original column beside Bal. Due');
check(str_contains($flat, 'TOTALS') && str_contains($flat, '$630.50'), 'and its total in the TOTALS row (650.50 - 20.00 = 630.50)');

$none = $make([0 => $line(['job_number' => '6003'])], 'Dan');
$flat2 = trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', call('GET', '/invoices/' . $none)->body()) ?? '') ?? '');
check(!str_contains($flat2, 'Original'), 'an invoice with no Original on any line shows no such column');
check(InvoiceService::lines($none)[0]['original'] === null, 'an empty Original is stored as nothing');

$edit = call('GET', '/invoices/' . $id . '/edit')->body();
check(preg_match('~name="lines\[0\]\[original\]" value="650(\.50|\.5)?"~', $edit) === 1, 'the edit page shows the saved Original');
call('GET', '/invoices/' . $id . '/edit');
call('POST', '/invoices/' . $id . '/lines', ['driver' => 'Joe', 'carrier' => 'KEN', 'invoice_date' => '2026-11-20', 'lines' => [0 => $line(['original' => '700']), 1 => $line(['job_number' => '6002', 'balance' => '300', 'original' => ''])]]);
$after = InvoiceService::lines($id);
check(number_format((float) $after[0]['original'], 2, '.', '') === '700.00' && $after[1]['original'] === null, 'Edit lines changes and clears an Original');

foreach ([['abc', 'not a number'], ['1.234', 'three decimals'], ['12345678', 'too many digits']] as [$bad, $label]) {
    call('GET', '/invoices/' . $id . '/edit');
    call('POST', '/invoices/' . $id . '/lines', ['driver' => 'Joe', 'carrier' => 'KEN', 'invoice_date' => '2026-11-20', 'lines' => [0 => $line(['original' => $bad])]]);
    check(number_format((float) InvoiceService::lines($id)[0]['original'], 2, '.', '') === '700.00', 'refused, nothing changed: Original ' . $label);
}

section('Original: company invoices, export, import');
Database::execute("UPDATE invoice_lines SET original = '700.00' WHERE invoice_id = ?", [$id]);
call('GET', '/invoices/' . $id);
call('POST', '/invoices/' . $id . '/company-invoices');
$ci = Database::fetchOne("SELECT id FROM invoices WHERE type = 'CI' ORDER BY id DESC LIMIT 1");
check($ci !== null && number_format((float) InvoiceService::lines((int) $ci['id'])[0]['original'], 2, '.', '') === '700.00', 'a company invoice made from it keeps the line\'s Original');
$csv = call('GET', '/invoices/export', [], ['kind' => 'lines'])->content();
check(str_contains($csv, '"Bal. Due",Original,Remarks') && str_contains($csv, ',700.00,'), 'the lines CSV has an Original column');
$old = [
    'companies' => [], 'drivers' => [], 'exact' => true,
    'invoices' => [[
        'type' => 'DI', 'seq' => 950, 'party' => 'Joe', 'date' => '2026-11-10', 'paid' => '', 'paid_date' => '', 'labor' => '0', 'pads' => '0', 'remarks' => '', 'total' => '', 'subtotal' => '', 'fee' => '',
        'lines' => [
            ['job_number' => '7001', 'other' => 'Prime', 'customer' => 'Cy', 'phone' => '', 'from' => 'A', 'to' => 'B', 'cf' => '10', 'rate' => '2', 'balance' => '100', 'new_balance' => '95.5', 'remarks' => 'x'],
            ['job_number' => '7002', 'other' => 'Prime', 'customer' => 'Di', 'phone' => '', 'from' => 'A', 'to' => 'B', 'cf' => '10', 'rate' => '2', 'balance' => '100', 'new_balance' => '0', 'remarks' => ''],
        ],
    ]],
];
\App\Services\OldData\OldDataImporter::run($old, true);
$imp = Database::fetchOne("SELECT id FROM invoices WHERE type = 'DI' AND seq = 950");
$il = InvoiceService::lines((int) $imp['id']);
check(number_format((float) $il[0]['original'], 2, '.', '') === '95.50' && $il[1]['original'] === null && $il[0]['remarks'] === 'x', 'an imported old "New Bal." becomes Original (a 0 stays empty) and the remarks are untouched');
\App\Core\Config::set('app.one_invoice_per_job', true);
