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
check(preg_match('~Delivery Date:[\s\x{A0}]*$~u', plain(call('GET', '/jobs/' . $id . '/storage-label')->body())) === 1, 'a TBA job leaves the delivery line blank to write on');
$long = mk_job(['job_number' => 'LBL-2', 'to_location' => str_repeat('Long Street Name ', 4)]);
check(str_contains(call('GET', '/jobs/' . $long . '/storage-label')->body(), 'jt-label-xlong'), 'a long value gets a smaller font so the sheet stays on one page');
check(call('GET', '/jobs/999999/storage-label')->status() === 404, 'an unknown job is a 404');
fresh_session();
check(call('GET', '/jobs/' . $id . '/storage-label')->status() === 302, 'signed out: redirected to sign in');
Clock::fake(null);
