<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Repositories\JobRepository;
use App\Validation\JobRules;

/**
 * Business rules for jobs: which fields a user may write, financial-field
 * visibility, change detection, optimistic locking and audit entries.
 */
final class JobService
{
    /** Columns any editor may write. Status, carrier and dispatch fields are NOT here: they change only through the Phase 3 workflow. */
    private const EDITABLE = [
        'job_number', 'customer_first_name', 'customer_last_name', 'pickup_date', 'first_available_date',
        'from_location', 'to_location', 'job_location', 'cf', 'estimated_cf', 'notes', 'customer_phone', 'customer_phone_2', 'customer_email',
        'job_lot', 'color', 'job_range', 'pads', 'broker', 'pickup_time', 'reference',
        'confirmed', 'e_signed', 'job_docs', 'bill_of_lading',
    ];

    /** Yes / no ticks: a ticked box posts 1, an unticked box posts nothing, and both are stored as 1 / 0. */
    public const CHECKS = ['confirmed' => 'Confirmed', 'e_signed' => 'E-Signed', 'job_docs' => 'Job Docs', 'bill_of_lading' => 'Bill of Lading'];

    /** Columns only users with jobs.edit_financials may write. */
    private const FINANCIAL = ['balance', 'storage_fee_override', 'estimated_total', 'deposit', 'grand_total', 'bh_total', 'paid', 'discount', 'paid_at_delivery', 'carrier_rate'];

    /** Writable only while the job is In Transit (to correct a typo); otherwise they change through the workflow. */
    private const CARRIER = ['carrier_name', 'driver_name', 'driver_phone'];

    private const DECIMAL = ['cf', 'estimated_cf', 'balance', 'storage_fee', 'storage_fee_override', 'estimated_total', 'deposit', 'grand_total', 'bh_total', 'paid', 'discount', 'paid_at_delivery', 'carrier_rate'];

    public function __construct(private JobRepository $jobs = new JobRepository())
    {
    }

    /** Seeing the figures needs either financial permission (editing implies being able to see). */
    public function canSeeFinancials(): bool
    {
        return Auth::can('jobs.view_financials') || Auth::can('jobs.edit_financials');
    }

    /** Assigning a foreman or a trip changes trips, so it needs the permission to manage them. */
    public function canAssign(): bool
    {
        return Auth::can('trips.manage');
    }

