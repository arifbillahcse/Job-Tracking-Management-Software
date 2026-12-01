<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * The list of carriers (client request, v1.9.0). Since v1.30.0 it is the `carriers` table (the Carriers page: name, phone, address, DOT, MC);
 * before that it was a text setting, one name per line, which is copied into the table once.
 *
 * While the list is empty nothing is required (the app works as before). Once it has names, moving a job to In Transit needs one
 * (v1.28.0: picked or typed; a name typed on a job is added to the list). The list can hold any name, a foreman's too (a foreman is sometimes the carrier). A job keeps the carrier name it was
 * given as plain text, so renaming a carrier here does not rename it on jobs that already have it.
 */
final class CarrierList
{
    public const MAX_NAMES = 200;
    public const MAX_LENGTH = 100;

    /** @return array<int,string> the carriers, in the order they were added */
    public static function all(): array
    {
        self::importLegacy();
        return array_map(static fn (array $r): string => (string) $r['name'], Database::fetchAll('SELECT name FROM carriers ORDER BY id ASC'));
    }

    /** True when the list has names: a carrier must then be chosen when a job goes to Stage. */
    public static function required(): bool
    {
        return self::all() !== [];
    }

    /** The list's own spelling of a name (matched ignoring letter case), or null when it is not on the list. */
    public static function find(string $name): ?string
    {
        self::importLegacy();
        $needle = mb_strtolower(self::stripEnd($name));
        if ($needle === '') {
            return null;
        }
        $row = Database::fetchOne('SELECT name FROM carriers WHERE LOWER(name) = ?', [$needle]);
        return $row === null ? null : (string) $row['name'];
    }

    private static function stripEnd(string $name): string
    {
        return rtrim(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), ', ;');
    }

    /**
     * Before version 1.30.0 the list was one name per line in the "carriers" setting. When that setting still holds names they are added to the
     * table (a name already there is left alone) and the setting is emptied, so this happens once. Nothing is removed from any job.
     */
    private static function importLegacy(): void
    {
        $legacy = (string) SettingsService::get('carriers', '');
        if (trim($legacy) === '') {
            return;
        }
        $now = gmdate('Y-m-d H:i:s');
        Database::transaction(static function () use ($legacy, $now): void {
            foreach (preg_split('/\R/u', $legacy) ?: [] as $line) {
                $name = self::tidy($line);
                if ($name === null || Database::fetchValue('SELECT COUNT(*) FROM carriers WHERE LOWER(name) = ?', [mb_strtolower($name)]) > 0) {
                    continue;
                }
                Database::execute('INSERT INTO carriers (name, created_at, updated_at) VALUES (?, ?, ?)', [$name, $now, $now]);
            }
            (new \App\Repositories\SettingsRepository())->set('carriers', '');
            CarrierService::relinkJobs();
        });
        SettingsService::flush();
    }

    /** A name as it would be stored (spaces tidied), or null when it cannot be a carrier name. */
    public static function tidy(string $name): ?string
    {
        $name = rtrim(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), ', ;');
        if ($name === '' || mb_strlen($name) > self::MAX_LENGTH || preg_match('/[\x00-\x1F\x7F<>]/u', $name) === 1) {
            return null;
        }
        return $name;
    }

    /**
     * Put a typed name on the list when it is not there yet (v1.28.0: a carrier can be typed on the job; it is offered next time).
     * Returns the list's spelling, or null when the name is not usable or the list is full. It is audited as a new carrier.
     */
    public static function add(string $name): ?string
    {
        $tidy = self::tidy($name);
        if ($tidy === null) {
            return null;
        }
        $found = self::find($tidy);
        if ($found !== null) {
            return $found;
        }
        if (count(self::all()) >= self::MAX_NAMES) {
            return null;
        }
        $r = CarrierService::save(null, ['name' => $tidy], false);
        return $r['ok'] ? $tidy : null;
    }

    /** The list's spelling of a name, adding it first when it is new. Null when the name cannot be a carrier. */
    public static function resolve(string $name): ?string
    {
        return self::find($name) ?? self::add($name);
    }

    /**
     * Turn the text typed on the Settings page into the stored list.
     *
     * @return array{value:string,error:?string} one name per line, tidy; or the problem
     */
    public static function parse(mixed $text): array
    {
        if (!is_string($text)) {
            return ['value' => '', 'error' => 'The carrier list must be text, one name per line.'];
        }
        $names = [];
        $seen = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $name = rtrim(trim(preg_replace('/\s+/u', ' ', $line) ?? ''), ', ;'); // "ken," is "ken"
            if ($name === '') {
                continue;
            }
            if (mb_strlen($name) > self::MAX_LENGTH) {
                return ['value' => '', 'error' => 'A carrier name can be at most ' . self::MAX_LENGTH . ' characters: "' . mb_substr($name, 0, 30) . '..."'];
            }
            if (preg_match('/[\x00-\x1F\x7F<>]/u', $name) === 1) {
                return ['value' => '', 'error' => 'A carrier name cannot contain < or > or control characters: "' . mb_substr($name, 0, 30) . '"'];
            }
            $key = mb_strtolower($name);
            if (isset($seen[$key])) {
                continue; // the same name twice is kept once
            }
            $seen[$key] = true;
            $names[] = $name;
        }
        if (count($names) > self::MAX_NAMES) {
            return ['value' => '', 'error' => 'The list can hold at most ' . self::MAX_NAMES . ' carriers.'];
        }
        return ['value' => implode("\n", $names), 'error' => null];
    }
}
