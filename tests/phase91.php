<?php

declare(strict_types=1);

/**
 * v1.80.0 (client: "Storage Job ID" sheet, printed from the program, A4, large font): /jobs/{id}/storage-label.
 * Included by tests/run.php (after phase90.php).
 */

use App\Core\Clock;
use App\Core\Database;

section('Storage Job ID label (A4)');
fresh_db();
fresh_session();
Clock::fake('2026-12-21');
sign_in(make_user('Staff', 'p91-staff@example.com'));
$id = mk_job(['job_number' => 'LBL-1', 'customer_first_name' => 'Ada', 'customer_last_name' => '<b>Smith</b>', 'to_location' => 'Denver, CO', 'pickup_date' => '2026-12-01', 'first_available_date' => '2027-01-10']);

$show = call('GET', '/jobs/' . $id)->body();
check(str_contains($show, 'href="/jobs/' . $id . '/storage-label?print=1"') && str_contains($show, 'Print Storage Label'), 'the job page has a Print Storage Label button');

$r = call('GET', '/jobs/' . $id . '/storage-label');
$html = $r->body();
$text = plain($html);
check($r->status() === 200 && str_contains($text, 'Storage Job ID'), 'the label page opens for anyone who can see jobs');
check(preg_match('~Customer Name:\s*Ada <b>Smith</b>~', $text) === 1 && str_contains($html, '&lt;b&gt;Smith&lt;/b&gt;') && !str_contains($html, '<b>Smith</b>'), 'the customer name is shown and escaped');
check(preg_match('~Job Number:\s*LBL-1~', $text) === 1 && preg_match('~Moving To:\s*Denver, CO~', $text) === 1 && preg_match('~Pick Up Date:\s*12-01-2026~', $text) === 1, 'job number, destination and pickup date are filled in');
check(preg_match('~Delivery Date:\s*01-10-2027\s*\(1st available\)~', $text) === 1, 'before delivery the 1st available date is shown, marked as such');
check(str_contains($html, 'class="jt-label"') && !str_contains($html, 'jt-sidebar') && !str_contains($html, ' style='), 'it is a page of its own (no menu) with no inline styles (CSP)');
check(!str_contains($html, 'data-autoprint') && str_contains(call('GET', '/jobs/' . $id . '/storage-label', [], ['print' => '1'])->body(), 'data-autoprint'), '?print=1 opens the print window by itself');
check(str_contains($html, 'jt-label-company') || str_contains($html, 'jt-label-logo'), 'the company logo (from Settings) or name is at the top');

Database::execute("UPDATE jobs SET status = 'delivered', delivery_date = '2027-01-15' WHERE id = ?", [$id]);
check(preg_match('~Delivery Date:\s*01-15-2027(?!\s*\()~', plain(call('GET', '/jobs/' . $id . '/storage-label')->body())) === 1, 'once delivered, the delivery date is shown');
Database::execute("UPDATE jobs SET status = 'booked', delivery_date = NULL, first_available_date = NULL WHERE id = ?", [$id]);
check(preg_match('~Delivery Date:[\s\x{A0}]*Sticker Color:~u', plain(call('GET', '/jobs/' . $id . '/storage-label')->body())) === 1, 'a TBA job leaves the delivery line blank to write on');
$long = mk_job(['job_number' => 'LBL-2', 'to_location' => str_repeat('Long Street Name ', 4)]);
check(str_contains(call('GET', '/jobs/' . $long . '/storage-label')->body(), 'jt-label-xlong'), 'a long value gets a smaller font so the sheet stays on one page');
$max = mk_job(['job_number' => 'LBL-3', 'to_location' => str_repeat('12345 North Very Long Street, ', 6), 'job_lot' => str_repeat('7', 60), 'color' => str_repeat('C', 60), 'job_range' => str_repeat('R', 60)]);
$mh = call('GET', '/jobs/' . $max . '/storage-label')->body();
check(str_contains($mh, 'jt-label-max') && str_contains($mh, str_repeat('7', 60)), 'v1.81.1: a very long value (the longest address, or a full lot / color / range) gets the smallest size, printed in full');
$css = (string) file_get_contents(BASE_PATH . '/public/assets/css/app.css');
check(preg_match('~@page storage-label \{ size: portrait; margin: 0; \}~', $css) === 1 && preg_match('~\.jt-label \{ page: storage-label;[^}]*height: 100vh;~', $css) === 1 && preg_match('~\.jt-label-head \{[^}]*margin-top: auto;~', $css) === 1, 'v1.83.0: the label is as tall as the paper chosen (Letter, Legal or A4) and its content sits at the bottom, so spare paper is empty at the top');
check(preg_match('~\.jt-slip \{ page: order-slip;[^}]*height: auto;[^}]*overflow: visible;~', $css) === 1, 'v1.81.1: the printed slip has no fixed height, so long notes go on to a second sheet instead of being cut off');
check(str_contains($html, '/assets/js/app.js'), 'v1.81.2: the print page loads app.js, which runs its Print button and ?print=1');
check(call('GET', '/jobs/999999/storage-label')->status() === 404, 'an unknown job is a 404');
fresh_session();
check(call('GET', '/jobs/' . $id . '/storage-label')->status() === 302, 'signed out: redirected to sign in');
Clock::fake(null);

