<?php

declare(strict_types=1);

/**
 * Default values for the editable `settings` table. Seeded only when a key is
 * missing, so changes made in the database (or the Phase 7 settings page) survive re-seeding.
 */
return [
    'company_name' => 'Job Tracker',
    // A job is "ready for delivery" when its 1st available date is within this many days (assumption A2).
    'ready_threshold_days' => '30',
    // Which date the Ready / More Than 30 Days rule counts from: 'first_available' or 'pickup' (default since 1.3.1: the client asked for the 30-day rule to count from the Pickup Date; a job without one uses its 1st available date). Assumption L1.
    'section_basis' => 'pickup',
    'currency_symbol' => '$',
    'timezone' => 'UTC',
    'page_size' => '25',
    // Automatic storage fee = CF x rate, charged once a job has waited more than N days (assumption J1).
    'storage_fee_rate' => '0.6',
    'storage_fee_after_days' => '30',
    'storage_fee_basis' => 'pickup', // or 'first_available' or 'loaded' (assumption N1)
    // 'monthly' = CF x rate x months stayed, no prorating (the client's sheet); 'once' = CF x rate a single time (assumption N2).
    'storage_fee_mode' => 'monthly',
    // The fixed list of carriers, one name per line. Empty = no carrier is required; with names, a job needs one of them to go In Transit (v1.9.0).
    'carriers' => '',
    // Printed at the top of the Carrier Statement (v1.13.0). All optional; empty lines are not printed.
    'company_address' => '',
    'company_phone' => '',
    'company_dot' => '',
    'company_mc' => '',
    // v1.66.0 (temporary): administrators see "What's new" (the changelog) until this date; empty = switched off.
    'whats_new_until' => '2027-01-10',
];
