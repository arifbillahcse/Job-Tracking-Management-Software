<?php

declare(strict_types=1);

/**
 * v1.24.0: the Invoice / Driver and Invoice / Company pages, and typing an invoice by hand or changing the lines of a saved one.
 * Included by tests/run.php (after phase41.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\InvoiceService;

\App\Core\Config::set('app.one_invoice_per_job', false); // written for the rules before v1.51.0 (company invoices made from a carrier invoice)

section('Invoice / Driver and Invoice / Company: menu and lists');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p42-admin@example.com');
sign_in($admin);
$home = call('GET', '/dashboard')->body();
check(str_contains($home, 'Invoice / Carrier') && !str_contains($home, 'Invoice / Company') && !str_contains($home, 'Invoice / Driver') && str_contains($home, '/invoices/driver') && !str_contains($home, 'href="/invoices/company"'), 'the menu has one Invoice / Carrier item (v1.44.0)');
$job = mk_job(['job_number' => 'Z-1', 'status' => 'in_transit', 'carrier_name' => 'KEN', 'driver_name' => 'Dan', 'broker' => 'Prime', 'cf' => '10', 'carrier_rate' => '2.00', 'balance' => '50.00', 'loaded_date' => '2026-11-05']);
call('GET', '/invoices');
call('POST', '/invoices', ['carrier' => 'KEN', 'driver' => 'Dan']);
call('POST', '/invoices', ['company' => 'Prime']);
$page = call('GET', '/invoices/driver')->body();
check(str_contains($page, '>DI-1</a>') && !str_contains($page, '>CI-1</a>') && str_contains($page, 'New invoice') && !str_contains($page, 'id="inv-type"'), 'Invoice / Driver lists only driver invoices, has a New invoice button and no type box');
$page = call('GET', '/invoices/company')->body();
check(str_contains($page, '>CI-1</a>') && !str_contains($page, '>DI-1</a>') && str_contains($page, '/invoices/new?type=CI'), 'Invoice / Company lists only company invoices');
check(str_contains(call('GET', '/invoices')->body(), '>DI-1</a>') && str_contains(call('GET', '/invoices')->body(), '>CI-1</a>'), 'the list of all invoices still works');

section('Typing a driver invoice');
$form = call('GET', '/invoices/new', [], ['type' => 'DI'])->body();
check(str_contains($form, 'name="lines[0][job_number]"') && str_contains($form, 'id="inv-line-template"') && str_contains($form, 'name="driver"') && !str_contains($form, 'name="company"'), 'the DI form has a driver box and line rows');
$line = static fn (array $o = []): array => $o + ['job_number' => '1001', 'party' => 'Prime', 'customer' => 'Ann Lee', 'phone' => '555-0100', 'from' => 'Austin', 'to' => 'Denver', 'cf' => '900', 'rate' => '2.5', 'balance' => '2275.74', 'remarks' => 'fragile'];
$post = ['type' => 'DI', 'driver' => 'Joe', 'carrier' => 'KEN', 'invoice_date' => '2026-11-20', 'labor' => '0', 'pads' => '0', 'paid' => '', 'remarks' => 'typed', 'lines' => [0 => $line(), 1 => $line(['job_number' => '1002', 'cf' => '100', 'rate' => '3', 'balance' => '500', 'party' => 'Next'])]];
call('GET', '/invoices/new', [], ['type' => 'DI']);
$r = call('POST', '/invoices/new', $post);
$id = (int) Database::fetchValue("SELECT id FROM invoices WHERE type = 'DI' AND driver = 'Joe'");
$inv = InvoiceService::find($id);
check($r->status() === 302 && $inv !== null && InvoiceService::number($inv) === 'DI-2', 'it is saved with the next number (DI-2)');
check(number_format((float) $inv['subtotal'], 2, '.', '') === '2775.74' && number_format((float) $inv['carrier_fee'], 2, '.', '') === '2550.00' && number_format((float) $inv['total'], 2, '.', '') === '225.74' && number_format((float) $inv['total_cf'], 2, '.', '') === '1000.00', 'the server works out the fee (CF x Rate = 2250 + 300), the subtotal and the total (2775.74 - 2550.00 = 225.74)');
$saved = InvoiceService::lines($id);
check(count($saved) === 2 && $saved[0]['broker'] === 'Prime' && $saved[0]['driver'] === 'Joe' && $saved[0]['job_id'] === null && number_format((float) $saved[0]['fee'], 2, '.', '') === '2250.00', 'the lines are saved: company, the invoice driver, no job link, fee 2250.00');
check(str_contains(call('GET', '/invoices/' . $id)->body(), 'Ann Lee') && str_contains(call('GET', '/invoices/' . $id)->body(), 'Edit lines'), 'the invoice page shows it and has an Edit lines button');
check((int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'invoice_created' AND entity_id = " . $id) === 1, 'saving is audited');

section('A forged total and bad input');
$bad = $post;
$bad['total'] = '1';
$bad['subtotal'] = '1';
$bad['lines'][0]['fee'] = '9';
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $bad);
$latest = Database::fetchOne("SELECT * FROM invoices WHERE type = 'DI' ORDER BY seq DESC LIMIT 1");
check(number_format((float) $latest['total'], 2, '.', '') === '225.74' && number_format((float) $latest['subtotal'], 2, '.', '') === '2775.74', 'a total, subtotal or fee sent by the browser is ignored');
$count = static fn (): int => (int) Database::fetchValue('SELECT COUNT(*) FROM invoices');
$before = $count();
$try = static function (array $override, string $unused, string $label) use ($post, $count, $before): void {
    call('GET', '/invoices/new', [], ['type' => 'DI']);
    $r = call('POST', '/invoices/new', array_replace_recursive($post, $override));
    check($count() === $before && $r->status() === 302, 'refused, nothing saved: ' . $label);
};
$try(['driver' => '', 'carrier' => ''], '', 'no driver and no carrier');
$try(['invoice_date' => '2026-13-45'], '', 'a bad date');
$try(['lines' => [0 => ['cf' => 'abc']]], '', 'CF that is not a number');
$try(['lines' => [0 => ['cf' => '9999999', 'rate' => '9999999']]], '', 'a fee that is too large');
$try(['lines' => [0 => ['phone' => 'call me']]], '', 'a bad phone');
$try(['labor' => '1.234'], '', 'three decimals');
$none = $post;
$none['lines'] = [0 => $line(['job_number' => '', 'customer' => '', 'party' => '', 'phone' => '', 'from' => '', 'to' => '', 'cf' => '', 'rate' => '', 'balance' => '', 'remarks' => ''])];
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $none);
check($count() === $before, 'refused: no line at all');
$many = $post;
$many['lines'] = array_fill(0, InvoiceService::MAX_MANUAL_LINES + 1, $line());
call('GET', '/invoices/new', [], ['type' => 'DI']);
call('POST', '/invoices/new', $many);
check($count() === $before, 'refused: more than ' . InvoiceService::MAX_MANUAL_LINES . ' lines');
call('GET', '/invoices/new', [], ['type' => 'DI']);
$r = call('POST', '/invoices/new', ['type' => 'DI', 'driver' => 'Zed', 'carrier' => 'KEN', 'lines' => [0 => $line(['job_number' => 'NEG-1', 'customer' => 'Neg', 'cf' => '-5', 'rate' => '2', 'balance' => '-20'])]]);
$neg = Database::fetchOne("SELECT * FROM invoices WHERE driver = 'Zed'");
check($neg !== null && number_format((float) $neg['total'], 2, '.', '') === '-10.00', 'negative amounts are allowed (-20 - (-5 x 2) = -10) and an empty date means today');

section('Typing a company invoice');
call('GET', '/invoices/new', [], ['type' => 'CI']);
$r = call('POST', '/invoices/new', ['type' => 'CI', 'company' => 'Prime', 'invoice_date' => '2026-11-21', 'labor' => '10', 'pads' => '5', 'paid' => '-20', 'lines' => [0 => $line(['party' => 'Joe'])]]);
$ci = Database::fetchOne("SELECT * FROM invoices WHERE type = 'CI' AND seq = 2");
check($ci !== null && $ci['broker'] === 'Prime' && number_format((float) $ci['total'], 2, '.', '') === '-9.26', 'a company invoice is saved as CI-2 and Labor, Pads and Paid are used (2275.74 - 2250 - 10 - 5 - 20 = -9.26)');
$ciLines = InvoiceService::lines((int) $ci['id']);
check($ciLines[0]['broker'] === 'Prime' && $ciLines[0]['driver'] === 'Joe', 'its line holds the company and the driver of the line');

section('Edit lines of a saved invoice');
$page = call('GET', '/invoices/' . $id . '/edit')->body();
check(str_contains($page, 'value="1001"') && str_contains($page, 'Ann Lee') && str_contains($page, 'DI-2'), 'the edit page shows the saved lines');
$sjob = (int) Database::fetchValue("SELECT id FROM invoices WHERE type = 'DI' AND seq = 1");
$stmtLines = InvoiceService::lines($sjob);
$linked = (int) $stmtLines[0]['job_id'];
$statementEdit = [
    'driver' => 'Dan', 'carrier' => 'KEN', 'invoice_date' => '2026-11-28', 'labor' => '', 'pads' => '', 'paid' => '',
    'lines' => [0 => $line(['job_number' => 'Z-1', 'job_id' => (string) $linked, 'cf' => '10', 'rate' => '3', 'balance' => '50', 'party' => 'Prime']), 1 => $line(['job_number' => 'Z-9', 'job_id' => '999999', 'cf' => '1', 'rate' => '1', 'balance' => '1'])],
];
call('GET', '/invoices/' . $sjob . '/edit');
$r = call('POST', '/invoices/' . $sjob . '/lines', $statementEdit);
$after = InvoiceService::lines($sjob);
$edited = InvoiceService::find($sjob);
check($r->status() === 302 && InvoiceService::number($edited) === 'DI-1' && count($after) === 2, 'saving the lines keeps the number (DI-1) and now has 2 lines');
check((int) $after[0]['job_id'] === $linked && $after[1]['job_id'] === null, 'a line keeps its job link only when the job was already on this invoice; a job id typed by hand is dropped');
check(number_format((float) $edited['total'], 2, '.', '') === '20.00' && number_format((float) $edited['carrier_fee'], 2, '.', '') === '31.00', 'the total is worked out again (51 - 31 = 20)');
check(Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'invoice_updated' AND entity_id = " . $sjob) >= 1, 'the change is audited');
call('POST', '/invoices/' . $sjob . '/paid', ['paid_on' => '2026-11-28']);
call('GET', '/invoices/' . $sjob . '/edit');
call('POST', '/invoices/' . $sjob . '/lines', $statementEdit);
check(InvoiceService::status((array) InvoiceService::find($sjob)) === 'paid', 'a paid invoice stays paid after its lines are changed');

section('Voided invoices, permissions');
call('POST', '/invoices/' . $id . '/void', ['reason' => 'test']);
$beforeTotal = (string) InvoiceService::find($id)['total'];
call('GET', '/invoices/' . $id);
$r = call('POST', '/invoices/' . $id . '/lines', $statementEdit);
check((string) InvoiceService::find($id)['total'] === $beforeTotal && !str_contains(call('GET', '/invoices/' . $id)->body(), 'Edit lines'), 'a voided invoice cannot be changed and shows no Edit lines button');
check(call('GET', '/invoices/' . $id . '/edit')->status() === 302, 'its edit page sends you back');
check(call('GET', '/invoices/999999/edit')->status() === 404 && call('POST', '/invoices/999999/lines', $statementEdit)->status() === 404, 'an unknown invoice is a 404');

$staff = make_user('Staff', 'p42-staff@example.com');
sign_in($staff);
foreach ([['GET', '/invoices/new'], ['POST', '/invoices/new'], ['GET', '/invoices/' . $sjob . '/edit'], ['POST', '/invoices/' . $sjob . '/lines']] as [$m, $path]) {
    check(call($m, $path, $m === 'POST' ? $statementEdit : [])->status() === 403, 'Staff get 403 on ' . $m . ' ' . $path);
}
check(call('GET', '/invoices/driver')->status() === 403 && call('GET', '/invoices/company')->status() === 403, 'and on the two lists');
sign_in($admin);

section('Invoice search also looks in the lines');
check(InvoiceService::search(['q' => 'ann lee'], 10, 0)['total'] >= 1 && InvoiceService::search(['q' => '555-0100'], 10, 0)['total'] >= 1 && InvoiceService::search(['q' => '1002'], 10, 0)['total'] >= 1, 'a customer, a phone or a job # finds the invoice');
check(InvoiceService::search(['q' => 'no-such-customer'], 10, 0)['total'] === 0 && InvoiceService::search(['q' => '%'], 10, 0)['total'] === 0, 'and % is not a wildcard');
\App\Core\Config::set('app.one_invoice_per_job', true);
