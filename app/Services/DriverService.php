<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;

/**
 * Drivers (v1.19.0, assumption AQ1): name, phone and licence number. A driver is the job's Driver name, matched by name ignoring letter
 * case (no foreign key), so a driver with no record here just has no details. Renaming a driver can rename the driver on its jobs too.
 * Invoices keep a copy of the licence taken when they were saved. Same idea as CompanyService.
 */
final class DriverService
{
    public const MAX_ROWS = 500;

    /** role => label (v1.33.0): a driver, a foreman (also kept in the Foremen list that trips use) or a helper */
    public const ROLES = ['driver' => 'Driver', 'foreman' => 'Foreman', 'helper' => 'Helper'];

    /** field => [label, maximum length, pattern the text must match] */
    public const FIELDS = [
        'phone' => ['Phone', 30, '/^[0-9 ()+.\\-\\/xX#]+$/'],
        'license' => ['License number', 50, '/^[A-Za-z0-9 \\-#.\\/]+$/'],
    ];

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM drivers WHERE id = ?', [$id]);
    }

    /** @return array<string,mixed>|null the driver with this name (letter case ignored) */
    public static function findByName(string $name): ?array
    {
        $name = CompanyService::clean($name);
        return $name === '' ? null : Database::fetchOne('SELECT * FROM drivers WHERE LOWER(name) = ?', [mb_strtolower($name)]);
    }

    /** @return array<int,string> */
    public static function names(): array
    {
        return array_map(static fn (array $r): string => (string) $r['name'], Database::fetchAll('SELECT name FROM drivers ORDER BY name'));
    }

    /** The drivers offered in the Driver name box: those already used on jobs plus the ones added here, each once. @return array<int,string> */
    public static function choices(): array
    {
        $used = array_map(
            static fn (array $r): string => (string) $r['driver_name'],
            Database::fetchAll("SELECT DISTINCT driver_name FROM jobs WHERE deleted_at IS NULL AND driver_name IS NOT NULL AND driver_name <> ''")
        );
        $all = [];
        foreach ([...$used, ...self::names()] as $name) {
            $name = CompanyService::clean($name);
            if ($name !== '') {
                $all[mb_strtolower($name)] ??= $name;
            }
        }
        $names = array_values($all);
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);
        return $names;
    }

    /** @return array<string,string> driver name => phone, only for drivers that have one (to fill the phone box when a driver is picked) */
    public static function phones(): array
    {
        $out = [];
        foreach (Database::fetchAll("SELECT name, phone FROM drivers WHERE phone IS NOT NULL AND phone <> '' ORDER BY name") as $r) {
            $out[(string) $r['name']] = (string) $r['phone'];
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> drivers with the number of (not deleted) jobs that carry their name */
    public static function search(string $q, string $role = ''): array
    {
        $where = '1 = 1';
        $params = [];
        $q = CompanyService::clean($q);
        if (isset(self::ROLES[$role])) {
            $where = 'd.role = ?';
            $params[] = $role;
        }
        if ($q !== '') {
            $like = '%' . strtr(mb_strtolower($q), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where .= " AND (LOWER(d.name) LIKE ? ESCAPE '!' OR LOWER(COALESCE(d.phone, '')) LIKE ? ESCAPE '!' OR LOWER(COALESCE(d.license, '')) LIKE ? ESCAPE '!')";
            array_push($params, $like, $like, $like);
        }
        return Database::fetchAll(
            'SELECT d.*, (SELECT COUNT(*) FROM jobs j WHERE j.deleted_at IS NULL AND (j.driver_id = d.id OR (j.driver_id IS NULL AND j.driver_name IS NOT NULL AND LOWER(j.driver_name) = LOWER(d.name)))) AS job_count
             FROM drivers d WHERE ' . $where . ' ORDER BY d.name ASC LIMIT ' . self::MAX_ROWS,
            $params
        );
    }

    public static function jobCount(string $name): int
    {
        $d = self::findByName($name);
        if ($d === null) {
            return (int) Database::fetchValue('SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL AND driver_id IS NULL AND driver_name IS NOT NULL AND LOWER(driver_name) = ?', [mb_strtolower($name)]);
        }
        return (int) Database::fetchValue(
            'SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL AND (driver_id = ? OR (driver_id IS NULL AND driver_name IS NOT NULL AND LOWER(driver_name) = ?))',
            [(int) $d['id'], mb_strtolower((string) $d['name'])]
        );
    }

    /**
     * Fill in the link from jobs to their driver (v1.37.0). With a job id: that job's link follows its driver name (empty when the name is not in
     * the list). Without: every job that has no link yet and whose driver name is in the list is linked. An existing link is never broken here.
     *
     * @return int jobs changed
     */
    public static function relinkJobs(?int $jobId = null): int
    {
        $match = '(SELECT d.id FROM drivers d WHERE LOWER(d.name) = LOWER(jobs.driver_name))';
        if ($jobId !== null) {
            return Database::execute("UPDATE jobs SET driver_id = {$match} WHERE id = ?", [$jobId]);
        }
        return Database::execute("UPDATE jobs SET driver_id = {$match} WHERE driver_id IS NULL AND driver_name IS NOT NULL AND driver_name <> '' AND LOWER(driver_name) IN (SELECT LOWER(name) FROM drivers)");
    }

    /** Driver names on jobs that have no record yet. @return array<int,array{driver:string,jobs:int}> */
    public static function unlinked(): array
    {
        $rows = Database::fetchAll(
            "SELECT driver_name, COUNT(*) AS jobs FROM jobs WHERE deleted_at IS NULL AND driver_id IS NULL AND driver_name IS NOT NULL AND driver_name <> '' AND LOWER(driver_name) NOT IN (SELECT LOWER(name) FROM drivers) GROUP BY driver_name ORDER BY driver_name ASC LIMIT " . self::MAX_ROWS
        );
        return array_map(static fn (array $r): array => ['driver' => (string) $r['driver_name'], 'jobs' => (int) $r['jobs']], $rows);
    }

    /**
     * @param array<string,mixed> $input
     * @return array{values:array<string,string>,errors:array<string,string>}
     */
    public static function validate(array $input, ?int $ignoreId): array
    {
        $errors = [];
        $values = [];
        $name = CompanyService::clean($input['name'] ?? '');
        if ($name === '') {
            $errors['name'] = 'Enter the driver\'s name.';
        } elseif (mb_strlen($name) > 150) {
            $errors['name'] = 'The name can be at most 150 characters.';
        } elseif (preg_match('/^[^<>]+$/u', $name) !== 1) {
            $errors['name'] = 'The name has characters that are not allowed.';
        } else {
            $other = self::findByName($name);
            if ($other !== null && (int) $other['id'] !== (int) $ignoreId) {
                $errors['name'] = 'There is already a driver with this name.';
            }
        }
        $values['name'] = $name;
        $role = is_string($input['role'] ?? null) && $input['role'] !== '' ? $input['role'] : 'driver';
        if (!isset(self::ROLES[$role])) {
            $errors['role'] = 'Choose Driver, Foreman or Helper.';
            $role = 'driver';
        }
        $values['role'] = $role;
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
                'INSERT INTO drivers (name, phone, license, role, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$values['name'], $orNull($values['phone']), $orNull($values['license']), $values['role'], Auth::id(), $now, $now]
            );
            AuditService::record('driver_created', 'driver', $newId, null, $values);
            self::syncForeman($values['name'], $values['phone'], $values['role'], null, null);
            self::relinkJobs(); // jobs that already carry this name are linked to it
            return ['ok' => true, 'errors' => [], 'id' => $newId];
        }

        $jobs = 0;
        Database::transaction(static function () use ($id, $values, $before, $renameJobs, $now, $orNull, &$jobs): void {
            Database::execute(
                'UPDATE drivers SET name = ?, phone = ?, license = ?, role = ?, updated_at = ? WHERE id = ?',
                [$values['name'], $orNull($values['phone']), $orNull($values['license']), $values['role'], $now, $id]
            );
            self::syncForeman($values['name'], $values['phone'], $values['role'], (string) $before['name'], (string) ($before['role'] ?? 'driver'));
            if ($renameJobs && $values['name'] !== (string) $before['name']) {
                $jobs = Database::execute('UPDATE jobs SET driver_name = ? WHERE driver_name IS NOT NULL AND LOWER(driver_name) = ?', [$values['name'], mb_strtolower((string) $before['name'])]);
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
                AuditService::record('driver_updated', 'driver', $id, $old, $new + ($jobs > 0 ? ['jobs_renamed' => (string) $jobs] : []));
            }
        });
        self::relinkJobs();
        return ['ok' => true, 'errors' => [], 'id' => $id, 'jobs' => $jobs];
    }

    /**
     * Keep the Foremen list (which trips use) in step with a driver's role: a driver with the role Foreman has an active foreman of the same
     * name (made, renamed or reactivated as needed); a driver who stops being a foreman has that foreman deactivated (their trips are kept).
     */
    private static function syncForeman(string $name, string $phone, string $role, ?string $oldName, ?string $oldRole): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $byName = static fn (string $n): ?array => Database::fetchOne('SELECT * FROM foremen WHERE LOWER(name) = ?', [mb_strtolower($n)]);
        if ($role === 'foreman') {
            $f = $byName($name);
            if ($f === null && $oldName !== null && $oldRole === 'foreman') {
                $f = $byName($oldName); // the driver was renamed: the foreman is renamed too
                if ($f !== null) {
                    Database::execute('UPDATE foremen SET name = ?, updated_at = ? WHERE id = ?', [$name, $now, (int) $f['id']]);
                }
            }
            if ($f === null) {
                $id = Database::insert('INSERT INTO foremen (name, phone, active, created_at, updated_at) VALUES (?, ?, 1, ?, ?)', [$name, $phone === '' ? null : $phone, $now, $now]);
                AuditService::record('foreman_created', 'foreman', $id, null, ['name' => $name, 'via' => 'driver']);
                return;
            }
            $set = ['updated_at = ?'];
            $args = [$now];
            if ((int) $f['active'] !== 1) {
                $set[] = 'active = 1';
            }
            if ((string) ($f['phone'] ?? '') === '' && $phone !== '') {
                $set[] = 'phone = ?';
                $args[] = $phone;
            }
            if (count($set) > 1) {
                $args[] = (int) $f['id'];
                Database::execute('UPDATE foremen SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
            }
            return;
        }
        if ($oldRole === 'foreman') {
            $f = $byName($oldName ?? $name);
            if ($f !== null && (int) $f['active'] === 1) {
                Database::execute('UPDATE foremen SET active = 0, updated_at = ? WHERE id = ?', [$now, (int) $f['id']]);
                AuditService::record('foreman_deactivated', 'foreman', (int) $f['id'], ['active' => '1'], ['active' => '0', 'via' => 'driver']);
            }
        }
    }

    /** A foreman added or renamed on the Foremen page is also a driver with the role Foreman (made, or its role set, or renamed). */
    public static function ensureForeman(string $name, ?string $phone, ?string $oldName = null): void
    {
        try {
            $d = self::findByName($name);
            if ($d === null && $oldName !== null && mb_strtolower($oldName) !== mb_strtolower($name)) {
                $d = self::findByName($oldName);
            }
            if ($d === null) {
                self::save(null, ['name' => $name, 'phone' => (string) $phone, 'role' => 'foreman'], false);
                return;
            }
            $input = ['name' => $name, 'phone' => (string) ($d['phone'] ?? '') !== '' ? (string) $d['phone'] : (string) $phone, 'license' => (string) ($d['license'] ?? ''), 'role' => 'foreman'];
            if ((string) $d['role'] !== 'foreman' || (string) $d['name'] !== $name || (string) ($d['phone'] ?? '') !== $input['phone']) {
                self::save((int) $d['id'], $input, false);
            }
        } catch (\Throwable $e) {
            \App\Core\Logger::warning('Could not keep the driver of a foreman', ['name' => $name, 'error' => $e->getMessage()]);
        }
    }

    /**
     * A driver typed on a job (v1.28.0) is saved here, with the phone typed beside it, so the next job offers the name and fills its
     * phone. An existing driver is never changed, except that a phone is filled in when the record had none. A problem never stops the job.
     */
    public static function remember(?string $name, ?string $phone): void
    {
        $name = CompanyService::clean((string) $name);
        $phone = CompanyService::clean((string) $phone);
        if ($name === '') {
            return;
        }
        try {
            $existing = self::findByName($name);
            if ($existing === null) {
                $r = self::save(null, ['name' => $name, 'phone' => $phone], false);
                if (!$r['ok'] && isset($r['errors']['phone']) && !isset($r['errors']['name'])) {
                    self::save(null, ['name' => $name, 'phone' => ''], false); // an unusable phone is left out, the name is kept
                }
            } elseif ((string) ($existing['phone'] ?? '') === '' && $phone !== '') {
                $check = self::validate(['name' => (string) $existing['name'], 'phone' => $phone, 'license' => (string) ($existing['license'] ?? '')], (int) $existing['id']);
                if (!isset($check['errors']['phone'])) {
                    Database::execute('UPDATE drivers SET phone = ?, updated_at = ? WHERE id = ?', [$phone, gmdate('Y-m-d H:i:s'), (int) $existing['id']]);
                    AuditService::record('driver_updated', 'driver', (int) $existing['id'], ['phone' => ''], ['phone' => $phone]);
                }
            }
        } catch (\Throwable $e) {
            \App\Core\Logger::warning('Could not remember the driver', ['name' => $name, 'error' => $e->getMessage()]);
        }
    }

    /** Remove the details; jobs and invoices keep the driver name. */
    public static function delete(int $id): bool
    {
        $driver = self::find($id);
        if ($driver === null) {
            return false;
        }
        Database::transaction(static function () use ($id, $driver): void {
            Database::execute('UPDATE jobs SET driver_id = NULL WHERE driver_id = ?', [$id]); // the jobs keep the driver name
            Database::execute('DELETE FROM drivers WHERE id = ?', [$id]);
            AuditService::record('driver_deleted', 'driver', $id, ['name' => (string) $driver['name']], null);
        });
        return true;
    }
}
