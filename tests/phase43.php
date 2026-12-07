<?php

declare(strict_types=1);

/**
 * v1.25.0: the invoice list like the old application's (Subtotal, row buttons, Company / Driver / customer / phone filters, totals panel, PDF),
 * Companies phone search and City column, the logo in the menu, and dates shown as MM-DD-YYYY. Included by tests/run.php (after phase42.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\CompanyLogo;
use App\Services\CompanyService;
use App\Services\InvoiceService;

\App\Core\Config::set('app.one_invoice_per_job', false); // written for the rules before v1.51.0 (company invoices made from a carrier invoice)

section('Invoice list: Subtotal, row buttons, totals panel');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p43-admin@example.com');
sign_in($admin);
$line = static fn (array $o = []): array => $o + ['job_number' => '2001', 'party' => 'Prime', 'customer' => 'Ann Lee', 'phone' => '555-0100', 'from' => 'Austin', 'to' => 'Denver', 'cf' => '100', 'rate' => '2', 'balance' => '500', 'remarks' => ''];
$mk = static function (string $type, array $o) use ($line): int {
    call('GET', '/invoices/new', [], ['type' => $type]);
    call('POST', '/invoices/new', $o + ['type' => $type, 'invoice_date' => '2026-11-20']);
    return (int) Database::fetchValue('SELECT MAX(id) FROM invoices');
};
$di1 = $mk('DI', ['driver' => 'Joe', 'carrier' => 'KEN', 'lines' => [0 => $line(), 1 => $line(['job_number' => '2002', 'customer' => 'Bob Ray', 'phone' => '777-0200', 'party' => 'Next', 'balance' => '300'])]]);
$di2 = $mk('DI', ['driver' => 'Dan', 'carrier' => 'KEN', 'lines' => [0 => $line(['job_number' => '2003', 'customer' => 'Cy Poe', 'phone' => '888-0300', 'party' => 'Prime', 'balance' => '100'])]]);
$ci1 = $mk('CI', ['company' => 'Prime', 'lines' => [0 => $line(['party' => 'Joe'])]]);
check($di1 > 0 && $di2 > 0 && $ci1 > 0, 'three invoices to look at');

$page = call('GET', '/invoices/driver')->body();
check(str_contains($page, '>Subtotal<') && str_contains($page, '$800.00') && str_contains($page, '$400.00'), 'the list has a Subtotal column (800.00 and 100 + ... for each invoice)');
check(substr_count($page, '>View</a>') === 2 && substr_count($page, '>PDF</a>') === 2 && substr_count($page, '>Edit</a>') === 2 && substr_count($page, '>Company invoices</button>') === 2, 'every driver invoice row has View, PDF, Edit and Company invoices');
check(str_contains($page, '?print=1') && str_contains($page, 'target="_blank"'), 'PDF opens the print version in a new window');
$co = call('GET', '/invoices/company')->body();
check(substr_count($co, '>View</a>') === 1 && !str_contains($co, '>Company invoices</button>'), 'a company invoice row has no Company invoices button');
check(str_contains($page, 'Show totals (2)') && str_contains($page, 'Total (not voided)'), 'a "Show totals" panel lists the 2 invoices with their total');
$body = call('GET', '/invoices/' . $di1, [], ['print' => '1'])->body();
check(str_contains($body, 'data-autoprint'), '?print=1 asks the page to open the print window');
check(!str_contains(call('GET', '/invoices/' . $di1)->body(), 'data-autoprint'), 'without it, the invoice just opens');

section('Invoice list: Company, Driver, customer and phone filters');
$q = static fn (array $f, string $path = '/invoices'): string => call('GET', $path, [], $f)->body();
$shows = static fn (string $html, string $n): bool => str_contains($html, '>' . $n . '</a>');
$p = $q(['driver' => 'Joe']);
check($shows($p, 'DI-1') && !$shows($p, 'DI-2') && $shows($p, 'CI-1'), 'Driver = Joe: DI-1, and the company invoice whose line is Joe\'s, not DI-2');
$p = $q(['company' => 'Next']);
check($shows($p, 'DI-1') && !$shows($p, 'DI-2') && !$shows($p, 'CI-1'), 'Company = Next: only the invoice with a Next line');
$p = $q(['company' => 'prime']);
check($shows($p, 'DI-1') && $shows($p, 'DI-2') && $shows($p, 'CI-1'), 'Company = prime (letter case does not matter): all three have a Prime line');
$p = $q(['company' => 'NEXT']);
check($shows($p, 'DI-1') && !$shows($p, 'DI-2'), 'Company = NEXT finds the Next line whatever the letter case');
$p = $q(['customer' => 'bob']);
check($shows($p, 'DI-1') && !$shows($p, 'DI-2') && !$shows($p, 'CI-1'), 'Customer = bob');
$p = $q(['phone' => '888']);
check($shows($p, 'DI-2') && !$shows($p, 'DI-1'), 'Phone = 888');
check(!$shows($q(['customer' => '%']), 'DI-1') && !$shows($q(['phone' => '_']), 'DI-1'), '% and _ are not wildcards');
check($shows($q(['driver' => 'Joe'], '/invoices/driver'), 'DI-1') && !$shows($q(['driver' => 'Joe'], '/invoices/driver'), 'CI-1'), 'the filter works on Invoice / Driver and keeps the type');
$p = call('GET', '/invoices/company')->body();
check(str_contains($p, '<option value="Joe"') && str_contains($p, '<option value="Prime"') && str_contains($p, 'name="customer"') && str_contains($p, 'name="phone"'), 'the Company and Driver drop-downs list the names on the invoices; the customer and phone boxes are there');
check(str_contains($q(['company' => 'Prime', 'q' => '', 'status' => ''], '/invoices/company'), '<option value="Prime" selected>'), 'the chosen name stays selected');
$csvText = call('GET', '/invoices/export', [], ['kind' => 'summary', 'company' => 'Next'])->content();
check(str_contains($csvText, 'DI-1') && !str_contains($csvText, 'DI-2') && !str_contains($csvText, 'CI-1'), 'the export follows the same filters');

section('Companies: phone search and City column');
call('GET', '/carriers');
call('POST', '/carriers', ['name' => 'Phone Co', 'phone' => '555-9999', 'city' => 'Aurora, CO', 'address' => '1 Main St']);
check(count(CompanyService::search('555-9999')) === 1 && count(CompanyService::search('5559999')) === 0, 'searching a phone number finds the company');
$cp = call('GET', '/carriers')->body();
check(str_contains($cp, 'scope="col">City<') && str_contains($cp, 'data-label="City">Aurora, CO<') && str_contains($cp, 'data-label="Address">1 Main St<'), 'the list has its own City column');

section('The logo in the menu');
CompanyLogo::remove();
$noLogo = call('GET', '/dashboard')->body();
check(!str_contains($noLogo, 'jt-brand-logo'), 'with no logo the menu shows the name');
$png = sys_get_temp_dir() . '/p43-' . bin2hex(random_bytes(4)) . '.png';
$im = imagecreatetruecolor(120, 60);
imagepng($im, $png);
call('GET', '/settings');
call('POST', '/settings/logo', [], [], ['logo' => ['name' => 'l.png', 'tmp_name' => $png, 'size' => (int) filesize($png), 'error' => UPLOAD_ERR_OK, 'type' => '']]);
$withLogo = call('GET', '/dashboard')->body();
check(str_contains($withLogo, 'class="jt-brand-logo" src="/company-logo?v='), 'after an upload, the menu shows the logo');
CompanyLogo::remove();
@unlink($png);

section('Dates as MM-DD-YYYY');
check(fmt_date('2026-11-22') === '11-22-2026' && fmt_datetime('2026-11-22 10:05:00') === '11-22-2026 10:05 AM', 'dates read 11-22-2026');
$inv = call('GET', '/invoices/' . $di1)->body();
check(str_contains($inv, '11-20-2026') && !str_contains($inv, 'Nov 20, 2026'), 'an invoice shows its date as 11-20-2026');

section('The menu follows the invoice you are looking at');
$lit = static fn (string $html, string $path): bool => str_contains($html, 'jt-nav-link active" href="' . $path . '"');
$a = call('GET', '/invoices/' . $di1)->body();
check($lit($a, '/invoices/driver') && !$lit($a, '/invoices/company'), 'a driver invoice lights Invoice / Carrier');
$b = call('GET', '/invoices/' . $ci1)->body();
check($lit($b, '/invoices/driver'), 'an old company invoice lights Invoice / Carrier too (the only invoice menu, v1.44.0)');
check($lit(call('GET', '/invoices/' . $di1 . '/edit')->body(), '/invoices/driver') && $lit(call('GET', '/invoices/new', [], ['type' => 'CI'])->body(), '/invoices/driver'), 'the edit page and a new company invoice do the same');
\App\Core\Config::set('app.one_invoice_per_job', true);
