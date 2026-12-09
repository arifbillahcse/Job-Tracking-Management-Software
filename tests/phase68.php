<?php

declare(strict_types=1);

/**
 * v1.54.0 (client, 9 Dec: "this CF, I want to insert it [myself]; no need to be copied"): on Invoice / Carrier the CF of a line is typed,
 * never copied from the job. The rest of the line (company, customer, from, to, Bal. Due, Rate) is still filled from the job.
 * Included by tests/run.php (after phase67.php).
 */

use App\Core\Clock;

section('Invoice / Carrier: the CF is typed, not copied from the job');
fresh_db();
fresh_session();
Clock::fake('2026-12-09');
\App\Core\Config::set('app.one_invoice_per_job', true);
set_carriers("KEN");
sign_in(make_user('Admin', 'p68-admin@example.com'));
$job = mk_job(['job_number' => 'CF-6', 'status' => 'staged', 'from_location' => 'GA', 'to_location' => 'NY', 'carrier_name' => 'KEN', 'driver_name' => 'Joe', 'cf' => '540', 'carrier_rate' => '2', 'balance' => '1321.43']);
$html = call('GET', '/invoices/new', [], ['type' => 'DI', 'job' => (string) $job])->body();
check(str_contains($html, 'name="lines[0][job_number]" value="CF-6"') || str_contains($html, 'value="CF-6"'), 'New invoice from the job puts the job on the first line');
check((bool) preg_match('/name="lines\[0\]\[cf\]"[^>]*value=""/', $html) || (bool) preg_match('/value=""[^>]*name="lines\[0\]\[cf\]"/', $html), 'the CF box of that line is empty (typed by the user)');
check(str_contains($html, '1321.43') && str_contains($html, '2.00'), 'the Bal. Due and the Rate are still filled from the job');
$js = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');
check(str_contains($js, "['rate'].forEach(function (key) {") && !str_contains($js, "['cf', 'rate'].forEach"), 'typing a Job # fills the Rate but never the CF');
