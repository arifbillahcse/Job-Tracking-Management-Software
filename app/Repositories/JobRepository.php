<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Clock;
use App\Core\Database;
use App\Services\JobBucket;
use App\Services\JobCriteria;

/**
 * SQL for jobs. Soft-deleted rows are excluded everywhere except trashed()/findTrashed().
 */
final class JobRepository
{
    /** Assigned foreman and trip number, read through the references so a renamed foreman or trip shows everywhere at once. */
    private const ASSIGN_JOIN = ' LEFT JOIN foremen af ON af.id = j.foreman_id LEFT JOIN trips atr ON atr.id = j.trip_id AND atr.deleted_at IS NULL';

    private const DETAIL_SELECT = 'SELECT j.*, af.name AS foreman, atr.trip_number AS trip_number, cu.name AS created_by_name, uu.name AS updated_by_name
        FROM jobs j
        LEFT JOIN foremen af ON af.id = j.foreman_id
        LEFT JOIN trips atr ON atr.id = j.trip_id AND atr.deleted_at IS NULL
        LEFT JOIN users cu ON cu.id = j.created_by
        LEFT JOIN users uu ON uu.id = j.updated_by';

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return Database::fetchOne(self::DETAIL_SELECT . ' WHERE j.id = ? AND j.deleted_at IS NULL', [$id]);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findTrashed(int $id): ?array
    {
        return Database::fetchOne(self::DETAIL_SELECT . ' WHERE j.id = ? AND j.deleted_at IS NOT NULL', [$id]);
    }

    /**
     * @param array<string,mixed> $row column => value (already whitelisted by JobService)
     */
    public function create(array $row, ?int $userId): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $row += ['created_by' => $userId, 'updated_by' => $userId, 'created_at' => $now, 'updated_at' => $now];

