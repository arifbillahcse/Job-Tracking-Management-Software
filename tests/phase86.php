<?php

declare(strict_types=1);

/**
 * v1.73.0 (client: "a note option where we can note anything, for example an important notice"): the Notice Board.
 * Included by tests/run.php (after phase85.php).
 */

use App\Core\Database;
use App\Services\NoticeService;

section('Notice Board: posting, the dashboard, permissions');
fresh_db();
fresh_session();
$admin = make_user('Admin', 'p86-admin@example.com');
$mgr = make_user('Manager', 'p86-mgr@example.com');
$staff = make_user('Staff', 'p86-staff@example.com');
sign_in($mgr);
check(str_contains(call('GET', '/dashboard')->body(), 'Notice Board') && str_contains(call('GET', '/dashboard')->body(), 'href="/notices/create"'), 'a Manager sees the Notice Board card with New notice, even when it is empty');
check(str_contains(call('GET', '/dashboard')->body(), 'href="/notices"') && call('GET', '/notices')->status() === 200, 'a Manager has Notices in the sidebar and can open the page');
check(call('GET', '/notices/create')->status() === 200, 'the New notice form opens');

$r = call('POST', '/notices', ['title' => '', 'message' => 'x', 'priority' => 'info']);
check($r->status() === 302 && (int) Database::fetchValue('SELECT COUNT(*) FROM notices') === 0, 'a notice without a title is refused');
call('POST', '/notices', ['title' => 'Bad', 'priority' => 'nuclear']);
call('POST', '/notices', ['title' => 'Bad', 'priority' => 'info', 'show_until' => '2026-02-30']);
call('POST', '/notices', ['title' => str_repeat('a', 151), 'priority' => 'info']);
check((int) Database::fetchValue('SELECT COUNT(*) FROM notices') === 0, 'an unknown priority, an impossible date and a 151-character title are refused');

