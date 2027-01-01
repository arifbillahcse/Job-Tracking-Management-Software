<?php

declare(strict_types=1);

/**
 * v1.86.0 (client: "I need one more optional phone number box and another field email address"): Second phone number and
 * Customer email on Add / Edit Job, both optional. Included by tests/run.php (after phase92.php).
 */

use App\Core\Database;
use App\Repositories\JobRepository;

section('Second phone number and customer email (v1.86.0)');
fresh_db();
fresh_session();
sign_in(make_user('Manager', 'p93-mgr@example.com'));

$form = call('GET', '/jobs/create')->body();
check(str_contains($form, 'name="customer_phone_2"') && str_contains($form, 'Second phone number') && !preg_match('/name="customer_phone_2"[^>]*required/', $form), 'Add Job has an optional Second phone number box (tel input)');
check(preg_match('/type="email"[^>]*name="customer_email"|name="customer_email"[^>]*type="email"/', $form) === 1 && !preg_match('/name="customer_email"[^>]*required/', $form), 'Add Job has an optional Customer email field (email input)');
check(strpos($form, 'name="customer_phone"') < strpos($form, 'name="customer_phone_2"') && strpos($form, 'name="customer_phone_2"') < strpos($form, 'name="customer_email"'), 'they sit right after the customer phone number');

$r = call('POST', '/jobs', job_input(['job_number' => 'CE-1', 'customer_phone' => '(555) 010-1111', 'customer_phone_2' => '941-416-1172', 'customer_email' => 'brenda@example.com']));
$id = (int) Database::fetchValue("SELECT id FROM jobs WHERE job_number = 'CE-1'");
$row = (new JobRepository())->find($id);
check($r->status() === 302 && $row['customer_phone_2'] === '941-416-1172' && $row['customer_email'] === 'brenda@example.com', 'both are saved as typed');

call('POST', '/jobs', job_input(['job_number' => 'CE-2']));
$row2 = Database::fetchOne("SELECT customer_phone_2, customer_email FROM jobs WHERE job_number = 'CE-2'");
check($row2 !== null && $row2['customer_phone_2'] === null && $row2['customer_email'] === null, 'a job without them saves fine (stored as NULL)');

foreach (['not-an-email', 'a@', '<b>x@y.com</b>'] as $bad) {
    call('POST', '/jobs', job_input(['job_number' => 'CE-X', 'customer_email' => $bad]));
    check(Database::fetchValue("SELECT COUNT(*) FROM jobs WHERE job_number = 'CE-X'") == 0 && isset($_SESSION['_flash_next']['errors']['customer_email']), 'email ' . json_encode($bad) . ' is refused with a message');
}
call('POST', '/jobs', job_input(['job_number' => 'CE-X', 'customer_phone_2' => 'abc']));
check(Database::fetchValue("SELECT COUNT(*) FROM jobs WHERE job_number = 'CE-X'") == 0 && isset($_SESSION['_flash_next']['errors']['customer_phone_2']), 'a bad second phone is refused with a message');

$show = call('GET', "/jobs/{$id}")->body();
check(str_contains($show, 'Second phone') && str_contains($show, 'href="tel:9414161172"') && str_contains($show, 'href="mailto:brenda@example.com"'), 'Job Details shows the second phone as tap-to-call and the email as a mail link');
$show2 = call('GET', '/jobs/' . (int) Database::fetchValue("SELECT id FROM jobs WHERE job_number = 'CE-2'"))->body();
check(!str_contains($show2, 'Second phone') && !str_contains($show2, 'Customer email'), 'a job without them shows no empty rows');

$edit = call('GET', "/jobs/{$id}/edit")->content();
check(str_contains($edit, 'value="941-416-1172"') && str_contains($edit, 'value="brenda@example.com"'), 'Edit Job shows the saved values');
call('POST', "/jobs/{$id}", job_input(['job_number' => 'CE-1', 'customer_phone_2' => '', 'customer_email' => 'new@example.com', 'loaded_at' => (string) $row['updated_at']]));
$row = (new JobRepository())->find($id);
check($row['customer_phone_2'] === null && $row['customer_email'] === 'new@example.com', 'they can be changed or cleared on Edit Job');