        $columns = array_keys($row);
        $sql = sprintf(
            'INSERT INTO jobs (%s) VALUES (%s)',
            implode(', ', $columns),
            implode(', ', array_fill(0, count($columns), '?'))
        );
        return Database::insert($sql, array_values($row));
    }

    /**
     * @param array<string,mixed> $row column => value (already whitelisted by JobService)
     */
    public function update(int $id, array $row, ?int $userId): void
    {
        $row += ['updated_by' => $userId, 'updated_at' => gmdate('Y-m-d H:i:s')];

        $assignments = implode(', ', array_map(static fn (string $c): string => $c . ' = ?', array_keys($row)));
        Database::execute(
            "UPDATE jobs SET {$assignments} WHERE id = ? AND deleted_at IS NULL",
            [...array_values($row), $id]
        );
    }

    /**
     * Every job (not deleted, any status) whose pickup date is in a date range, for the pickup calendar
     * (v1.78.0, client: "in the calendar make appear all jobs, past and future jobs").
     * $foremanId: 0 = any foreman, -1 = no foreman, otherwise that foreman.
     *
     * @return array<int,array<string,mixed>>
     */
    public function pickupsInRange(string $from, string $to, int $foremanId = 0): array
    {
        $where = 'j.deleted_at IS NULL AND j.pickup_date >= ? AND j.pickup_date <= ?';
        $params = [$from, $to];
        if ($foremanId === -1) {
            $where .= ' AND j.foreman_id IS NULL';
        } elseif ($foremanId > 0) {
            $where .= ' AND j.foreman_id = ?';
            $params[] = $foremanId;
        }

        return Database::fetchAll(
            'SELECT j.*, af.name AS foreman FROM jobs j' . self::ASSIGN_JOIN . " WHERE {$where} ORDER BY j.pickup_date ASC, j.job_number ASC",
            $params
        );
    }

    /**
     * Second pickups for the pickup calendar: trip entries whose activity is Pickup in a date range, past or future (v1.78.0),
     * for every job that is not deleted. An entry on the job's own pickup date is not a second pickup. A job with two such entries on one day shows once.
     * $foremanId works as in pickupsInRange().
     *
     * @return array<int,array<string,mixed>> job rows plus second_date (Y-m-d) and trip_number
     */
    public function secondPickupsInRange(string $from, string $to, int $foremanId = 0): array
    {
        $where = "tj.activity = 'pickup' AND tj.job_date >= ? AND tj.job_date <= ? AND t.deleted_at IS NULL AND j.deleted_at IS NULL AND (j.pickup_date IS NULL OR j.pickup_date <> tj.job_date)";
        $params = [$from, $to];
        if ($foremanId === -1) {
            $where .= ' AND j.foreman_id IS NULL';
        } elseif ($foremanId > 0) {
            $where .= ' AND j.foreman_id = ?';
            $params[] = $foremanId;
        }

        $rows = Database::fetchAll(
            'SELECT j.*, af.name AS foreman, tj.job_date AS second_date, t.trip_number AS trip_number
             FROM trip_jobs tj JOIN trips t ON t.id = tj.trip_id JOIN jobs j ON j.id = tj.job_id' . self::ASSIGN_JOIN . "
             WHERE {$where} ORDER BY tj.job_date ASC, j.job_number ASC, tj.id ASC",
            $params
        );
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            $key = $row['id'] . '|' . $row['second_date'];
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $row;
            }
        }
        return $out;
    }

    /**
     * Brokers already used on a live job, for the suggestions in the job form and the filter.
     *
     * @return array<int,string>
     */
    public function brokers(): array
    {
        $rows = Database::fetchAll("SELECT DISTINCT broker FROM jobs WHERE broker IS NOT NULL AND broker <> '' AND deleted_at IS NULL ORDER BY broker ASC");
        return array_map('strval', array_column($rows, 'broker'));
    }

    public function softDelete(int $id, ?int $userId): bool
    {
        $now = gmdate('Y-m-d H:i:s');
        return Database::execute(
            'UPDATE jobs SET deleted_at = ?, updated_at = ?, updated_by = ? WHERE id = ? AND deleted_at IS NULL',
            [$now, $now, $userId, $id]
        ) === 1;
    }

    public function restore(int $id, ?int $userId): bool
    {
        return Database::execute(
            'UPDATE jobs SET deleted_at = NULL, updated_at = ?, updated_by = ? WHERE id = ? AND deleted_at IS NOT NULL',
            [gmdate('Y-m-d H:i:s'), $userId, $id]
        ) === 1;
    }

    /** Jobs matching the criteria (every job that is not deleted when no criteria are given). */
    public function count(?JobCriteria $criteria = null): int
    {
        [$where, $params] = $this->where($criteria ?? JobCriteria::forBucket(JobBucket::ALL));
        return (int) Database::fetchValue('SELECT COUNT(*) FROM jobs j' . self::ASSIGN_JOIN . " WHERE {$where}", $params);
    }

    /**
     * One page of jobs: section + search + filters + whitelisted ordering.
     *
     * @return array<int,array<string,mixed>>
     */
    public function fetch(JobCriteria $criteria, int $limit, int $offset): array
    {
        [$where, $params] = $this->where($criteria);
        return Database::fetchAll(
            'SELECT j.*, af.name AS foreman, atr.trip_number AS trip_number FROM jobs j' . self::ASSIGN_JOIN . " WHERE {$where} {$criteria->orderBySql()} LIMIT ? OFFSET ?",
            [...$params, $limit, $offset]
        );
    }

    /**
     * WHERE clause for a criteria object. The section condition comes from JobBucket (shared with the
     * dashboard); everything else is a bound parameter. LIKE input is escaped with "!" as the escape
     * character because it behaves identically on MySQL and SQLite.
     *
     * @return array{0:string,1:array<int,mixed>}
     */
    private function where(JobCriteria $c): array
    {
        [$sql, $params] = JobBucket::condition($c->bucket, 'j');

        $like = static fn (string $text): string => '%' . strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';

        if ($c->q !== '') {
            $fields = ['j.job_number', 'j.customer_first_name', 'j.customer_last_name', 'j.from_location', 'j.to_location',
                'j.job_location', 'j.carrier_name', 'j.driver_name', 'j.driver_phone', 'j.customer_phone', 'j.customer_phone_2', 'j.customer_email', 'af.name', 'atr.trip_number', 'j.job_lot', 'j.broker',
                'j.foreman_name', 'j.reference'];
            // A foreman named on any of the job's trip entries counts too (an entry can have its own foreman, v1.68.0).
            $entryForeman = "EXISTS (SELECT 1 FROM trip_jobs stj JOIN trips st ON st.id = stj.trip_id AND st.deleted_at IS NULL JOIN foremen stf ON stf.id = stj.foreman_id WHERE stj.job_id = j.id AND stf.name LIKE ? ESCAPE '!')"; // entries of a deleted trip do not count
            // Phones match whatever the punctuation: 555-123-4567, (555) 123 4567 and 5551234567 are the same number (v1.68.0).
            $digitsOf = static fn (string $col): string => "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE({$col}, ''), '(', ''), ')', ''), '-', ''), ' ', ''), '.', ''), '+', '')";
            // Every word must match somewhere, so "ada smith" finds first name Ada + last name Smith.
            foreach (array_slice(preg_split('/\s+/', $c->q, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5) as $word) {
                $or = array_map(static fn (string $f): string => "{$f} LIKE ? ESCAPE '!'", $fields);
                array_push($params, ...array_fill(0, count($fields), $like($word)));
                $or[] = $entryForeman;
                $params[] = $like($word);
                $digits = (string) preg_replace('/\D+/', '', $word);
                if (strlen($digits) >= 3 && preg_match('/^[\d\s().+-]+$/', $word) === 1) {
                    foreach (['j.customer_phone', 'j.customer_phone_2', 'j.driver_phone'] as $phone) {
                        $or[] = $digitsOf($phone) . ' LIKE ?';
                        $params[] = '%' . $digits . '%';
                    }
                }
                $sql .= ' AND (' . implode(' OR ', $or) . ')';
            }
        }

        if ($c->status !== '') {
            $sql .= ' AND j.status = ?';
            $params[] = $c->status;
        }

        $column = $c->dateColumn();
        if ($c->dateFrom !== '') {
            $sql .= " AND {$column} >= ?";
            $params[] = $c->dateFrom . ($column === 'j.delivered_at' ? ' 00:00:00' : '');
        }
        if ($c->dateTo !== '') {
            if ($column === 'j.delivered_at') {
                $sql .= " AND {$column} < ?";
                $params[] = Clock::addDays($c->dateTo, 1) . ' 00:00:00';
            } else {
                $sql .= " AND {$column} <= ?";
                $params[] = $c->dateTo;
            }
        }

        foreach ([['j.from_location', $c->fromLocation], ['j.to_location', $c->toLocation]] as [$col, $value]) {
            if ($value !== '') {
                $sql .= " AND {$col} LIKE ? ESCAPE '!'";
                $params[] = $like($value);
            }
        }

        if ($c->carrier !== '') {
            $sql .= " AND (j.carrier_name LIKE ? ESCAPE '!' OR j.driver_name LIKE ? ESCAPE '!')";
            array_push($params, $like($c->carrier), $like($c->carrier));
        }

        if ($c->carrierId > 0) {
            // Linked to that carrier, or not linked yet but carrying its name (same rule as the count on the Carriers page).
            $sql .= ' AND (j.carrier_id = ? OR (j.carrier_id IS NULL AND j.carrier_name IS NOT NULL AND LOWER(j.carrier_name) = (SELECT LOWER(cr.name) FROM carriers cr WHERE cr.id = ?)))';
            array_push($params, $c->carrierId, $c->carrierId);
        }
        if ($c->driverId > 0) {
            $sql .= ' AND (j.driver_id = ? OR (j.driver_id IS NULL AND j.driver_name IS NOT NULL AND LOWER(j.driver_name) = (SELECT LOWER(dr.name) FROM drivers dr WHERE dr.id = ?)))';
            array_push($params, $c->driverId, $c->driverId);
        }
        if ($c->brokerId > 0) {
            $sql .= ' AND (j.broker_id = ? OR (j.broker_id IS NULL AND j.broker IS NOT NULL AND LOWER(j.broker) = (SELECT LOWER(co.name) FROM carriers co WHERE co.id = ?)))';
            array_push($params, $c->brokerId, $c->brokerId);
        }

        if ($c->foremanId === -1) {
            $sql .= ' AND j.foreman_id IS NULL';
        } elseif ($c->foremanId > 0) {
            $sql .= ' AND j.foreman_id = ?';
            $params[] = $c->foremanId;
        }
        if ($c->overdue) {
            $sql .= ' AND j.status = ? AND j.first_available_date < ?';
            array_push($params, 'booked', Clock::today());
        }
        if ($c->broker !== '') {
            $sql .= ' AND j.broker = ?';
            $params[] = $c->broker;
        }
        if ($c->trip !== '') {
            $sql .= " AND atr.trip_number LIKE ? ESCAPE '!'";
            $params[] = $like($c->trip);
        }

        if ($c->balance === 'due') {
            $sql .= ' AND j.balance > 0';
        } elseif ($c->balance === 'paid') {
            $sql .= ' AND j.balance <= 0';
        }

        return [$sql, $params];
    }

    /**
     * Status change guarded by the status the caller saw: returns false (and changes nothing) if
     * another user moved the job in the meantime.
     *
     * @param array<string,mixed> $changes column => value, must include 'status'
     */
    public function changeStatus(int $id, string $expectedFrom, array $changes, ?int $userId): bool
    {
        $changes += ['updated_by' => $userId, 'updated_at' => gmdate('Y-m-d H:i:s')];
        $assignments = implode(', ', array_map(static fn (string $c): string => $c . ' = ?', array_keys($changes)));

        return Database::execute(
            "UPDATE jobs SET {$assignments} WHERE id = ? AND status = ? AND deleted_at IS NULL",
            [...array_values($changes), $id, $expectedFrom]
        ) === 1;
    }

    /**
     * @return array<string,int> status => number of live jobs
     */
    public function statusCounts(): array
    {
        $rows = Database::fetchAll('SELECT status, COUNT(*) AS n FROM jobs WHERE deleted_at IS NULL GROUP BY status');
        return array_map('intval', array_column($rows, 'n', 'status'));
    }

    /** @return array{balance:string,storage_fee:string} */
    public function moneyTotals(): array
    {
        return [
            // Balance still owed on every job that is not cancelled (delivered jobs can still owe money).
            'balance' => (string) Database::fetchValue("SELECT COALESCE(SUM(balance), 0) FROM jobs WHERE deleted_at IS NULL AND status <> 'cancelled'"),
            // Storage fees still due on jobs that have not been delivered or cancelled. v1.84.1 (formula check): the same open statuses as
            // the storage fee itself, so Stage is counted too (it was left out since Stage was added in v1.11.0).
            'storage_fee' => (string) Database::fetchValue(
                'SELECT COALESCE(SUM(CASE WHEN storage_fee > storage_paid THEN storage_fee - storage_paid ELSE 0 END), 0) FROM jobs WHERE deleted_at IS NULL AND status IN ('
                . implode(', ', array_fill(0, count(\App\Services\StorageFeeService::OPEN), '?')) . ')',
                \App\Services\StorageFeeService::OPEN
            ),
        ];
    }

    /**
     * Booked jobs split at today: overdue ones (past date, in Ready OR already in More Than N Days) or the soonest
     * upcoming Ready ones. The upcoming slice uses the same Ready condition as the list page and the dashboard count.
     *
     * @return array<int,array<string,mixed>>
     */
    public function readySlice(bool $overdue, int $limit): array
    {
        // Booked jobs split at today by their 1st available date: overdue (it has passed) or upcoming (today or later).
        [$where, $params] = ["j.deleted_at IS NULL AND j.status = ? AND j.first_available_date " . ($overdue ? '<' : '>=') . ' ?', ['booked', Clock::today()]];

        return Database::fetchAll(
            "SELECT j.* FROM jobs j WHERE {$where} ORDER BY j.first_available_date ASC, j.id ASC LIMIT ?",
            [...$params, $limit]
        );
    }

    /** Booked jobs whose available date has already passed (whether they are still Ready or have waited more than N days). */
    public function overdueCount(): int
    {
        return (int) Database::fetchValue(
            "SELECT COUNT(*) FROM jobs j WHERE j.deleted_at IS NULL AND j.status = ? AND j.first_available_date < ?",
            ['booked', Clock::today()]
        );
    }

    /**
     * Newly created jobs, newest first (dashboard activity feed).
     *
     * @return array<int,array<string,mixed>>
     */
    public function recentlyCreated(int $limit): array
    {
        return Database::fetchAll(
            'SELECT j.id, j.job_number, j.customer_first_name, j.customer_last_name, j.created_at, u.name AS created_by_name
             FROM jobs j LEFT JOIN users u ON u.id = j.created_by
             WHERE j.deleted_at IS NULL ORDER BY j.id DESC LIMIT ?',
            [$limit]
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function trashed(): array
    {
        return Database::fetchAll(
            'SELECT j.*, u.name AS updated_by_name FROM jobs j LEFT JOIN users u ON u.id = j.updated_by
             WHERE j.deleted_at IS NOT NULL ORDER BY j.deleted_at DESC, j.id DESC'
        );
    }

    /**
     * Which of these job numbers already exist (deleted jobs included), lower-cased for comparison.
     *
     * @param array<int,string> $numbers
     * @return array<string,true>
     */
    public function existingNumbers(array $numbers): array
    {
        $found = [];
        foreach (array_chunk(array_values(array_unique($numbers)), 500) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '?'));
            // MySQL's collation already ignores letter case (and keeps the index usable); SQLite needs to be told.
            $column = Database::driver() === 'sqlite' ? 'job_number COLLATE NOCASE' : 'job_number';
            foreach (Database::fetchAll("SELECT job_number FROM jobs WHERE {$column} IN ({$placeholders})", $chunk) as $row) {
                $found[strtolower((string) $row['job_number'])] = true;
            }
        }
        return $found;
    }

    /**
     * The job that already uses this Job Number, live or in the Trash, compared without regard to letter case on every database
     * (so "se1" cannot sneak in beside "SE1"). Null when the number is free.
     *
     * @return array{id:int,job_number:string,deleted:bool}|null
     */
    public function findByNumberAnyState(string $jobNumber, ?int $exceptId = null): ?array
    {
        $column = Database::driver() === 'sqlite' ? 'job_number COLLATE NOCASE' : 'job_number';
        $row = Database::fetchOne("SELECT id, job_number, deleted_at FROM jobs WHERE {$column} = ? AND id <> ? ORDER BY id LIMIT 1", [trim($jobNumber), $exceptId ?? 0]);
        return $row === null ? null : ['id' => (int) $row['id'], 'job_number' => (string) $row['job_number'], 'deleted' => $row['deleted_at'] !== null];
    }

    public function jobNumberExists(string $jobNumber): bool
    {
        return (int) Database::fetchValue('SELECT COUNT(*) FROM jobs WHERE job_number = ?', [$jobNumber]) > 0;
    }

    /**
     * Customers of earlier jobs for the New Job form: "First Last" => first name, last name, phone (the newest job of each name first).
     *
     * @return array<string,array{first:string,last:string,phone:string,phone2:string,email:string}>
     */
    public function customerChoices(int $limit = 400): array
    {
        $rows = Database::fetchAll(
            "SELECT customer_first_name AS f, customer_last_name AS l, customer_phone AS p, MAX(customer_phone_2) AS p2, MAX(customer_email) AS em, MAX(id) AS m FROM jobs
             WHERE deleted_at IS NULL AND customer_first_name <> '' AND customer_last_name <> ''
             GROUP BY customer_first_name, customer_last_name, customer_phone ORDER BY m DESC LIMIT " . ($limit * 2)
        );
        $out = [];
        foreach ($rows as $r) {
            $full = trim((string) $r['f'] . ' ' . (string) $r['l']);
            $key = mb_strtolower($full);
            if (!isset($out[$key])) {
                $out[$key] = ['name' => $full, 'first' => (string) $r['f'], 'last' => (string) $r['l'], 'phone' => (string) ($r['p'] ?? ''), 'phone2' => (string) ($r['p2'] ?? ''), 'email' => (string) ($r['em'] ?? '')];
            }
            if (count($out) >= $limit) {
                break;
            }
        }
        $result = [];
        foreach ($out as $c) {
            $result[$c['name']] = ['first' => $c['first'], 'last' => $c['last'], 'phone' => $c['phone']];
        }
        return $result;
    }
}
