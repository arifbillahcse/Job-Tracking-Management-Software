<?php

declare(strict_types=1);

/**
 * v1.10.0 added Driver Tracking / Job Tracking buttons at the top of every page; v1.41.0 removed them at the client's request (no longer
 * needed). This checks they are gone, also when old addresses are still saved in the settings table. Included by tests/run.php.
 */

use App\Core\Database;

section('Tracking buttons: removed (v1.41.0)');
fresh_db();
fresh_session();
sign_in(make_user('Admin', 'p26-admin@example.com'));
$now = gmdate('Y-m-d H:i:s');
Database::execute("INSERT INTO settings (setting_key, setting_value, updated_at) VALUES ('tracking_driver_url', 'https://app.bhrelocationinc.com/', ?), ('tracking_job_url', 'http://app.americanprovanline.com/', ?)", [$now, $now]);
foreach (['/dashboard', '/jobs', '/settings'] as $path) {
    $html = call('GET', $path)->body();
    check(!str_contains($html, 'jt-tracklinks') && !str_contains($html, 'Driver Tracking') && !str_contains($html, 'Job Tracking'), "no tracking button on {$path}, even with an old address saved");
}
check(!str_contains(call('GET', '/settings')->body(), 'tracking_driver_url'), 'Settings no longer asks for the addresses');
check(!class_exists('App\\Services\\TrackingLinks'), 'the code for the buttons is gone');
