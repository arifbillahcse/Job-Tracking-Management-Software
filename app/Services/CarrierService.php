<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;

/**
 * Since v1.43.0 this is the ONE list of carriers and companies (client: "company and carrier is same"); CompanyService reads it too.
 *
 * Carriers (v1.30.0, assumption BA1): name, address, phone, US DOT and MC number of the carrier companies. A carrier is the job's Carrier name,
 * matched by name ignoring letter case (no foreign key), so a carrier name on a job with no record here simply has no details. This table is
 * also the list the Carrier box offers (CarrierList reads it). Renaming a carrier can rename it on its jobs too.
 */
final class CarrierService
{
    public const MAX_ROWS = 500;

    /** field => [label, maximum length, pattern the text must match] */
    public const FIELDS = [
        'address' => ['Address', 190, '/^[^<>"\\\\]+$/u'],
        'city' => ['City', 100, '/^[^<>"\\\\]+$/u'],
        'phone' => ['Phone', 30, '/^[0-9 ()+.\\-\\/xX#]+$/'],
        'dot_number' => ['US DOT number', 30, '/^[A-Za-z0-9 \\-#.]+$/'],
        'mc_number' => ['MC number', 30, '/^[A-Za-z0-9 \\-#.]+$/'],
    ];

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM carriers WHERE id = ?', [$id]);
    }

    /** @return array<string,mixed>|null the carrier with this name (letter case ignored) */
    public static function findByName(string $name): ?array
    {
        $name = CompanyService::clean($name);
        return $name === '' ? null : Database::fetchOne('SELECT * FROM carriers WHERE LOWER(name) = ?', [mb_strtolower($name)]);
    }

    /**
     * @return array<int,array<string,mixed>> carriers with the number of (not deleted) jobs that carry their name
     */
    public static function search(string $q): array
    {
        CarrierList::all(); // copies the old Settings list first
        $where = '1 = 1';
        $params = [];
        $q = CompanyService::clean($q);
        if ($q !== '') {
            $like = '%' . strtr(mb_strtolower($q), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where = "(LOWER(c.name) LIKE ? ESCAPE '!' OR LOWER(COALESCE(c.address, '')) LIKE ? ESCAPE '!' OR LOWER(COALESCE(c.city, '')) LIKE ? ESCAPE '!' OR LOWER(COALESCE(c.phone, '')) LIKE ? ESCAPE '!' OR LOWER(COALESCE(c.dot_number, '')) LIKE ? ESCAPE '!' OR LOWER(COALESCE(c.mc_number, '')) LIKE ? ESCAPE '!')";
            $params = [$like, $like, $like, $like, $like, $like];
        }
        return Database::fetchAll(
            'SELECT c.*, (SELECT COUNT(*) FROM jobs j WHERE j.deleted_at IS NULL AND (j.carrier_id = c.id OR (j.carrier_id IS NULL AND j.carrier_name IS NOT NULL AND LOWER(j.carrier_name) = LOWER(c.name)))) AS job_count
             FROM carriers c WHERE ' . $where . ' ORDER BY c.name ASC LIMIT ' . self::MAX_ROWS,
            $params
        );
    }

    /** @return int how many (not deleted) jobs belong to this carrier: linked to it, or (not linked yet) carrying its name, letter case ignored */
    public static function jobCount(string $name): int
    {
        $c = self::findByName($name);
        if ($c === null) {
            return (int) Database::fetchValue('SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL AND carrier_id IS NULL AND carrier_name IS NOT NULL AND LOWER(carrier_name) = ?', [mb_strtolower($name)]);
        }
        return (int) Database::fetchValue(
            'SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL AND (carrier_id = ? OR (carrier_id IS NULL AND carrier_name IS NOT NULL AND LOWER(carrier_name) = ?))',
            [(int) $c['id'], mb_strtolower((string) $c['name'])]
        );
    }

    /**
     * Fill in the link from jobs to their carrier (v1.36.0). With a job id: that job's link follows its carrier name (empty when the name is not
     * in the list). Without: every job that has no link yet and whose carrier name is in the list is linked. An existing link is never broken here.
     *
     * @return int jobs changed
     */
    public static function relinkJobs(?int $jobId = null): int
    {
        $match = '(SELECT c.id FROM carriers c WHERE LOWER(c.name) = LOWER(jobs.carrier_name))';
        if ($jobId !== null) {
            return Database::execute("UPDATE jobs SET carrier_id = {$match} WHERE id = ?", [$jobId]);
        }
        return Database::execute("UPDATE jobs SET carrier_id = {$match} WHERE carrier_id IS NULL AND carrier_name IS NOT NULL AND carrier_name <> '' AND LOWER(carrier_name) IN (SELECT LOWER(name) FROM carriers)");
    }

    /** Carrier names on jobs that are not in the list. @return array<int,array{carrier:string,jobs:int}> */
    public static function unlinked(): array
    {
        $rows = Database::fetchAll(
            "SELECT carrier_name, COUNT(*) AS jobs FROM jobs WHERE deleted_at IS NULL AND carrier_id IS NULL AND carrier_name IS NOT NULL AND carrier_name <> '' AND LOWER(carrier_name) NOT IN (SELECT LOWER(name) FROM carriers) GROUP BY carrier_name ORDER BY carrier_name ASC LIMIT " . self::MAX_ROWS
        );
        return array_map(static fn (array $r): array => ['carrier' => (string) $r['carrier_name'], 'jobs' => (int) $r['jobs']], $rows);
    }

    /**
     * @param array<string,mixed> $input
     * @return array{values:array<string,string>,errors:array<string,string>}
     */
    public static function validate(array $input, ?int $ignoreId): array
    {
        $errors = [];
        $values = [];
        $name = CarrierList::tidy((string) ($input['name'] ?? '')) ?? '';
        $typed = CompanyService::clean($input['name'] ?? '');
        if ($typed === '') {
            $errors['name'] = 'Enter the carrier name.';
        } elseif ($name === '') {
            $errors['name'] = 'The name can be at most ' . CarrierList::MAX_LENGTH . ' characters and cannot contain < or >.';
        } else {
            $other = self::findByName($name);
            if ($other !== null && (int) $other['id'] !== (int) $ignoreId) {
                $errors['name'] = 'There is already a carrier with this name.';
            }
        }
        $values['name'] = $name;
        foreach (self::FIELDS as $key => [$label, $max, $pattern]) {
            $text = CompanyService::clean($input[$key] ?? '');
            if (mb_strlen($text) > $max) {
                $errors[$key] = $label . ' can be at most ' . $max . ' characters.';
            } elseif ($text !== '' && preg_match($pattern, $text) !== 1) {
                $errors[$key] = $label . ' has characters that are not allowed.';
            }
            $values[$key] = $text;
        }
        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Add or change a carrier. When the name changes and $renameJobs is true, the carrier on its jobs is changed to the new name.
     *
     * @param array<string,mixed> $input
     * @return array{ok:bool,errors:array<string,string>,id?:int,jobs?:int}
     */
    public static function save(?int $id, array $input, bool $renameJobs): array
    {
        $before = $id === null ? null : self::find($id);
        if ($id !== null && $before === null) {
            return ['ok' => false, 'errors' => ['name' => 'not_found']];
        }
        $v = self::validate($input, $id);
        if ($v['errors'] !== []) {
            return ['ok' => false, 'errors' => $v['errors']];
        }
        $values = $v['values'];
        $now = gmdate('Y-m-d H:i:s');
        $orNull = static fn (string $s): ?string => $s === '' ? null : $s;

        if ($before === null) {
            $newId = Database::insert(
                'INSERT INTO carriers (name, address, city, phone, dot_number, mc_number, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$values['name'], $orNull($values['address']), $orNull($values['city']), $orNull($values['phone']), $orNull($values['dot_number']), $orNull($values['mc_number']), Auth::id(), $now, $now]
            );
            AuditService::record('carrier_created', 'carrier', $newId, null, $values);
            self::relinkJobs(); // jobs that already carry this name are linked to it
            CompanyService::relinkJobs(); // and those that carry it as their broker (one list since v1.43.0)
            return ['ok' => true, 'errors' => [], 'id' => $newId];
        }

        $jobs = 0;
        Database::transaction(static function () use ($id, $values, $before, $renameJobs, $now, $orNull, &$jobs): void {
            Database::execute(
                'UPDATE carriers SET name = ?, address = ?, city = ?, phone = ?, dot_number = ?, mc_number = ?, updated_at = ? WHERE id = ?',
                [$values['name'], $orNull($values['address']), $orNull($values['city']), $orNull($values['phone']), $orNull($values['dot_number']), $orNull($values['mc_number']), $now, $id]
            );
            if ($renameJobs && $values['name'] !== (string) $before['name']) {
                $jobs = Database::execute('UPDATE jobs SET carrier_name = ? WHERE carrier_name IS NOT NULL AND LOWER(carrier_name) = ?', [$values['name'], mb_strtolower((string) $before['name'])]);
                // one list since v1.43.0: the same name as a job's Broker (Company) is renamed too
                $jobs += Database::execute('UPDATE jobs SET broker = ? WHERE broker IS NOT NULL AND LOWER(broker) = ?', [$values['name'], mb_strtolower((string) $before['name'])]);
            }
            $old = [];
            $new = [];
            foreach ($values as $key => $value) {
                $was = (string) ($before[$key] ?? '');
                if ($was !== $value) {
                    $old[$key] = $was;
                    $new[$key] = $value;
                }
            }
            if ($new !== []) {
                AuditService::record('carrier_updated', 'carrier', $id, $old, $new + ($jobs > 0 ? ['jobs_renamed' => (string) $jobs] : []));
            }
        });
        self::relinkJobs();
        CompanyService::relinkJobs();
        return ['ok' => true, 'errors' => [], 'id' => $id, 'jobs' => $jobs];
    }

    /** Remove a carrier from the list. Jobs and invoices keep the carrier name. */
    public static function delete(int $id): bool
    {
        $carrier = self::find($id);
        if ($carrier === null) {
            return false;
        }
        Database::transaction(static function () use ($id, $carrier): void {
            Database::execute('UPDATE jobs SET carrier_id = NULL WHERE carrier_id = ?', [$id]); // the jobs keep the carrier name
            Database::execute('UPDATE jobs SET broker_id = NULL WHERE broker_id = ?', [$id]); // and the broker name (one list since v1.43.0)
            Database::execute('DELETE FROM carriers WHERE id = ?', [$id]);
            AuditService::record('carrier_deleted', 'carrier', $id, ['name' => (string) $carrier['name']], null);
        });
        return true;
    }
}
