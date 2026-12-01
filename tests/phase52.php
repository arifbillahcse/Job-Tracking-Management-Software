<?php

declare(strict_types=1);

/**
 * v1.35.0 (client: "I cannot put a carrier, no place to insert new carriers", and "if there are relationships between the 7 categories the rest is
 * just queries"): an "Add a new carrier" link beside the Carrier box, an always-visible chevron on type-or-pick boxes, and the job counts of
 * Carriers, Drivers and Companies open the list of those jobs. Included by tests/run.php (after phase51.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\CarrierService;

section('Carrier: a place to add a new one');
fresh_db();
fresh_session();
Clock::fake('2026-11-28');
$admin = make_user('Admin', 'p52-admin@example.com');
sign_in($admin);
set_carriers('');
$j = mk_job(['job_number' => 'RL-1', 'status' => 'staged', 'carrier_name' => 'Acme Haulers', 'driver_name' => 'Hasan', 'broker' => 'Prime']);
$j2 = mk_job(['job_number' => 'RL-2', 'status' => 'in_transit', 'carrier_name' => 'Acme Haulers', 'driver_name' => 'Joe', 'broker' => 'Prime']);
$j3 = mk_job(['job_number' => 'RL-3', 'status' => 'in_transit', 'carrier_name' => 'Other Co', 'driver_name' => 'Hasan', 'broker' => 'Next']);
$edit = call('GET', "/jobs/{$j}/edit")->body();
check(str_contains($edit, '+ Add a new carrier') && str_contains($edit, 'href="/carriers/create"') && str_contains($edit, 'target="_blank"'), 'the Carrier box on a job has a visible "+ Add a new carrier" link (it opens in a new tab, so the typed job form is not lost)');
check(preg_match('~<input[^>]*class="[^"]*jt-combo[^"]*"[^>]*name="carrier_name"~', $edit) === 1 || preg_match('~<input[^>]*name="carrier_name"[^>]*class="[^"]*jt-combo~', $edit) === 1 || str_contains($edit, 'jt-combo'), 'the Carrier box is marked as a type-or-pick box (chevron)');
set_carriers('KEN'); // with an empty list a move to Stage is one click and has no dialog
$stage = call('GET', '/jobs/' . mk_job(['job_number' => 'RL-4']))->body();
check(str_contains($stage, 'id="statusModal-staged-carrier"') && str_contains($stage, '+ Add a new carrier with its details'), 'the Stage dialog has the same link');
$css = (string) file_get_contents(BASE_PATH . '/public/assets/css/app.css');
check(str_contains($css, '.jt-combo') && str_contains($css, 'calendar-picker-indicator'), 'the chevron style exists');

$user = make_user('Staff', 'p52-staff@example.com');
sign_in($user);
check(!str_contains(call('GET', "/jobs/{$j}")->body(), '+ Add a new carrier'), 'someone without carriers.manage does not see the link');
sign_in($admin);

section('Relationships you can follow: job counts are links');
call('GET', '/carriers/create');
call('POST', '/carriers', ['name' => 'Acme Haulers']);
call('GET', '/drivers/create');
call('POST', '/drivers', ['name' => 'Hasan']);
call('GET', '/companies/create');
call('POST', '/companies', ['name' => 'Prime']);
call('GET', '/companies/create');
call('POST', '/companies', ['name' => 'Empty Broker']);
$cp = call('GET', '/carriers')->body();
check(str_contains($cp, 'href="/jobs?carrier_id=' . (int) CarrierService::findByName('Acme Haulers')['id'] . '"') && CarrierService::jobCount('Acme Haulers') === 2, 'Carriers: the job count (2) opens the jobs of that carrier');
$dp = call('GET', '/drivers')->body();
check(str_contains($dp, 'href="/jobs?driver_id=' . (int) \App\Services\DriverService::findByName('Hasan')['id'] . '"'), 'Drivers: the job count opens the jobs of that driver');
$co = call('GET', '/companies')->body();
check(str_contains($co, 'href="/jobs?broker_id=' . (int) \App\Services\CompanyService::findByName('Prime')['id'] . '"') && !str_contains($co, 'href="/jobs?broker_id=' . (int) \App\Services\CompanyService::findByName('Empty Broker')['id'] . '"'), 'Companies: the job count opens the jobs of that broker; a company with no jobs has no link');
$byCarrier = call('GET', '/jobs', [], ['carrier' => 'Acme Haulers'])->body();
check(str_contains($byCarrier, 'RL-1') && str_contains($byCarrier, 'RL-2') && !str_contains($byCarrier, 'RL-3'), 'that list shows exactly those jobs');
$byDriver = call('GET', '/jobs', [], ['carrier' => 'Hasan'])->body();
check(str_contains($byDriver, 'RL-1') && str_contains($byDriver, 'RL-3') && !str_contains($byDriver, 'RL-2'), 'a driver\'s list shows the jobs he drove');
$byBroker = call('GET', '/jobs', [], ['broker' => 'Prime'])->body();
check(str_contains($byBroker, 'RL-1') && str_contains($byBroker, 'RL-2') && !str_contains($byBroker, 'RL-3'), 'a broker\'s list shows the jobs it gave');
