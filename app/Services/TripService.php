<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Validator;
use App\Repositories\TripRepository;
use App\Validation\TripRules;

/**
 * Business rules for foreman trips: validation of the header and the job rows, who may see or change the
 * money, optimistic locking and audit entries.
 *
 * Job rows are matched to real jobs by job number. The job number, customer name and "from" are copied onto the row
 * so the trip still reads correctly if the job is edited later. A user without trips.financials never sees the
 * expense columns, and saving a trip never wipes expenses they could not see.
 */
final class TripService
{
    /** What a row records: the same job can be on a trip several times, once per activity and date. */
    public const ACTIVITIES = ['pickup' => 'Pickup', 'delivery' => 'Delivery', 'other' => 'Other'];

    /** One entry per job per day unless TRIP_SAME_DAY_ENTRIES=true (assumption BB2). */
    public static function sameDayAllowed(): bool
    {
        return (bool) \App\Core\Config::get('app.trips.same_day_entries', false);
    }

    private const TEXT = ['job_number', 'job_date', 'activity', 'from_location', 'to_location', 'foreman_id', 'bh', 'broker', 'remark'];

    /** Job rows one trip may hold. Each row posts up to 12 fields and PHP drops everything past max_input_vars (default 1000), so more would be cut off silently. */
    public const MAX_ROWS = 60;
    /** Rows (blank spares included) read from one request at all, so a hostile body cannot make the server validate thousands of rows. */
    private const MAX_POSTED = 120;

    public function __construct(private TripRepository $trips = new TripRepository())
    {
    }

    public function canSeeFinancials(): bool
    {
        return Auth::can('trips.financials');
    }

    /**
     * v1.72.0 (client: "the same job is put on the trip again and again when a pickup takes a couple of days, but Total to BH
     * should be only 1 time"): within one trip a job's Total to BH counts once, on its first entry by date (the rows come
     * date-sorted) that has an amount. Later entries of the same job keep their stored figure in the database, but show and
     * add up nothing; 'total_to_bh_counted_on' names the date of the entry that counts ('' when that entry has no date).
     * A job is the linked job id, or the job number for an entry not linked to a job.
     *
     * @param array<int,array<string,mixed>> $rows one trip's entries, oldest first, total_to_bh already filled from the job
     * @return array<int,array<string,mixed>>
     */
    public static function totalToBhOnce(array $rows): array
    {
        $counted = [];
        foreach ($rows as $k => $r) {
            $key = self::sameJobKey($r);
            if ($key === null || ($r['total_to_bh'] ?? null) === null || $r['total_to_bh'] === '') {
                continue;
            }
            if (array_key_exists($key, $counted)) {
                $rows[$k]['total_to_bh'] = null;
                $rows[$k]['total_to_bh_from_job'] = false;
                $rows[$k]['total_to_bh_counted_on'] = $counted[$key];
                continue;
            }
            $counted[$key] = (string) ($r['job_date'] ?? '');
        }
        return $rows;
    }

    /** @param array<string,mixed> $row  @return string|null what makes two trip entries "the same job" (null: cannot tell) */
    public static function sameJobKey(array $row): ?string
    {
        if (($row['job_id'] ?? null) !== null && (int) $row['job_id'] > 0) {
            return 'id:' . (int) $row['job_id'];
        }
        $number = mb_strtolower(trim((string) ($row['job_number'] ?? '')));
        return $number === '' ? null : 'no:' . $number;
    }

    /** @return array<string,mixed>|null the trip with its rows (expenses removed when the user may not see them) */
    public function find(int $id): ?array
    {
        $trip = $this->trips->find($id);
        if ($trip === null) {
            return null;
        }
        $rows = $this->trips->rows($id);
        $trip = $this->forViewer($trip);
        // Total to BH comes from the job's own Total to BH by default (an entry's own figure wins). Only for people who may see job money.
        $jobMoney = Auth::can('jobs.view_financials') || Auth::can('jobs.edit_financials');
        $shown = array_map(static function (array $r) use ($jobMoney): array {
            $r['total_to_bh_from_job'] = false;
            if (($r['total_to_bh'] ?? null) === null && $jobMoney && ($r['job_bh_total'] ?? null) !== null) {
                $r['total_to_bh'] = $r['job_bh_total'];
                $r['total_to_bh_from_job'] = true;
            }
            return $r;
        }, $rows);
        $shown = self::totalToBhOnce($shown);
        $trip['total_mileage'] = ($trip['mile_start'] ?? null) !== null && ($trip['mile_end'] ?? null) !== null && (float) $trip['mile_end'] >= (float) $trip['mile_start']
            ? number_format((float) $trip['mile_end'] - (float) $trip['mile_start'], 2, '.', '') : null;
        $trip['total_gallons'] = null;
        $trip['mpg'] = null;
        $trip['rows'] = array_map(fn (array $r): array => $this->rowForViewer($r), $shown);
        $trip['totals'] = $this->canSeeFinancials() ? TripTotals::forRows($rows) : null;
        $trip['sheet_totals'] = null;
        if ($trip['totals'] !== null) {
            // The client's closing sheet: "ALL EXP" = Diesel + Hotels + Helpers + MISC; the Foreman column is summed on its own.
            $pay = 0;
            $addio = 0;
            $toBh = 0;
            $bh = 0;
            foreach ($shown as $r) {
                $pay += ($r['foreman_pay'] ?? null) === null ? 0 : (int) round((float) $r['foreman_pay'] * 100);
                $addio += ($r['addio'] ?? null) === null ? 0 : (int) round((float) $r['addio'] * 100);
                $toBh += ($r['total_to_bh'] ?? null) === null ? 0 : (int) round((float) $r['total_to_bh'] * 100);
                // BH is free text; only an amount (1000, 970.15, $1,815.00) is added up, a note such as "cash" is not.
                $text = str_replace([',', '$', ' '], '', (string) ($r['bh'] ?? ''));
                $bh += preg_match('/^-?\d+(\.\d+)?$/', $text) === 1 ? (int) round((float) $text * 100) : 0;
            }
            $t = $trip['totals'];
            // The collections and the fuel gallons (v1.34.0): plain sums, not part of "Total expenses".
            $collected = array_fill_keys(TripRepository::COLLECTED, 0);
            foreach ($shown as $r) {
                foreach (TripRepository::COLLECTED as $c) {
                    $collected[$c] += ($r[$c] ?? null) === null ? 0 : (int) round((float) $r[$c] * 10 ** self::places($c));
                }
            }
            $trip['total_gallons'] = $collected['gallon'] > 0 ? number_format($collected['gallon'] / 1000, 3, '.', '') : null;
            $trip['mpg'] = $trip['total_gallons'] !== null && $trip['total_mileage'] !== null ? number_format((float) $trip['total_mileage'] / (float) $trip['total_gallons'], 2, '.', '') : null;
            $trip['sheet_totals'] = array_map(static fn (int $c, string $k): string => number_format($c / 10 ** self::places($k), self::places($k), '.', ''), $collected, array_keys($collected));
            $trip['sheet_totals'] = array_combine(array_keys($collected), $trip['sheet_totals']) + [
                'foreman_pay' => number_format($pay / 100, 2, '.', ''),
                'addio' => number_format($addio / 100, 2, '.', ''),
                'total_to_bh' => number_format($toBh / 100, 2, '.', ''),
                'bh' => number_format($bh / 100, 2, '.', ''),
                'all_exp' => number_format(((int) round((float) $t['diesel'] * 100) + (int) round((float) $t['hotels'] * 100) + (int) round((float) $t['helper'] * 100) + (int) round((float) $t['misc'] * 100)) / 100, 2, '.', ''),
            ];
        }
        return $trip;
    }