call('GET', '/dashboard'); // use up the "Job CE-1 was updated" message
$miss = plain(call('GET', '/jobs', [], ['q' => '9414161172'])->body());
check(!str_contains($miss, 'CE-1') && str_contains(call('GET', '/jobs', [], ['q' => 'new@example.com'])->body(), 'CE-1'), 'search finds a job by its customer email');
call('POST', "/jobs/{$id}", job_input(['job_number' => 'CE-1', 'customer_phone_2' => '(941) 416-1172', 'customer_email' => 'new@example.com', 'loaded_at' => (string) $row['updated_at']]));
check(str_contains(call('GET', '/jobs', [], ['q' => '941-416-1172'])->body(), 'CE-1'), 'search finds a job by its second phone, whatever the punctuation');

section('Second phone and email in print, export, import and the audit log (v1.86.0)');
$slip = plain(call('GET', "/jobs/{$id}/slip")->body());
check(str_contains($slip, '(941) 416-1172') && str_contains($slip, 'Email: new@example.com'), 'the printed order slip shows the second phone and the email');
$slip2 = plain(call('GET', '/jobs/' . (int) Database::fetchValue("SELECT id FROM jobs WHERE job_number = 'CE-2'") . '/slip')->body());
check(!str_contains($slip2, 'Email:'), 'a slip without an email has no empty Email line');
check(call('GET', "/jobs/{$id}/storage-label")->status() === 200 && call('GET', "/jobs/{$id}", [], ['print' => '1'])->status() === 200, 'the storage label and the printable Job Details still open');

$csv = (new \App\Services\ExportService())->csv(\App\Services\JobCriteria::forBucket('all'), true)->content();
$head = str_getcsv(strtok(ltrim($csv, "\xEF\xBB\xBF"), "\n"));
check(array_slice($head, -2) === ['Second Phone', 'Customer Email'] && str_contains($csv, 'new@example.com'), 'the full CSV export has Second Phone and Customer Email as its last columns (older columns keep their places)');
$sections = (new \App\Services\ExportService())->csv(\App\Services\JobCriteria::forBucket('ready'), false)->content();
check(!str_contains($sections, 'Second Phone'), "the section exports keep the client's own sheet columns (unchanged)");
$xlsx = call('GET', '/jobs/export/all', [], ['format' => 'xlsx']);
check($xlsx->status() === 200, 'the Excel export still runs (status ' . $xlsx->status() . ')');

$admin93 = make_user('Admin', 'p93-admin@example.com');
sign_in($admin93);
$svc = new \App\Services\ImportService();
$file = tmp_file(csv_text([
    ['Job #', 'Customer First Name', 'Customer Last Name', 'Customer Phone', 'Second Phone', 'Customer Email', 'Pickup Date', '1st Available Date', 'From', 'To', 'Broker'],
    ['IMP-CE', 'A', 'B', '(555) 010-1212', '555.010.3434', 'ada@example.com', '2026-11-01', '2026-12-01', 'X', 'Y', 'Safi'],
    ['IMP-CE-BAD', 'A', 'B', '', '', 'nope', '2026-11-01', '2026-12-01', 'X', 'Y', 'Safi'],
]));
$st = $svc->stage(upload_of($file, 'ce.csv'), (int) $admin93['id']);
$batch = Database::fetchOne('SELECT valid_rows, invalid_rows FROM import_batches WHERE id = ?', [$st['batch']]);
check((int) $batch['valid_rows'] === 1 && (int) $batch['invalid_rows'] === 1, 'import reads Second Phone and Customer Email and refuses a bad email');
$svc->commit((int) $st['batch'], (int) $admin93['id']);
$imp = Database::fetchOne("SELECT customer_phone, customer_phone_2, customer_email FROM jobs WHERE job_number = 'IMP-CE'");
check($imp !== null && $imp['customer_phone_2'] === '555.010.3434' && $imp['customer_email'] === 'ada@example.com' && $imp['customer_phone'] === '(555) 010-1212', '...and saves them on the new job');
$labels = array_map([\App\Services\Import\JobFields::class, 'label'], \App\Services\ExportService::columns(\App\Services\JobBucket::ALL, true));
check(in_array('Second Phone', $labels, true) && in_array('Customer Email', $labels, true), 'the import template lists them');
check(\App\Services\Import\JobFields::all()['driver_phone']['label'] === 'Phone', 'the plain Phone column still means the driver phone');

