<?php

declare(strict_types=1);

/**
 * v1.67.0 (client: "under All Jobs you can create an option Add New Job?"):
 * the sidebar has "Add New Job" right under All Jobs, for users who may create jobs.
 * Included by tests/run.php (after phase79.php).
 */

use App\Core\Database;

section('Sidebar: Add New Job under All Jobs');
fresh_db();
$w = admin_world();
$aside = static fn (string $html): string => (string) preg_replace('#.*<aside(.*?)</aside>.*#s', '$1', $html);
fresh_session();
sign_in($w['staff']);
$nav = $aside(call('GET', '/jobs')->body());
$all = strpos($nav, '>All Jobs<');
$add = strpos($nav, '>Add New Job<');
$ready = strpos($nav, '>Ready for Delivery<');
check($all !== false && $add !== false && $ready !== false && $all < $add && $add < $ready, 'Add New Job sits between All Jobs and Ready for Delivery');
check(str_contains($nav, 'href="/jobs/create"'), 'it opens the new-job form');
check((bool) preg_match('#class="jt-nav-link active" href="/jobs"#', $nav) && !preg_match('#class="jt-nav-link active" href="/jobs/create"#', $nav), 'on the job list, All Jobs is highlighted');
$nav = $aside(call('GET', '/jobs/create')->body());
check((bool) preg_match('#class="jt-nav-link active" href="/jobs/create"#', $nav) && !preg_match('#class="jt-nav-link active" href="/jobs"#', $nav), 'on the new-job form, Add New Job is highlighted (not All Jobs)');
$id = mk_job(['job_number' => 'P80-1']);
$nav = $aside(call('GET', '/jobs/' . $id)->body());
check((bool) preg_match('#class="jt-nav-link active" href="/jobs"#', $nav), 'a job\'s own page still highlights All Jobs');

Database::execute('DELETE FROM role_permissions WHERE role_id = ? AND permission_id = ?', [role_id('Staff'), perm_id('jobs.create')]);
$nav = $aside(call('GET', '/jobs')->body());
check(!str_contains($nav, 'Add New Job') && str_contains($nav, 'All Jobs'), 'a user who may not create jobs does not see it');