section('Storage label: lot and color (v1.81.0)');
fresh_db();
fresh_session();
Clock::fake('2026-12-21');
sign_in(make_user('Staff', 'p91c-staff@example.com'));
$lj = mk_job(['job_number' => 'LBL-LOT', 'customer_first_name' => 'Ian', 'customer_last_name' => 'Kight', 'to_location' => 'CO 80204', 'job_lot' => '498899', 'color' => 'White', 'job_range' => '1-120', 'pads' => '40']);
$lt = plain(call('GET', '/jobs/' . $lj . '/storage-label')->body());
check(preg_match('~Job Number:\s*LBL-LOT\s*Customer Name:\s*Ian Kight\s*Moving To:\s*CO 80204\s*Pick Up Date:.*Delivery Date:.*Sticker Color:\s*White – 1-120\s*Lot Number:\s*498899\s*Pads:\s*40~su', $lt) === 1, 'v1.82.0: the rows are in the client\'s order: job number, customer, moving to, pickup, delivery, sticker color (color – range), lot number, pads');
$nl = mk_job(['job_number' => 'LBL-NOLOT', 'job_lot' => null, 'color' => 'Blue', 'job_range' => null]);
check(preg_match('~Sticker Color:\s*Blue[\s\x{A0}]*Lot Number:[\s\x{A0}]*Pads:~u', plain(call('GET', '/jobs/' . $nl . '/storage-label')->body())) === 1, 'an empty range is left out; an empty lot or pads line stays blank to write on');

section('Moving order slip (v1.81.0)');
fresh_db();
fresh_session();
Clock::fake('2026-12-21');
$admin = make_user('Admin', 'p91s-admin@example.com');
sign_in($admin);
$foreman = (new \App\Repositories\ForemanRepository())->create(['name' => 'Ken', 'phone' => null]);
$sid = mk_job(['job_number' => 'A1677728', 'customer_first_name' => 'Balwant', 'customer_last_name' => 'Patel', 'customer_phone' => '9103314368',
    'from_location' => 'Thomasville, GA 31792', 'to_location' => 'Greensboro, NC 27405', 'pickup_date' => '2026-12-16', 'pickup_time' => '08-10AM',
    'first_available_date' => '2026-12-30', 'cf' => '350', 'job_lot' => '690375', 'color' => 'Red', 'job_range' => '1-120', 'pads' => '40',
    'notes' => '<script>x</script> Fragile', 'grand_total' => '2978.02', 'deposit' => '1000', 'paid' => '860.51', 'balance' => '1117.51', 'foreman_id' => $foreman, 'reference' => 'R-536']);
