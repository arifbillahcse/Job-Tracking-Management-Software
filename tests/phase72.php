<?php

declare(strict_types=1);

/**
 * v1.59.0 (client, on DI-10: "when I add a line it doesn't copy the information. I want it copied automatically, except the CF"):
 * saving a carrier invoice fills every empty box of a line from its job (company, customer, phone, from, to, Bal. Due, Rate), never the CF.
 * Included by tests/run.php (after phase71.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\InvoiceService;

section('Invoice / Carrier: a line is filled from its job when saved (except the CF)');
fresh_db();
fresh_session();
Clock::fake('2026-12-10');
\App\Core\Config::set('app.one_invoice_per_job', true);
set_carriers("BH Relocation inc");
sign_in(make_user('Admin', 'p72-admin@example.com'));
mk_job(['job_number' => 'A1677673', 'status' => 'staged', 'carrier_name' => 'BH Relocation inc', 'driver_name' => 'Kenth', 'broker' => 'Prime Relocation', 'customer_first_name' => 'Estelle', 'customer_last_name' => 'Doyle', 'customer_phone' => '18438705047', 'from_location' => 'LA', 'to_location' => 'SC', 'cf' => '300', 'carrier_rate' => '2', 'balance' => '1063.44']);
mk_job(['job_number' => '1652780', 'status' => 'staged', 'carrier_name' => 'BH Relocation inc', 'driver_name' => 'Kenth', 'broker' => 'Top Nation', 'customer_first_name' => 'Ken', 'customer_last_name' => 'Ray', 'customer_phone' => '5550100', 'from_location' => 'GA', 'to_location' => 'NY', 'cf' => '450', 'carrier_rate' => '2.5', 'balance' => '800']);
$typed = ['job_number' => 'A1677673', 'party' => 'Prime Relocation', 'customer' => 'Estelle Doyle', 'phone' => '18438705047', 'from' => 'LA', 'to' => 'SC', 'cf' => '300', 'rate' => '2', 'balance' => '1063.44', 'original' => '', 'remarks' => ''];
$bare = ['job_number' => '1652780', 'party' => '', 'customer' => '', 'phone' => '', 'from' => '', 'to' => '', 'cf' => '', 'rate' => '', 'balance' => '', 'original' => '', 'remarks' => ''];
$head = ['carrier' => 'BH Relocation inc', 'driver' => 'Kenth', 'invoice_date' => '2026-12-10'];

$di = InvoiceService::saveManual(null, 'DI', $head + ['lines' => [0 => $typed]]);
check($di['ok'] === true, 'DI-1 is saved with its first job');
call('GET', '/invoices/' . $di['id'] . '/edit');
call('POST', '/invoices/' . $di['id'] . '/lines', $head + ['lines' => [0 => $typed, 1 => $bare]]);
$l = Database::fetchOne('SELECT * FROM invoice_lines WHERE invoice_id = ? AND job_number = ?', [$di['id'], '1652780']);
check($l !== null && $l['broker'] === 'Top Nation' && $l['customer'] === 'Ken Ray' && $l['phone'] === '5550100' && $l['from_location'] === 'GA' && $l['to_location'] === 'NY', 'a line added with only its Job # gets the company, customer, phone, from and to of the job');
check($l !== null && (float) $l['balance'] === 800.0 && (float) $l['rate'] === 2.5, 'and its Bal. Due and Rate');
check($l !== null && $l['cf'] === null, 'but not the CF (typed by you)');

$own = ['job_number' => '1652780', 'party' => 'Typed Co', 'customer' => '', 'phone' => '', 'from' => '', 'to' => 'Typed City', 'cf' => '200', 'rate' => '3', 'balance' => '', 'original' => '', 'remarks' => ''];
call('GET', '/invoices/' . $di['id'] . '/edit');
call('POST', '/invoices/' . $di['id'] . '/lines', $head + ['lines' => [0 => $typed, 1 => $own]]);
$l = Database::fetchOne('SELECT * FROM invoice_lines WHERE invoice_id = ? AND job_number = ?', [$di['id'], '1652780']);
check($l['broker'] === 'Typed Co' && $l['to_location'] === 'Typed City' && (float) $l['rate'] === 3.0 && (float) $l['cf'] === 200.0 && $l['customer'] === 'Ken Ray' && (float) $l['balance'] === 800.0, 'what you typed is kept; only the empty boxes are filled');
$js = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');
check(str_contains($js, 'Could not fill the line just now'), 'the page says so when it cannot fill a line, instead of staying silent');