call('POST', '/notices', ['title' => 'Warehouse closed on Friday', 'message' => "Line one\nLine <b>two</b>", 'priority' => 'important', 'show_until' => '']);
call('POST', '/notices', ['title' => 'Old news', 'priority' => 'info', 'show_until' => '2020-01-01']);
call('POST', '/notices', ['title' => 'Pinned info', 'priority' => 'info', 'pinned' => '1']);
check((int) Database::fetchValue('SELECT COUNT(*) FROM notices') === 3 && (int) Database::fetchValue("SELECT created_by FROM notices WHERE title = 'Old news'") === (int) $mgr['id'], 'three notices are posted, with who posted them');
check((int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'notice_created'") === 3, 'each one is in the audit log');

$live = array_column(NoticeService::live(), 'title');
check($live === ['Pinned info', 'Warehouse closed on Friday'], 'the board shows the live notices, pinned first, and leaves out the one whose Show until has passed: ' . json_encode($live));

fresh_session();
sign_in($staff);
$dash = call('GET', '/dashboard')->body();
check(str_contains($dash, 'Warehouse closed on Friday') && str_contains($dash, 'Pinned info') && !str_contains($dash, 'Old news'), 'Staff reads the notices on the dashboard');
check(str_contains($dash, 'Line one<br />') && str_contains($dash, 'Line &lt;b&gt;two&lt;/b&gt;') && !str_contains($dash, 'Line <b>two'), 'the message keeps its line breaks and shows HTML as plain text');
check(!str_contains($dash, 'href="/notices/create"') && !str_contains($dash, 'href="/notices"'), 'Staff has no New notice button and no Notices link');
check(call('GET', '/notices')->status() === 403 && call('POST', '/notices', ['title' => 'Sneaky', 'priority' => 'info'])->status() === 403, 'Staff cannot open the Notices page or post a notice');

section('Notice Board: the urgent banner and "Got it"');
fresh_session();
sign_in($mgr);
call('POST', '/notices', ['title' => 'Storm: no pickups today', 'message' => 'Call customers.', 'priority' => 'urgent']);
$urgent = (int) Database::fetchValue("SELECT id FROM notices WHERE title = 'Storm: no pickups today'");
fresh_session();
sign_in($staff);
$jobs = call('GET', '/jobs')->body();
check(str_contains($jobs, 'jt-notice-banner') && str_contains($jobs, 'Storm: no pickups today') && str_contains($jobs, 'action="/notices/' . $urgent . '/dismiss"'), 'an Urgent notice is a banner on other pages too (the job list), with Got it');
$r = call('POST', "/notices/{$urgent}/dismiss", ['back' => '/jobs?status=booked']);
check($r->status() === 302 && str_ends_with((string) $r->getHeader('Location'), '/jobs?status=booked'), 'Got it goes back to the page the person was on');
check(!str_contains(call('GET', '/jobs')->body(), 'jt-notice-banner') && str_contains(call('GET', '/dashboard')->body(), 'Storm: no pickups today'), 'after Got it the banner is gone for this person, and the notice stays on the board');
$r = call('POST', "/notices/{$urgent}/dismiss", ['back' => '//evil.example.com/x']);
check(str_ends_with((string) $r->getHeader('Location'), '/dashboard'), 'a back address that is not on this site goes to the dashboard instead');
fresh_session();
sign_in($admin);
check(str_contains(call('GET', '/jobs')->body(), 'Storm: no pickups today'), 'other people still see the banner');
call('POST', "/notices/{$urgent}", ['title' => 'Storm: no pickups today', 'message' => 'Call customers. Update: also tomorrow.', 'priority' => 'urgent']);
fresh_session();
sign_in($staff);
check(str_contains(call('GET', '/jobs')->body(), 'also tomorrow'), 'when an urgent notice is changed, the banner comes back for everyone');
check(call('POST', '/notices/99999/dismiss', [])->status() === 404, 'Got it on an unknown notice is a 404');

section('Notice Board: edit, archive, restore, tabs');
fresh_session();
sign_in($mgr);
$warehouse = (int) Database::fetchValue("SELECT id FROM notices WHERE title = 'Warehouse closed on Friday'");
check(str_contains(call('GET', "/notices/{$warehouse}/edit")->body(), 'value="Warehouse closed on Friday"'), 'Edit opens with the notice filled in');
call('POST', "/notices/{$warehouse}", ['title' => 'Warehouse closed on Friday and Saturday', 'message' => 'x', 'priority' => 'important']);
check(Database::fetchValue('SELECT title FROM notices WHERE id = ?', [$warehouse]) === 'Warehouse closed on Friday and Saturday' && (int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'notice_updated'") === 2, 'a change is saved and audited');
call('POST', "/notices/{$warehouse}/archive");
check(Database::fetchValue('SELECT archived_at FROM notices WHERE id = ?', [$warehouse]) !== null && !in_array($warehouse, array_map('intval', array_column(NoticeService::live(), 'id')), true), 'Archive takes it off the board');
check((int) Database::fetchValue('SELECT COUNT(*) FROM notices WHERE id = ?', [$warehouse]) === 1, 'an archived notice is kept, not deleted');
$arch = call('GET', '/notices', [], ['show' => 'archived'])->body();
check(str_contains($arch, 'Warehouse closed on Friday and Saturday') && str_contains($arch, '/notices/' . $warehouse . '/restore'), 'the Archived tab lists it with Restore');
check(str_contains(call('GET', '/notices', [], ['show' => 'expired'])->body(), 'Old news'), 'the Expired tab lists the notice whose date has passed');
call('POST', "/notices/{$warehouse}/restore");
check(Database::fetchValue('SELECT archived_at FROM notices WHERE id = ?', [$warehouse]) === null && in_array($warehouse, array_map('intval', array_column(NoticeService::live(), 'id')), true), 'Restore puts it back on the board');
check((int) Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action IN ('notice_archived', 'notice_restored')") === 2, 'archive and restore are audited');
check(call('GET', '/notices/99999/edit')->status() === 404 && call('POST', '/notices/99999/archive')->status() === 404, 'an unknown notice is a 404');
check(NoticeService::bannerFor(null) === [], 'nobody signed in: no banner');