$show = call('GET', '/jobs/' . $sid)->body();
check(str_contains($show, 'href="/jobs/' . $sid . '/slip?print=1"') && str_contains($show, 'Print Slip'), 'the job page has a Print Slip button');
$r = call('GET', '/jobs/' . $sid . '/slip');
$h = $r->body();
$t = plain($h);
check($r->status() === 200 && str_contains($t, 'This slip printout is for the Moving Team.') && str_contains($t, 'Please call Customer 24 hours in Advance!!!'), 'the slip opens with the moving-team header');
check(preg_match('~Status Reference Job No\. Customer Name Date Customer Can Receive Delivery Storage R-536 A1677728 Balwant Patel 12-30-2026~', $t) === 1, 'the top row: status (Storage: picked up), reference, job no., customer and the 1st available date');
check(preg_match('~Pick-Up:\s*12-16-2026 08-10AM~', $t) === 1 && str_contains($t, 'Thomasville, GA 31792') && str_contains($t, 'Greensboro, NC 27405') && str_contains($t, 'Phone: 9103314368') && str_contains($t, '350 cf. ( Actual )'), 'pickup, from, to, phone and CF');
check(str_contains($t, 'Delivery Company: Ken') && str_contains($t, 'Lot / Color / Range: 690375 / Red / 1-120') && str_contains($t, 'Pads: 40'), 'the foreman (no carrier yet), the lot / color / range and the pads');
check(str_contains($h, '&lt;script&gt;x&lt;/script&gt; Fragile') && !str_contains($h, '<script>x</script>'), 'the notes are printed, escaped');
check(preg_match('~Total For Services\s*\$2,978\.02\s*Customer Payments\s*-\$1,860\.51\s*Customer Move Balance\s*\$1,117\.51~', $t) === 1, 'total, payments (deposit + paid) and balance, as on the old slip');
check(!str_contains($h, ' style=') && !str_contains($h, 'jt-sidebar') && str_contains(call('GET', '/jobs/' . $sid . '/slip', [], ['print' => '1'])->body(), 'data-autoprint'), 'its own page, no inline styles; ?print=1 opens the print window');
Database::execute("UPDATE jobs SET carrier_name = 'Blue Ridge', driver_name = 'Marcus Reed', driver_phone = '(555) 010-2231' WHERE id = ?", [$sid]);
$t = plain(call('GET', '/jobs/' . $sid . '/slip')->body());
check(str_contains($t, 'Delivery Company: Blue Ridge') && str_contains($t, 'Driver: Marcus Reed') && str_contains($t, 'Phone #: (555) 010-2231'), 'once a carrier is chosen it is the delivery company, with the driver filled in');
Database::execute("UPDATE jobs SET pickup_date = '2026-12-21' WHERE id = ?", [$sid]);
check(str_contains(plain(call('GET', '/jobs/' . $sid . '/slip')->body()), 'Future R-536'), 'a pickup today is still Future');
sign_in(make_user('Staff', 'p91s-staff@example.com'));
$st = plain(call('GET', '/jobs/' . $sid . '/slip')->body());
check(!str_contains($st, 'Total For Services') && !str_contains($st, '2,978.02') && str_contains($st, 'A1677728'), 'someone who may not see money gets the slip without the money');
// v1.83.1: the slip's money follows the job's own rule (JobService::deriveMoney), discount and paid at delivery included
sign_in($admin);
$m = \App\Services\JobService::deriveMoney(['grand_total' => '3000.00', 'deposit' => '500.00', 'paid' => '700.00', 'discount' => '150.00', 'paid_at_delivery' => '250.00']);
check($m['bh_total'] === '2500.00' && $m['balance'] === '1400.00', 'the job rule: Total to BH = 3000 - 500 = 2500; Balance = 2500 - 700 - 150 - 250 = 1400');
$dj = mk_job(['job_number' => 'SLIP-DISC'] + $m);
$dt = plain(call('GET', '/jobs/' . $dj . '/slip')->body());
check(preg_match('~Total For Services\s*\$3,000\.00\s*Customer Payments\s*-\$1,450\.00\s*Discount\s*-\$150\.00\s*Customer Move Balance\s*\$1,400\.00~', $dt) === 1, 'the slip: payments = deposit + paid + paid at delivery (1450), the discount on its own line, and 3000 - 1450 - 150 = the job balance 1400');
$nb = mk_job(['job_number' => 'SLIP-BH'] + \App\Services\JobService::deriveMoney(['bh_total' => '800.00', 'paid' => '300.00']));
$nt = plain(call('GET', '/jobs/' . $nb . '/slip')->body());
check(preg_match('~Total For Services\s*\$800\.00\s*Customer Payments\s*-\$300\.00\s*Customer Move Balance\s*\$500\.00~', $nt) === 1 && !str_contains($nt, 'Discount'), 'no grand total: the total is Total to BH + deposit, so the lines still add up; no discount line when there is none');
check(call('GET', '/jobs/999999/slip')->status() === 404, 'an unknown job is a 404');
Clock::fake(null);
