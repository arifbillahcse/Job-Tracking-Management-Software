<?php

declare(strict_types=1);

/**
 * v1.71.0 (client: "the Remove button next to the Job # is risky: sometimes it is clicked instead of the job id; move it to the right"):
 * on a trip page, Move and Remove are in their own last column (Actions), not under the Job # link.
 * Included by tests/run.php (after phase83.php).
 */

use App\Core\Database;

section('Trip page: Remove / Move are in the last column, away from the Job #');
fresh_db();
fresh_session();
$admin = make_user('Admin', 'p84-admin@example.com');
sign_in($admin);
$fr = new \App\Repositories\ForemanRepository();
$f = $fr->create(['name' => 'Christy', 'phone' => null]);
mk_job(['job_number' => 'RB-1', 'broker' => 'B']);
call('GET', '/trips/create');
call('POST', '/trips', ['trip_number' => 'T84', 'foreman_id' => (string) $f, 'begins_on' => '2026-12-01', 'ends_on' => '', 'notes' => '', 'rows' => [
    ['job_number' => 'RB-1', 'job_date' => '2026-12-02', 'activity' => 'pickup'],
]]);
$t = (int) Database::fetchValue("SELECT id FROM trips WHERE trip_number = 'T84'");
$html = call('GET', "/trips/{$t}")->body();
preg_match('~<tbody>\s*<tr>(.*?)</tr>~s', $html, $m);
$cells = preg_split('~<td~', $m[1] ?? '') ?: [];
$first = $cells[1] ?? '';
$last = end($cells) ?: '';
check(str_contains($first, '>RB-1</a>') && !str_contains($first, 'Remove') && !str_contains($first, '>Move<'), 'the Job # cell has only the job link');
check(str_contains($last, '>Remove</button>') && str_contains($last, '>Move</a>') && strpos($last, '>Move</a>') < strpos($last, '>Remove</button>'), 'Move and Remove are in the last cell, Remove at the far right');
check(str_contains($html, '>Actions</th>'), 'the column is headed Actions');
check(str_contains($last, 'data-confirm="Remove the'), 'Remove still asks before it does anything');
preg_match_all('~<tr[^>]*>(.*?)</tr>~s', (string) preg_replace('~.*<table[^>]*jt-table[^>]*>(.*?)</table>.*~s', '$1', $html), $rows);
$widths = array_map(static function (string $r): int {
    $n = 0;
    preg_match_all('~<t[dh]([^>]*)>~', $r, $c);
    foreach ($c[1] as $attrs) {
        $n += preg_match('~colspan="(\d+)"~', $attrs, $cs) ? (int) $cs[1] : 1;
    }
    return $n;
}, $rows[1]);
check(count(array_unique($widths)) === 1, 'every row of the table (head, entries, totals) has the same number of columns: ' . json_encode($widths));

$viewer = make_user('Staff', 'p84-staff@example.com');
fresh_session();
sign_in($viewer);
$page = call('GET', "/trips/{$t}");
check($page->status() !== 200 || (!str_contains($page->body(), '>Actions</th>') && !str_contains($page->body(), '>Remove</button>')), 'someone who may not manage trips sees no Actions column');