    public function canEditFinancials(): bool
    {
        return Auth::can('jobs.edit_financials');
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        $job = $this->jobs->find($id);
        return $job === null ? null : $this->forViewer($job);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findTrashed(int $id): ?array
    {
        $job = $this->jobs->findTrashed($id);
        return $job === null ? null : $this->forViewer($job);
    }

    /** Number of jobs matching the criteria. */
    public function count(JobCriteria $criteria): int
    {
        return $this->jobs->count($criteria);
    }

    /**
     * One page of jobs for a list screen, with financial fields stripped for users who may not see them.
     *
     * @return array<int,array<string,mixed>>
     */
    public function search(JobCriteria $criteria, int $limit, int $offset): array
    {
        return array_map(fn (array $job): array => $this->forViewer($job), $this->jobs->fetch($criteria, $limit, $offset));
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function trashed(): array
    {
        return array_map(fn (array $job): array => $this->forViewer($job), $this->jobs->trashed());
    }

    /**
     * Remove figures the current user is not allowed to see. Done in the service, not just
     * in the template, so a forgotten template check can never leak them.
     *
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    public function forViewer(array $job): array
    {
        if (!$this->canSeeFinancials()) {
            unset($job['balance'], $job['storage_fee'], $job['storage_fee_override'], $job['storage_rate'], $job['storage_paid']);
            foreach (JobRules::MONEY_FIELDS as $field) {
                unset($job[$field]);
            }
        }
        return $job;
    }

    /**
     * @param array<string,mixed> $input validated form data
     */
    public function create(array $input): int
    {
        $row = $this->writable($input);
        $row['status'] = 'booked';

        if ($this->canEditFinancials()) {
            $row += $this->financialRow($input); // an empty storage fee override means automatic
        }
        if ($this->canAssign()) {
            $row += $this->assignmentRow($input);
        }

        $id = $this->jobs->create($row, Auth::id());
        AuditService::record('job_created', 'job', $id, null, $row);
        InvoiceService::relinkLines(); // an invoice line already typed with this job number is linked to the new job
        if (($row['broker'] ?? null) !== null) {
            CompanyService::relinkJobs($id); // the link to the broker company follows the broker name
        }
        StorageFeeService::settle($id, true);
        if (($row['trip_id'] ?? null) !== null) {
            (new TripService())->ensureRow($id, (int) $row['trip_id']);
        }
        return $id;
    }

    /**
     * @param array<string,mixed> $input validated form data
     * @param string $loadedAt the job's updated_at as it was when the edit form was opened
     * @return array{ok:bool,conflict:bool,changed:array<int,string>}
     */
    public function update(int $id, array $input, string $loadedAt): array
    {
        $current = $this->jobs->find($id);
        if ($current === null) {
            return ['ok' => false, 'conflict' => false, 'changed' => []];
        }

        // Optimistic locking: someone else saved this job after the form was opened.
        if ($loadedAt === '' || $loadedAt !== (string) $current['updated_at']) {
            return ['ok' => false, 'conflict' => true, 'changed' => []];
        }

        $row = $this->writable($input);
        if ($this->canEditFinancials()) {
            if (JobPaymentService::count($id) > 0) {
                $input['paid'] = $current['paid']; // v1.62.0: with recorded payments, Paid is their running total (locked on the form)
            }
            $row += $this->financialRow($input);
        }
        if ($this->canAssign()) {
            $row += $this->assignmentRow($input);
        }
        if (in_array((string) $current['status'], ['staged', 'in_transit'], true)) {
            foreach (self::CARRIER as $column) {
                $row[$column] = $this->normalize($column, $input[$column] ?? null);
            }
        }
        // Dates that exist once a job has moved on can be corrected (the workflow sets them to today on the click).
        if (in_array((string) $current['status'], ['in_transit', 'delivered'], true)) {
            $row['loaded_date'] = $this->normalize('loaded_date', $input['loaded_date'] ?? null);
        }
        if ((string) $current['status'] === 'delivered') {
            $row['delivery_date'] = $this->normalize('delivery_date', $input['delivery_date'] ?? ($current['delivery_date'] ?? null));
            if ($row['delivery_date'] !== null) {
                $row['delivered_at'] = $row['delivery_date'] . ' 00:00:00';
            }
        }

        $old = [];
        $new = [];
        foreach ($row as $column => $value) {
            $before = $this->normalize($column, $current[$column] ?? null);
            if ($before !== $value) {
                $old[$column] = $before;
                $new[$column] = $value;
            }
        }

        if ($new === []) {
            return ['ok' => true, 'conflict' => false, 'changed' => []];
        }

        $this->jobs->update($id, $new, Auth::id());
        AuditService::record('job_updated', 'job', $id, $old, $new);
        if (array_key_exists('carrier_name', $new)) {
            CarrierService::relinkJobs($id); // the link to the carrier follows the carrier name
        }
        if (array_key_exists('driver_name', $row)) {
            DriverService::remember($row['driver_name'], $row['driver_phone'] ?? null); // a driver typed here is saved for next time
        }
        if (array_key_exists('driver_name', $new)) {
            DriverService::relinkJobs($id); // the link to the driver follows the driver name
        }
        if (array_key_exists('broker', $new)) {
            CompanyService::relinkJobs($id); // and the link to the broker company follows the broker name
        }
        if (array_key_exists('job_number', $new)) {
            InvoiceService::followJobNumber($id); // v1.64.1: its invoice lines show the new number (and stay linked when saved again)
            InvoiceService::relinkLines(); // an invoice line typed with the new number is linked to this job
        }
        if (array_key_exists('job_number', $new) || array_key_exists('customer_first_name', $new) || array_key_exists('customer_last_name', $new)) {
            self::refreshTripCopies($id); // v1.63.0: the trip entries show the job's new number and customer
        }
        foreach (['from_location', 'to_location'] as $place) {
            if (array_key_exists($place, $new)) {
                // v1.64.0: trip entries that still had the job's old From / To take the new one (an entry with its own place keeps it)
                \App\Core\Database::execute(
                    "UPDATE trip_jobs SET {$place} = ? WHERE job_id = ? AND ({$place} IS NULL OR {$place} = ?)",
                    [$new[$place], $id, (string) ($old[$place] ?? '')]
                );
            }
        }
        if (array_key_exists('balance', $new) || array_key_exists('job_number', $new)) {
            InvoiceService::syncJobBalances($id); // v1.53.0: the Bal. Due on its open invoices follows the job
        }
        // CF, dates or an override may have changed the fee (a delivered job's frozen fee is redone only for those)
        StorageFeeService::settle($id, array_intersect(array_keys($new), StorageFeeService::RECALC_FIELDS) !== []);
        if (isset($new['trip_id']) && $new['trip_id'] !== null) {
            (new TripService())->ensureRow($id, (int) $new['trip_id']);
        }

        return ['ok' => true, 'conflict' => false, 'changed' => array_keys($new)];
    }

    /**
     * v1.63.0 (client: "when I edit and enter a new job id, after going to the trip it shows the old one"): a trip entry keeps a copy of
     * its job's number and customer name; they are brought up to date when the job is renamed. Returns the number of entries changed.
     */
    public static function refreshTripCopies(int $jobId): int
    {
        $job = \App\Core\Database::fetchOne('SELECT job_number, customer_first_name, customer_last_name FROM jobs WHERE id = ?', [$jobId]);
        if ($job === null) {
            return 0;
        }
        $name = trim((string) $job['customer_first_name'] . ' ' . (string) $job['customer_last_name']);
        return \App\Core\Database::execute(
            'UPDATE trip_jobs SET job_number = ?, customer_name = ? WHERE job_id = ? AND (job_number <> ? OR customer_name IS NULL OR customer_name <> ?)',
            [(string) $job['job_number'], $name, $jobId, (string) $job['job_number'], $name]
        );
    }

    public function delete(int $id): bool
    {
        $job = $this->jobs->find($id);
        if ($job === null || !$this->jobs->softDelete($id, Auth::id())) {
            return false;
        }
        AuditService::record('job_deleted', 'job', $id, ['job_number' => $job['job_number'], 'status' => $job['status']]);
        return true;
    }

    public function restore(int $id): bool
    {
        $job = $this->jobs->findTrashed($id);
        if ($job === null || !$this->jobs->restore($id, Auth::id())) {
            return false;
        }
        AuditService::record('job_restored', 'job', $id, null, ['job_number' => $job['job_number']]);
        return true;
    }

    /**
     * Whitelist and normalise the editable columns; anything else in the input (status, carrier, ...) is dropped.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function writable(array $input): array
    {
        $row = [];
        foreach (self::EDITABLE as $column) {
            $row[$column] = $this->normalize($column, $input[$column] ?? null);
        }
        return $row;
    }

    /**
     * The money columns of the form. Balance is never empty (0.00); the others stay empty when nothing is typed.
     *
     * @param array<string,mixed> $input
     * @return array<string,?string>
     */
    private function financialRow(array $input): array
    {
        $row = [];
        foreach (self::FINANCIAL as $column) {
            $row[$column] = $this->decimal($input[$column] ?? null);
        }
        $row = self::deriveMoney($row);
        $row['balance'] ??= '0.00';
        return $row;
    }

    /**
     * Total to BH and Balance due are calculated here, so whatever the form posted for them is not validated or used
     * (the form shows calculated values, which can be negative: a refund or a credit).
     *
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    public static function withoutCalculated(array $post): array
    {
        $filled = static fn (string $k): bool => isset($post[$k]) && is_scalar($post[$k]) && trim((string) $post[$k]) !== '';
        $bhAvailable = $filled('grand_total') || $filled('deposit');
        if ($bhAvailable) {
            unset($post['bh_total']);
        } else {
            $bhAvailable = $filled('bh_total');
        }
        if ($bhAvailable) {
            unset($post['balance']);
        }
        return $post;
    }

    /**
     * The client's money rules, always applied (a blank amount counts as 0):
     *   Total to BH (bh_total) = Grand total - Deposit;   Balance due = Total to BH - Paid - Discount - Paid at delivery
     *   (Discount v1.31.0; Paid at delivery comes off since v1.49.0, the client's answer; a blank amount is 0).
     * Nothing is calculated when there is nothing to calculate from: with no Grand total and no Deposit a typed Total to BH is kept,
     * and with no Total to BH a typed Balance is kept. A job paid more than it owes gets a negative balance (a credit).
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function deriveMoney(array $row): array
    {
        $cents = static fn (mixed $v): ?int => ($v === null || $v === '' || !is_numeric($v)) ? null : (int) round((float) $v * 100);
        $fmt = static fn (int $c): string => number_format($c / 100, 2, '.', '');
        $grand = $cents($row['grand_total'] ?? null);
        $deposit = $cents($row['deposit'] ?? null);
        if ($grand !== null || $deposit !== null) {
            $row['bh_total'] = $fmt(($grand ?? 0) - ($deposit ?? 0));
        }
        $bh = $cents($row['bh_total'] ?? null);
        if ($bh !== null) {
            $row['balance'] = $fmt($bh - ($cents($row['paid'] ?? null) ?? 0) - ($cents($row['discount'] ?? null) ?? 0) - ($cents($row['paid_at_delivery'] ?? null) ?? 0));
        }
        return $row;
    }

    /**
     * The job's foreman and trip (already resolved and checked by TripService::resolveAssignment()).
     *
     * @param array<string,mixed> $input
     * @return array{foreman_id:?string,trip_id:?string}
     */
    private function assignmentRow(array $input): array
    {
        $id = static fn (mixed $v): ?string => ($v === null || $v === '' || !ctype_digit((string) $v) || (int) $v < 1) ? null : (string) (int) $v;
        return ['foreman_id' => $id($input['foreman_id'] ?? null), 'trip_id' => $id($input['trip_id'] ?? null)];
    }

    private function normalize(string $column, mixed $value): ?string
    {
        if (array_key_exists($column, self::CHECKS)) {
            return in_array($value, [1, '1', true, 'on'], true) ? '1' : '0';
        }
        if (in_array($column, self::DECIMAL, true)) {
            return $this->decimal($value);
        }
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    private function decimal(mixed $value): ?string
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        return number_format((float) $value, 2, '.', '');
    }
}