$audit = Database::fetchAll("SELECT * FROM audit_logs WHERE entity_id = ? ORDER BY id", [$id]);
$blob = json_encode($audit);
check(str_contains((string) $blob, 'customer_email') && str_contains((string) $blob, 'new@example.com'), 'changes to them are recorded in the audit log');

$money = (new JobRepository())->find($id);
check(isset($money['balance']) && \App\Services\JobService::deriveMoney($money) !== null, 'money fields are untouched by the new fields');

section('The Broker box offers only brokers used on jobs, not the carriers (v1.87.0)');
fresh_db();
fresh_session();
sign_in(make_user('Admin', 'p93-broker@example.com'));
call('POST', '/carriers', ['name' => 'Soaring Hawk Movers', 'city' => 'Jersey City NJ']);
check((int) Database::fetchValue("SELECT COUNT(*) FROM carriers WHERE name = 'Soaring Hawk Movers'") === 1, 'a carrier is on the Carriers list');
mk_job(['job_number' => 'BR-1', 'broker' => 'Safi']);
mk_job(['job_number' => 'BR-2', 'broker' => 'safi ']);
mk_job(['job_number' => 'BR-3', 'broker' => 'Prime']);
$gone = mk_job(['job_number' => 'BR-4', 'broker' => 'Deleted Broker']);
(new JobRepository())->softDelete($gone, null);
check(\App\Services\CompanyService::brokerChoices() === ['Prime', 'Safi'], 'the choices are the brokers used on jobs, each once, not the carrier and not a deleted job\'s broker (got ' . implode(',', \App\Services\CompanyService::brokerChoices()) . ')');
$form = call('GET', '/jobs/create')->body();
preg_match('~<datalist id="broker-list">(.*?)</datalist>~s', $form, $m);
check(isset($m[1]) && str_contains($m[1], 'value="Safi"') && !str_contains($m[1], 'Soaring Hawk Movers'), 'the New Job form\'s Broker list has Safi and not the carrier');
$r = call('POST', '/jobs', job_input(['job_number' => 'BR-5', 'broker' => 'Brand New Broker']));
check($r->status() === 302 && in_array('Brand New Broker', \App\Services\CompanyService::brokerChoices(), true), 'a new broker can still be typed, and is offered from then on');
check(in_array('Soaring Hawk Movers', \App\Services\CarrierList::all(), true), 'the carrier is still offered in the Carrier box');

section('Polish (v1.87.1)');
fresh_db();
fresh_session();
\App\Core\Clock::fake('2026-12-16');
sign_in(make_user('Manager', 'p93-pol@example.com'));
(new \App\Repositories\SettingsRepository())->set('section_basis', 'first_available');
\App\Services\SettingsService::flush();
mk_job(['job_number' => 'PL-FAR', 'pickup_date' => '2026-12-01', 'first_available_date' => '2027-02-20']);
mk_job(['job_number' => 'PL-TBA', 'pickup_date' => '2026-12-01', 'first_available_date' => null]);
$st = plain(call('GET', '/jobs/in-storage')->body());
check(str_contains($st, 'PL-FAR') && str_contains($st, 'Moves to Ready on 01-21-2027') && str_contains($st, 'Ready once the 1st available date is known'), 'Jobs in Storage tells when a far-away job moves to Ready, and that a TBA job waits for its date');
$r = call('POST', '/jobs', job_input(['job_number' => 'PL-MAIL', 'customer_email' => '  Brenda.Hunt@Example.com  ', 'customer_phone_2' => ' (941) 416-1172 ']));
$row = Database::fetchOne("SELECT customer_email, customer_phone_2 FROM jobs WHERE job_number = 'PL-MAIL'");
check($r->status() === 302 && $row['customer_email'] === 'Brenda.Hunt@Example.com' && $row['customer_phone_2'] === '(941) 416-1172', 'spaces around the email and second phone are trimmed');
(new \App\Repositories\SettingsRepository())->set('section_basis', 'pickup');
\App\Services\SettingsService::flush();
\App\Core\Clock::fake(null);
