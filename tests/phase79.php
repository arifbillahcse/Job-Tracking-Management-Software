<?php

declare(strict_types=1);

/**
 * v1.66.0 (temporary; client: "show the changelog on the portal so the buyer knows the details; remove it after 30 days"):
 * "What's new" under the user menu, for administrators, until the date in Settings; server upgrade lines are left out.
 * Included by tests/run.php (after phase78.php).
 */

use App\Core\Clock;
use App\Core\Database;
use App\Services\ChangelogService;

section("What's new: the changelog for administrators, for a limited time");
fresh_db();
fresh_session();
Clock::fake('2026-12-11');
\App\Services\SettingsService::flush();
$admin = make_user('Admin', 'p79-admin@example.com');
sign_in($admin);
check(ChangelogService::until() === '2027-01-10', 'it is on until 10 Jan 2027 by default (30 days)');
$home = call('GET', '/dashboard')->body();
check(str_contains($home, 'href="/whats-new"') && str_contains($home, 'What&rsquo;s new'), 'the menu under the name has What\'s new');
$page = call('GET', '/whats-new');
$body = $page->body();
check($page->status() === 200 && str_contains($body, 'Version ' . app_version()) && str_contains($body, 'Installed now'), 'the page lists the versions, the installed one marked');
check(!str_contains($body, 'migrate.php') && !str_contains($body, 'Upgrade:'), 'server upgrade steps are not shown');
check(str_contains($body, 'Show older versions'), 'older versions are folded away');

$html = ChangelogService::render(['* **Bold** with `<script>alert(1)</script>` and <b>raw</b>', '  * child', '* No migration. **Upgrade:** `git pull`', '  * hidden child', '* Kept. **Upgrade:** git pull']);
check(!str_contains($html, '<script>') && !str_contains($html, '<b>') && str_contains($html, '&lt;script&gt;') && str_contains($html, '<strong>Bold</strong>'), 'everything in the file is escaped (no markup can come from it)');
check(str_contains($html, '<ul><li>child</li></ul>') && !str_contains($html, 'hidden child') && str_contains($html, '<li>Kept.</li>'), 'nested lists render; an upgrade item and its children are hidden; a trailing Upgrade part is cut');

$manager = make_user('Manager', 'p79-mgr@example.com');
sign_in($manager);
check(call('GET', '/whats-new')->status() === 403 && !str_contains(call('GET', '/dashboard')->body(), '/whats-new'), 'a Manager does not see it');

sign_in($admin);
Clock::fake('2027-01-11');
check(call('GET', '/whats-new')->status() === 404 && !str_contains(call('GET', '/dashboard')->body(), '/whats-new'), 'after the date it is gone by itself (menu and page)');
Clock::fake('2026-12-11');
$values = \App\Services\SettingsService::editable();
call('GET', '/settings');
call('POST', '/settings', ['whats_new_until' => ''] + $values);
\App\Services\SettingsService::flush();
check(ChangelogService::until() === '' && call('GET', '/whats-new')->status() === 404, 'Settings can switch it off now (empty date)');
call('GET', '/settings');
call('POST', '/settings', ['whats_new_until' => 'soon'] + $values);
\App\Services\SettingsService::flush();
check(ChangelogService::until() === '', 'a date that is not a date is refused');
call('GET', '/settings');
call('POST', '/settings', ['whats_new_until' => '2027-02-01'] + $values);
\App\Services\SettingsService::flush();
check(ChangelogService::until() === '2027-02-01' && call('GET', '/whats-new')->status() === 200, 'or give it more time');
$v = $values;
unset($v['whats_new_until']);
call('GET', '/settings');
call('POST', '/settings', $v);
\App\Services\SettingsService::flush();
check(ChangelogService::until() === '2027-02-01', 'a settings form that does not send the date leaves it as it is');
check(Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'settings_updated' AND new_values LIKE '%whats_new_until%'") > 0, 'changes to it are audited');
