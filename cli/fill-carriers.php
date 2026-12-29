<?php

declare(strict_types=1);

/**
 * v1.84.0, one-time catch-up: fill in the empty Carrier / Driver / driver phone of jobs on an open carrier invoice (DI) from that
 * invoice. Needed for jobs added after their invoice was typed, before v1.84.0 (newer ones are filled in by themselves).
 *   php cli/fill-carriers.php           shows what would be filled in, changes nothing
 *   php cli/fill-carriers.php --apply   fills it in (only empty fields; nothing is overwritten; each change is in the job's history)
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\App;
use App\Services\InvoiceService;

App::boot();

$apply = in_array('--apply', $argv, true);
$rows = InvoiceService::fillAllCarrierInvoices(!$apply);
$label = ['carrier_name' => 'carrier', 'driver_name' => 'driver', 'driver_phone' => 'phone'];
foreach ($rows as $r) {
    $parts = [];
    foreach ($r['set'] as $field => $value) {
        $parts[] = ($label[$field] ?? $field) . ' = ' . $value;
    }
    printf("  %s  from %s: %s\n", $r['job'], $r['invoice'], implode(', ', $parts));
}
if ($rows === []) {
    echo "Nothing to fill in: every job on a carrier invoice already has its carrier and driver.\n";
} elseif ($apply) {
    printf("%d job(s) filled in.\n", count($rows));
} else {
    printf("%d job(s) would be filled in. Nothing was changed. Run again with --apply to fill them in.\n", count($rows));
}