    /**
     * The foreman-wise report: one line per foreman plus the grand total. Expense columns are left out
     * (counts only) for a user without trips.financials.
     *
     * @return array{rows:array<int,array<string,mixed>>,totals:array<string,string|int>,money:bool}
     */
    public function foremanReport(TripCriteria $criteria): array
    {
        $money = $this->canSeeFinancials();
        $rows = [];
        $cents = array_fill_keys([...TripRepository::MONEY, 'total'], 0);
        $trips = 0;
        $entries = 0;
        foreach ($this->trips->foremanReport($criteria) as $r) {
            $line = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'active' => (int) $r['active'], 'trips' => (int) $r['trips'], 'jobs' => (int) $r['jobs'], 'entries' => (int) $r['entries']];
            $trips += $line['trips'];
            $entries += $line['entries'];
            if ($money) {
                $lineCents = 0;
                foreach (TripRepository::MONEY as $m) {
                    $c = (int) round((float) $r[$m] * 100);
                    $line[$m] = number_format($c / 100, 2, '.', '');
                    $cents[$m] += $c;
                    $lineCents += $c;
                }
                $line['total'] = number_format($lineCents / 100, 2, '.', '');
                $cents['total'] += $lineCents;
            }
            $rows[] = $line;
        }
        // Jobs are counted once however many days (entries) they have on a trip; the total counts a job once across foremen too.
        $totals = ['trips' => $trips, 'jobs' => $this->trips->reportJobTotal($criteria), 'entries' => $entries];
        if ($money) {
            foreach ($cents as $k => $c) {
                $totals[$k] = number_format($c / 100, 2, '.', '');
            }
        }
        return ['rows' => $rows, 'totals' => $totals, 'money' => $money];
    }

    /** @return array<int,array<string,mixed>> foremen to choose from on a job form (the active ones plus the current one) */
    public function foremanOptions(?int $currentId = null): array
    {
        return (new \App\Repositories\ForemanRepository())->options($currentId);
    }

    /** @return array<int,array<string,mixed>> the newest live trips to choose from on a job form (plus the current one) */
    public function tripOptions(?int $currentId = null): array
    {
        return $this->trips->choices($currentId);
    }

    /**
     * Decide a job's foreman and trip from what was chosen on the job form. A trip brings its own foreman (a job cannot be
     * on one foreman's trip and belong to another); without a trip the chosen foreman is used.
     *
     * @param array<string,mixed>|null $current the job as stored (edit), or null (new job)
     * @return array{foreman_id:?string,trip_id:?string,errors:array<string,array<int,string>>,note:?string}
     */
    public function resolveAssignment(mixed $foremanId, mixed $tripId, ?array $current = null): array
    {
        $int = static fn (mixed $v): ?int => ($v === null || $v === '' || !ctype_digit((string) $v) || (int) $v < 1) ? null : (int) $v;
        $foremanId = $int($foremanId);
        $tripId = $int($tripId);
        $errors = [];
        $note = null;

        if ($tripId !== null) {
            $trip = $this->trips->find($tripId);
            if ($trip === null) {
                $errors['trip_id'][] = 'That trip does not exist (or was deleted).';
            } else {
                if ($foremanId !== null && $foremanId !== (int) $trip['foreman_id']) {
                    $note = 'The foreman was set to ' . $trip['foreman_name'] . ', the foreman of trip ' . $trip['trip_number'] . '.';
                }
                $foremanId = (int) $trip['foreman_id'];
            }
        } elseif ($foremanId !== null) {
            $foreman = (new \App\Repositories\ForemanRepository())->find($foremanId);
            if ($foreman === null) {
                $errors['foreman_id'][] = 'That foreman does not exist.';
            } elseif ((int) $foreman['active'] !== 1 && (int) ($current['foreman_id'] ?? 0) !== $foremanId) {
                $errors['foreman_id'][] = 'Foreman ' . $foreman['name'] . ' is inactive. Choose an active foreman.';
            }
        }

        return ['foreman_id' => $foremanId === null ? null : (string) $foremanId, 'trip_id' => $tripId === null ? null : (string) $tripId, 'errors' => $errors, 'note' => $note];
    }

    /**
     * Makes sure the trip has a row for this job (a job assigned to a trip appears on the trip), without touching the job.
     * Never removes or changes a row, so expenses already entered stay.
     */
    public function ensureRow(int $jobId, int $tripId): void
    {
        $this->addJobRow($tripId, $jobId);
    }

    /** @return array<int,array<string,mixed>> the live trips a job is on (for the Job Details page) */
    public function forJob(int $jobId): array
    {
        return $this->trips->forJob($jobId);
    }

    /** @return array<int,array<string,mixed>> trips the job could still be added to */
    public function choicesForJob(int $jobId): array
    {
        return $this->trips->choicesForJob($jobId);
    }

    /**
     * Adds a job to the end of an existing trip (no expenses yet). The row copies the job's number, customer and From, and its
     * Date is the job's pickup date.
     *
     * @return string 'ok', 'no_trip', 'no_job' or 'already'
     */
    public function addJob(int $tripId, int $jobId, ?string $date = null, ?string $activity = null, bool $allowRepeat = false): string
    {
        $firstEntry = !array_filter($this->trips->rows($tripId), static fn (array $r): bool => (int) $r['job_id'] === $jobId);
        $result = $this->addJobRow($tripId, $jobId, $date, $activity, $allowRepeat);
        if ($result === 'ok' && $firstEntry) {
            // The job is now assigned to this trip, and to its foreman (a second entry of the same job changes nothing).
            \App\Core\Database::execute('UPDATE jobs SET trip_id = ?, foreman_id = ? WHERE id = ?', [$tripId, (int) $this->trips->find($tripId)['foreman_id'], $jobId]);
        }
        return $result;
    }

    /**
     * Records ONE daily entry of an existing job on a trip, with that day's own expenses (the "Add daily entry" form on the trip page).
     * It refers to the job by id and never creates a job. The same job may have an entry on every date of the trip; the exact same
     * job + date twice is refused (unless same-day entries are switched on). A job that was only assigned to the trip (an undated,
     * empty placeholder entry) has that placeholder filled in instead of getting a second line.
     *
     * @param array<string,mixed> $input job_number, job_date, activity, from_location, to_location, foreman_id, bh, remark, the expense and sheet fields
     * @return array{result:string,errors:array<int,string>,date:?string,job:string}
     *         result: 'ok', 'no_trip', 'no_number', 'no_job' (unknown number), 'same_day' or 'invalid'
     */
    public function addEntry(int $tripId, array $input): array
    {
        $trip = $this->trips->find($tripId);
        $withMoney = $this->canSeeFinancials();
        $clean = [];
        foreach ([...self::TEXT, ...TripRepository::MONEY, ...TripRepository::SHEET_AMOUNTS, ...TripRepository::SHEET_TEXT] as $field) {
            $value = $input[$field] ?? '';
            $clean[$field] = is_scalar($value) ? trim((string) $value) : '';
        }
        $out = static fn (string $result, array $errors = [], ?string $date = null): array => ['result' => $result, 'errors' => $errors, 'date' => $date, 'job' => $clean['job_number']];
        if ($trip === null) {
            return $out('no_trip');
        }
        if ($clean['job_number'] === '') {
            return $out('no_number');
        }
        $job = $this->trips->findJobByNumber($clean['job_number']);
        if ($job === null) {
            return $out('no_job');
        }
        $validator = Validator::make($clean, TripRules::row($withMoney), TripRules::labels());
        if (!$validator->passes()) {
            return $out('invalid', array_merge(...array_values($validator->errors())));
        }
        $valid = $validator->validated();
        $date = ($valid['job_date'] ?? null) ?: null;

        $placeholder = null;
        foreach ($this->trips->rows($tripId) as $row) {
            if ((int) $row['job_id'] !== (int) $job['id']) {
                continue;
            }
            if ($date !== null && !self::sameDayAllowed() && (string) ($row['job_date'] ?? '') === $date) {
                return $out('same_day', [], $date);
            }
            if ($placeholder === null && self::isPlaceholder($row)) {
                $placeholder = $row;
            }
        }
        $hadRow = (bool) array_filter($this->trips->rows($tripId), static fn (array $r): bool => (int) $r['job_id'] === (int) $job['id']);

        $row = [
            'job_id' => (int) $job['id'], 'job_number' => (string) $job['job_number'],
            'customer_name' => trim($job['customer_first_name'] . ' ' . $job['customer_last_name']),
            'job_date' => $date, 'activity' => ($valid['activity'] ?? null) ?: null,
            'from_location' => ($valid['from_location'] ?? null) ?: $job['from_location'],
            'to_location' => ($valid['to_location'] ?? null) ?: ($job['to_location'] ?? null),
            'foreman_id' => ($valid['foreman_id'] ?? null) !== null && ($valid['foreman_id'] ?? '') !== '' ? (int) $valid['foreman_id'] : (int) $trip['foreman_id'],
            'bh' => $valid['bh'] ?? null, 'broker' => $valid['broker'] ?? null, 'remark' => $valid['remark'] ?? null,
        ];
        foreach ([...TripRepository::MONEY, ...TripRepository::SHEET_AMOUNTS] as $field) {
            $row[$field] = $withMoney ? $this->decimal($valid[$field] ?? null, self::places($field)) : null;
        }
        if ($withMoney) {
            $row = self::deriveSheet($row);
        }

        if ($placeholder !== null && $date !== null) {
            $this->trips->fillRow((int) $placeholder['id'], $row, Auth::id());
        } else {
            $this->trips->appendRow($tripId, $row, Auth::id());
        }
        if (!$hadRow) {
            \App\Core\Database::execute('UPDATE jobs SET trip_id = ?, foreman_id = ? WHERE id = ?', [$tripId, (int) $trip['foreman_id'], (int) $job['id']]);
        }
        AuditService::record('trip_updated', 'trip', $tripId, ['jobs' => (int) $trip['job_count']], [
            'jobs_added' => [(string) $job['job_number'] . ($date !== null ? ' (' . $date . ($row['activity'] !== null ? ' ' . self::ACTIVITIES[$row['activity']] : '') . ')' : '')],
            ...($withMoney ? ['entry_expenses' => $this->entryTotal($row)] : []),
        ]);
        return $out('ok', [], $date);
    }

    /**
     * The client's sheet formulas (Forman_Closing.xlsx), always applied, a blank cell counting as 0 like the sheet:
     * Addio (Additional) = Grand - Job Beg;   Total to BH = Job Beg - Depo + Addio.
     * When Grand, Job Beg and Depo are all empty nothing is calculated and any figure typed in Addio / Total to BH is kept.
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function deriveSheet(array $row): array
    {
        $n = static fn ($v): ?int => ($v === null || $v === '') ? null : (int) round((float) $v * 100);
        $grand = $n($row['grand'] ?? null);
        $beg = $n($row['job_beg'] ?? null);
        $depo = $n($row['depo'] ?? null);
        if ($grand === null && $beg === null && $depo === null) {
            return $row;
        }
        $addio = ($grand ?? 0) - ($beg ?? 0);
        $row['addio'] = number_format($addio / 100, 2, '.', '');
        $row['total_to_bh'] = number_format((($beg ?? 0) - ($depo ?? 0) + $addio) / 100, 2, '.', '');
        return $row;
    }

    /** An undated entry with nothing in it: what assigning a job to a trip leaves behind, waiting for its first real entry. */
    private static function isPlaceholder(array $row): bool
    {
        foreach (['job_date', 'activity', 'bh', 'broker', 'remark', ...TripRepository::MONEY, ...TripRepository::SHEET_AMOUNTS] as $f) {
            if (($row[$f] ?? null) !== null && $row[$f] !== '') {
                return false;
            }
        }
        return true;
    }

    /** @param array<string,mixed> $row */
    private function entryTotal(array $row): string
    {
        return TripTotals::forRows([$row])['total'];
    }

    /**
     * @param bool $allowRepeat true: refuse only the same job + date + activity; false: refuse a job that is on the trip at all
     * @return string 'ok', 'no_trip', 'no_job' or 'already'
     */
    private function addJobRow(int $tripId, int $jobId, ?string $date = null, ?string $activity = null, bool $allowRepeat = false): string
    {
        $trip = $this->trips->find($tripId);
        if ($trip === null) {
            return 'no_trip';
        }
        $job = \App\Core\Database::fetchOne('SELECT id, job_number, customer_first_name, customer_last_name, pickup_date, from_location, to_location FROM jobs WHERE id = ? AND deleted_at IS NULL', [$jobId]);
        if ($job === null) {
            return 'no_job';
        }
        $date = $date ?: null;
        foreach ($this->trips->rows($tripId) as $row) {
            if ((int) $row['job_id'] !== $jobId) {
                continue;
            }
            if (!$allowRepeat) {
                return 'already';
            }
            if ($date !== null && !self::sameDayAllowed() && (string) ($row['job_date'] ?? '') === (string) $date) {
                return 'same_day'; // that day already has an entry for this job
            }
        }
        $this->trips->appendRow($tripId, [
            'job_id' => $jobId, 'job_number' => (string) $job['job_number'],
            'customer_name' => trim($job['customer_first_name'] . ' ' . $job['customer_last_name']),
            'job_date' => $date, 'activity' => $activity, 'from_location' => $job['from_location'],
            'to_location' => $job['to_location'] ?? null, 'foreman_id' => (int) $trip['foreman_id'],
        ], Auth::id());
        AuditService::record('trip_updated', 'trip', $tripId, ['jobs' => (int) $trip['job_count']], ['jobs_added' => [(string) $job['job_number'] . ($activity !== null ? ' (' . self::ACTIVITIES[$activity] . ($date !== null ? ' ' . $date : '') . ')' : '')]]);
        return 'ok';
    }

    /**
     * Dashboard figures for trips that began in the last 30 days; the expense total only with trips.financials.
     *
     * @return array{trips:int,jobs:int,expenses:?string}
     */
    public function dashboardFigures(): array
    {
        $f = $this->trips->recentFigures(\App\Core\Clock::addDays(\App\Core\Clock::today(), -30));
        return ['trips' => $f['trips'], 'jobs' => $f['jobs'], 'entries' => $f['entries'], 'expenses' => $this->canSeeFinancials() ? $f['expenses'] : null];
    }

    /** @return array<int,array<string,mixed>> the stored rows, expenses included (for prepare(): hidden expenses are kept) */
    public function existingRows(int $id): array
    {
        return $this->trips->rows($id);
    }

    /** @return array<int,array<string,mixed>> */
    public function search(TripCriteria $criteria, int $limit, int $offset): array
    {
        return array_map(fn (array $t): array => $this->forViewer($t), $this->trips->search($criteria, $limit, $offset));
    }

    public function count(TripCriteria $criteria): int
    {
        return $this->trips->count($criteria);
    }

    /**
     * Validate a posted trip form. Returns the clean header and rows, or the errors (keyed by field; row fields are "rows.N.field").
     *
     * @param array<string,mixed> $post
     * @param array<int,array<string,mixed>> $existingRows the trip's current rows (edit only), so hidden expenses are kept
     * @return array{header:?array<string,mixed>,rows:array<int,array<string,mixed>>,errors:array<string,array<int,string>>,warnings:array<int,string>}
     */
    public function prepare(array $post, ?int $ignoreId = null, array $existingRows = []): array
    {
        $validator = Validator::make($post, TripRules::header($ignoreId), TripRules::labels());
        $errors = $validator->passes() ? [] : $validator->errors();
        $header = $validator->passes() ? $validator->validated() : null;
        if ($header !== null && !empty($header['begins_on']) && !empty($header['ends_on']) && (string) $header['ends_on'] < (string) $header['begins_on']) {
            $errors['ends_on'][] = 'Trip ends cannot be before trip begins.';
        }
        if ($header !== null && ($header['mile_start'] ?? '') !== '' && ($header['mile_end'] ?? '') !== '' && (float) $header['mile_end'] < (float) $header['mile_start']) {
            $errors['mile_end'][] = 'Mile end cannot be less than mile start.';
        }

        $withMoney = $this->canSeeFinancials();
        $existing = [];
        foreach ($existingRows as $r) {
            $existing[(int) $r['id']] = $r;
        }

        $rows = [];
        $seen = [];
        $posted = is_array($post['rows'] ?? null) ? $post['rows'] : [];
        if (count($posted) > self::MAX_POSTED) {
            $errors['rows'][] = 'Too many rows were sent. A trip holds at most ' . self::MAX_ROWS . ' jobs; split a bigger trip into two.';
            $posted = [];
        }
        $number = 0;
        foreach ($posted as $index => $raw) {
            if (!is_array($raw)) {
                continue;
            }
            if (!empty($raw['remove']) && !empty($raw['id'])) {
                continue; // v1.61.0 (client: "delete individual jobs if it is a mistake, not the whole trip"): this entry is taken off on save
            }
            $clean = [];
            foreach ([...self::TEXT, ...TripRepository::MONEY, ...TripRepository::SHEET_AMOUNTS, ...TripRepository::SHEET_TEXT] as $field) {
                $value = $raw[$field] ?? '';
                $clean[$field] = is_scalar($value) ? trim((string) $value) : '';
            }
            if (implode('', $clean) === '') {
                continue; // a blank spare row
            }
            $number++;
            if ($number > self::MAX_ROWS) {
                $errors['rows'] = ['A trip holds at most ' . self::MAX_ROWS . ' jobs (PHP would cut off more); split a bigger trip into two.'];
                break;
            }
            $key = 'rows.' . (string) $index . '.';
            $labels = array_map(static fn (string $l): string => "Row {$number} {$l}", TripRules::labels());

            $rowValidator = Validator::make($clean, TripRules::row($withMoney), $labels);
            if (!$rowValidator->passes()) {
                foreach ($rowValidator->errors() as $field => $messages) {
                    $errors[$key . $field] = $messages;
                }
                continue;
            }
            $valid = $rowValidator->validated();

            // v1.63.0: a saved entry whose Job # was not changed stays linked to its own job (by id), even when that job was renamed
            // since and the entry still shows the old number; only a changed Job # is looked up by number.
            $saved = $existing[(int) ($raw['id'] ?? 0)] ?? null;
            $job = null;
            if ($saved !== null && ($saved['job_id'] ?? null) !== null && mb_strtolower((string) $saved['job_number']) === mb_strtolower((string) $valid['job_number'])) {
                // v1.64.0: also when that job is in the Trash, so a trip with a deleted job can still be saved (the entry stays as it is)
                $job = \App\Core\Database::fetchOne('SELECT id, job_number, customer_first_name, customer_last_name, pickup_date, from_location, to_location FROM jobs WHERE id = ?', [(int) $saved['job_id']]);
            }
            $job ??= $this->trips->findJobByNumber((string) $valid['job_number']);
            if ($job === null) {
                $errors[$key . 'job_number'][] = "Row {$number}: job \"{$valid['job_number']}\" was not found (check the job number; deleted jobs cannot be added). A trip entry is for a job that already exists; it never creates a job, so create the job first under Jobs.";
                continue;
            }
            // The date is what the user typed; it is never filled in (a daily entry is about a day the user names).
            $date = ($valid['job_date'] ?? null) ?: null;
            $activity = ($valid['activity'] ?? null) ?: null;
            // One Job # can have many daily entries on a trip, one per date. The exact same job + date twice is refused (a slip), unless
            // same-day entries are switched on. Entries without a date are never refused, but are noted.
            $entry = (int) $job['id'] . '|' . (string) $date;
            if ($date !== null && !self::sameDayAllowed() && isset($seen[$entry])) {
                $errors[$key . 'job_number'][] = "Row {$number}: job {$job['job_number']} already has an entry on {$date} in this trip. Each day is one entry: change that day's entry instead of adding another, or use another date.";
                continue;
            }
            $seen[$entry] = ($seen[$entry] ?? ['count' => 0, 'job' => (string) $job['job_number'], 'date' => $date]);
            $seen[$entry]['count']++;

            $keep = $existing[(int) ($raw['id'] ?? 0)] ?? null;
            $row = [
                'job_id' => (int) $job['id'],
                'job_number' => (string) $job['job_number'],
                'customer_name' => trim($job['customer_first_name'] . ' ' . $job['customer_last_name']),
                'job_date' => $date,
                'activity' => $activity,
                // From and To default to the job's own places; each entry can say otherwise (a delivery runs from the warehouse).
                'from_location' => ($valid['from_location'] ?? null) ?: $job['from_location'],
                'to_location' => ($valid['to_location'] ?? null) ?: ($job['to_location'] ?? null),
                // The foreman of an entry defaults to the trip's foreman.
                'foreman_id' => ($valid['foreman_id'] ?? null) !== null && ($valid['foreman_id'] ?? '') !== '' ? (int) $valid['foreman_id'] : ($keep !== null && ($keep['foreman_id'] ?? null) !== null ? (int) $keep['foreman_id'] : ((int) ($post['foreman_id'] ?? 0) ?: null)),
                'bh' => $valid['bh'] ?? null,
                'broker' => $valid['broker'] ?? null,
                'remark' => $valid['remark'] ?? null,
            ];
            foreach ([...TripRepository::MONEY, ...TripRepository::SHEET_AMOUNTS] as $field) {
                $row[$field] = $withMoney
                    ? $this->decimal($valid[$field] ?? null, self::places($field))
                    : ($keep !== null && ($keep[$field] ?? null) !== null ? $this->decimal($keep[$field], self::places($field)) : null);
            }
            // v1.64.0: the Job # of a saved entry was changed to another job: From / To still holding the old job's copy take the new job's.
            if ($saved !== null && (int) $saved['job_id'] !== (int) $job['id']) {
                foreach (['from_location', 'to_location'] as $place) {
                    if ((string) ($valid[$place] ?? '') === '' || (string) ($valid[$place] ?? '') === (string) ($saved[$place] ?? '')) {
                        $row[$place] = $job[$place] ?? null;
                    }
                }
            }
            // Broker, Grand, Job Beg and Depo are no longer shown or edited; whatever is stored stays as it is.
            foreach (['broker', 'grand', 'job_beg', 'depo'] as $hidden) {
                $row[$hidden] = $keep[$hidden] ?? null;
            }
            $rows[] = $row;
        }

        // A trip may be saved with no jobs at all: the trip is created first, jobs are assigned to it later (job form, Add job box, import).

        $warnings = [];
        foreach ($seen as $e) {
            if ($e['count'] > 1) {
                $warnings[] = 'Job ' . $e['job'] . ' appears ' . $e['count'] . ' times'
                    . ($e['date'] !== null && $e['date'] !== '' ? ' on ' . $e['date'] : ' with no date')
                    . '. Give each entry its own date so the days can be told apart.';
            }
        }

        return ['header' => $errors === [] ? $this->normalizeHeader((array) $header) : null, 'rows' => $rows, 'errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * @param array<string,mixed> $header clean header
     * @param array<int,array<string,mixed>> $rows clean rows from prepare()
     */
    public function create(array $header, array $rows): int
    {
        $id = $this->trips->create($header, $rows, Auth::id());
        $this->syncJobs($id, (int) $header['foreman_id'], [], array_column($rows, 'job_id'));
        AuditService::record('trip_created', 'trip', $id, null, ['trip_number' => $header['trip_number'], 'foreman_id' => $header['foreman_id'], 'jobs' => array_column($rows, 'job_number')]);
        return $id;
    }

    /**
     * @param array<string,mixed> $header
     * @param array<int,array<string,mixed>> $rows
     * @return array{ok:bool,conflict:bool,changed:bool}
     */
    public function update(int $id, array $header, array $rows, string $loadedAt): array
    {
        $current = $this->trips->find($id);
        if ($current === null) {
            return ['ok' => false, 'conflict' => false, 'changed' => false];
        }
        if ($loadedAt === '' || $loadedAt !== (string) $current['updated_at']) {
            return ['ok' => false, 'conflict' => true, 'changed' => false];
        }

        $oldRows = $this->trips->rows($id);
        // v1.64.0: entries that had the trip's foreman follow it when the trip gets another foreman (an entry given its own foreman keeps it)
        $was = (int) $current['foreman_id'];
        foreach ($rows as $k => $r) {
            if ((int) ($r['foreman_id'] ?? 0) === $was && (int) $header['foreman_id'] !== $was) {
                $rows[$k]['foreman_id'] = (int) $header['foreman_id'];
            }
        }
        $old = [];
        $new = [];
        foreach ($header as $column => $value) {
            $before = $this->normalizeHeader($current)[$column] ?? null;
            if ($before !== $value) {
                $old[$column] = $before;
                $new[$column] = $value;
            }
        }
        $sig = static fn (array $list): array => array_map(static fn (array $r): array => [
            (int) $r['job_id'], (string) ($r['job_date'] ?? ''), (string) ($r['activity'] ?? ''), (string) ($r['from_location'] ?? ''), (string) ($r['to_location'] ?? ''), (int) ($r['foreman_id'] ?? 0), (string) ($r['bh'] ?? ''), (string) ($r['broker'] ?? ''), (string) ($r['remark'] ?? ''),
            ...array_map(static fn (string $f): string => ($r[$f] ?? null) === null ? '' : number_format((float) $r[$f], self::places($f), '.', ''), [...TripRepository::MONEY, ...TripRepository::SHEET_AMOUNTS]),
        ], $list);
        $rowsChanged = $sig($oldRows) !== $sig($rows);
        if ($rowsChanged) {
            $old['jobs'] = array_column($oldRows, 'job_number');
            $new['jobs'] = array_column($rows, 'job_number');
            if ($this->canSeeFinancials()) {
                $old['total_expenses'] = TripTotals::forRows($oldRows)['total'];
                $new['total_expenses'] = TripTotals::forRows($rows)['total'];
            }
        }
        if ($new === []) {
            return ['ok' => true, 'conflict' => false, 'changed' => false];
        }

        $this->trips->update($id, $header, $rows, Auth::id());
        $this->syncJobs($id, (int) $header['foreman_id'], array_map('intval', array_column($oldRows, 'job_id')), array_map('intval', array_column($rows, 'job_id')));
        AuditService::record('trip_updated', 'trip', $id, $old, $new);
        return ['ok' => true, 'conflict' => false, 'changed' => true];
    }

    /**
     * v1.65.0 (client: "I want to delete a job from a specific trip, not the whole trip and not from the board; maybe I want to assign
     * it to a different foreman"): take entries off a trip. With $entryId only that entry, otherwise every entry of $jobId on the trip.
     * The job itself is never deleted; when it has no entry left on this trip it is no longer assigned to it (it keeps its foreman).
     * What the removed entries held is kept in the audit log.
     *
     * @return array{ok:bool,error?:string,job_number?:string,entries?:int,trip_number?:string}
     */
    public function removeEntries(int $tripId, ?int $jobId, ?int $entryId = null): array
    {
        $trip = $this->trips->find($tripId);
        if ($trip === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $db = \App\Core\Database::class;
        $rows = $entryId !== null
            ? $db::fetchAll('SELECT * FROM trip_jobs WHERE trip_id = ? AND id = ?', [$tripId, $entryId])
            : $db::fetchAll('SELECT * FROM trip_jobs WHERE trip_id = ? AND job_id = ?', [$tripId, (int) $jobId]);
        if ($rows === []) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $jobId = (int) $rows[0]['job_id'];
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $db::transaction(function () use ($db, $tripId, $jobId, $ids, $rows, $trip): void {
            $db::execute('DELETE FROM trip_jobs WHERE trip_id = ? AND id IN (' . implode(',', $ids) . ')', [$tripId]);
            if ((int) $db::fetchValue('SELECT COUNT(*) FROM trip_jobs WHERE trip_id = ? AND job_id = ?', [$tripId, $jobId]) === 0) {
                $db::execute('UPDATE jobs SET trip_id = NULL WHERE id = ? AND trip_id = ?', [$jobId, $tripId]);
            }
            $db::execute('UPDATE trips SET updated_at = ?, updated_by = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), Auth::id(), $tripId]);
            AuditService::record('trip_updated', 'trip', $tripId, ['entries_removed' => array_map(static fn (array $r): array => array_filter($r, static fn ($v): bool => $v !== null && $v !== ''), $rows)], [
                'trip_number' => (string) $trip['trip_number'], 'jobs_removed' => [(string) $rows[0]['job_number'] . ' (' . count($rows) . ' ' . (count($rows) === 1 ? 'entry' : 'entries') . ')'],
            ]);
        });
        return ['ok' => true, 'job_number' => (string) $rows[0]['job_number'], 'entries' => count($rows), 'trip_number' => (string) $trip['trip_number']];
    }

    /**
     * v1.65.0: move every entry of a job from one trip to another (for example to another foreman), with their expenses. Entries that
     * had the old trip's foreman get the new trip's foreman; the job is assigned to the new trip and its foreman.
     *
     * @return array{ok:bool,error?:string,job_number?:string,entries?:int,from?:string,to?:string}
     */
    public function moveJob(int $tripId, int $jobId, int $toTripId): array
    {
        $from = $this->trips->find($tripId);
        if ($from === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $db = \App\Core\Database::class;
        $rows = $db::fetchAll('SELECT * FROM trip_jobs WHERE trip_id = ? AND job_id = ?', [$tripId, $jobId]);
        if ($rows === []) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $to = $toTripId > 0 ? $this->trips->find($toTripId) : null;
        if ($to === null || $toTripId === $tripId) {
            return ['ok' => false, 'error' => 'Choose the other trip to move the job to.'];
        }
        if (!self::sameDayAllowed()) {
            foreach ($rows as $r) {
                if ($r['job_date'] !== null && (int) $db::fetchValue('SELECT COUNT(*) FROM trip_jobs WHERE trip_id = ? AND job_id = ? AND job_date = ?', [$toTripId, $jobId, $r['job_date']]) > 0) {
                    return ['ok' => false, 'error' => 'Trip ' . $to['trip_number'] . ' already has an entry for job ' . $r['job_number'] . ' on ' . fmt_date((string) $r['job_date']) . '. Remove or change that entry first.'];
                }
            }
        }
        $fromForeman = (int) $from['foreman_id'];
        $toForeman = (int) $to['foreman_id'];
        $db::transaction(function () use ($db, $tripId, $toTripId, $jobId, $rows, $from, $to, $fromForeman, $toForeman): void {
            $now = gmdate('Y-m-d H:i:s');
            $db::execute(
                'UPDATE trip_jobs SET trip_id = ?, sort_order = sort_order + 10000, foreman_id = CASE WHEN foreman_id IS NULL OR foreman_id = ? THEN ? ELSE foreman_id END WHERE trip_id = ? AND job_id = ?',
                [$toTripId, $fromForeman, $toForeman, $tripId, $jobId]
            );
            $db::execute('UPDATE jobs SET trip_id = ?, foreman_id = ? WHERE id = ? AND (trip_id IS NULL OR trip_id = ?)', [$toTripId, $toForeman, $jobId, $tripId]);
            $db::execute('UPDATE trips SET updated_at = ?, updated_by = ? WHERE id IN (?, ?)', [$now, Auth::id(), $tripId, $toTripId]);
            $label = (string) $rows[0]['job_number'] . ' (' . count($rows) . ' ' . (count($rows) === 1 ? 'entry' : 'entries') . ')';
            AuditService::record('trip_updated', 'trip', $tripId, ['jobs' => [$label]], ['trip_number' => (string) $from['trip_number'], 'jobs_moved_to' => (string) $to['trip_number'] . ' (' . $label . ')']);
            AuditService::record('trip_updated', 'trip', $toTripId, null, ['trip_number' => (string) $to['trip_number'], 'jobs_moved_from' => (string) $from['trip_number'] . ' (' . $label . ')']);
        });
        return ['ok' => true, 'job_number' => (string) $rows[0]['job_number'], 'entries' => count($rows), 'from' => (string) $from['trip_number'], 'to' => (string) $to['trip_number']];
    }

    /** v1.65.0 (client: "the main trip should not be deletable"): a trip can be deleted only once it has no entries. */
    public static function entryCount(int $tripId): int
    {
        return (int) \App\Core\Database::fetchValue('SELECT COUNT(*) FROM trip_jobs WHERE trip_id = ?', [$tripId]);
    }

    public function delete(int $id): ?string
    {
        $trip = $this->trips->find($id);
        if ($trip === null || self::entryCount($id) > 0 || !$this->trips->softDelete($id, Auth::id())) {
            return null;
        }
        \App\Core\Database::execute('UPDATE jobs SET trip_id = NULL WHERE trip_id = ?', [$id]); // the jobs keep their foreman
        AuditService::record('trip_deleted', 'trip', $id, ['trip_number' => $trip['trip_number'], 'jobs' => (int) $trip['job_count']]);
        return (string) $trip['trip_number'];
    }

    /**
     * Keeps the jobs' own assignment in step with a saved trip: a job newly on the trip is assigned to it (and to its foreman);
     * a job that stays on it follows a change of foreman; a job taken off it loses the assignment. A job that is on this trip
     * but currently assigned to a different one is left on that other trip.
     *
     * @param array<int,int|string> $oldIds
     * @param array<int,int|string> $newIds
     */
    private function syncJobs(int $tripId, int $foremanId, array $oldIds, array $newIds): void
    {
        $old = array_map('intval', $oldIds);
        $new = array_map('intval', $newIds);
        $in = static fn (array $ids): string => implode(',', array_map('intval', $ids));
        $added = array_values(array_diff($new, $old));
        $kept = array_values(array_intersect($new, $old));
        $removed = array_values(array_diff($old, $new));

        \App\Core\Database::transaction(static function () use ($tripId, $foremanId, $added, $kept, $removed, $in): void {
            if ($added !== []) {
                \App\Core\Database::execute('UPDATE jobs SET trip_id = ?, foreman_id = ? WHERE id IN (' . $in($added) . ')', [$tripId, $foremanId]);
            }
            if ($kept !== []) {
                \App\Core\Database::execute('UPDATE jobs SET foreman_id = ? WHERE trip_id = ? AND id IN (' . $in($kept) . ')', [$foremanId, $tripId]);
            }
            if ($removed !== []) {
                \App\Core\Database::execute('UPDATE jobs SET trip_id = NULL WHERE trip_id = ? AND id IN (' . $in($removed) . ')', [$tripId]);
            }
        });
    }

    /**
     * @param array<string,mixed> $trip
     * @return array<string,mixed>
     */
    private function forViewer(array $trip): array
    {
        if (!$this->canSeeFinancials()) {
            unset($trip['total_expenses']);
        }
        return $trip;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function rowForViewer(array $row): array
    {
        if (!Auth::can('jobs.view')) {
            unset($row['customer_phone']); // a customer's phone number goes with seeing jobs
        }
        unset($row['job_bh_total']);
        if (!$this->canSeeFinancials()) {
            foreach ([...TripRepository::MONEY, ...TripRepository::SHEET_AMOUNTS, ...TripRepository::SHEET_TEXT] as $field) {
                unset($row[$field]);
            }
        }
        return $row;
    }

    /**
     * @param array<string,mixed> $header
     * @return array<string,mixed>
     */
    private function normalizeHeader(array $header): array
    {
        $text = static fn (mixed $v): ?string => ($v === null || trim((string) $v) === '') ? null : trim((string) $v);
        return [
            'trip_number' => (string) ($header['trip_number'] ?? ''),
            'foreman_id' => (int) ($header['foreman_id'] ?? 0),
            'begins_on' => $text($header['begins_on'] ?? null),
            'ends_on' => $text($header['ends_on'] ?? null),
            'mile_start' => $this->decimal($header['mile_start'] ?? null),
            'mile_end' => $this->decimal($header['mile_end'] ?? null),
            'notes' => $text($header['notes'] ?? null),
        ];
    }

    private function decimal(mixed $value, int $places = 2): ?string
    {
        return ($value === null || $value === '' || !is_numeric($value)) ? null : number_format((float) $value, $places, '.', '');
    }

    /** Decimals kept for an entry column: Gallon has 3 (v1.58.0, client: "gallons must be 3 digits after the point, like 62.347"), amounts 2. */
    public static function places(string $field): int
    {
        return $field === 'gallon' ? 3 : 2;
    }
}
