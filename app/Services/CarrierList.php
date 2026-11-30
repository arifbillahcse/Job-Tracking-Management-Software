<?php

declare(strict_types=1);

namespace App\Services;

/**
 * The fixed list of carriers (client request, v1.9.0), kept in the `carriers` setting, one name per line, and edited on the Settings page.
 *
 * While the list is empty nothing is required (the app works as before). Once it has names, moving a job to In Transit needs one
 * (v1.28.0: picked or typed; a name typed on a job is added to the list). The list can hold any name, a foreman's too (a foreman is sometimes the carrier). A job keeps the carrier name it was
 * given as plain text, so renaming a carrier here does not rename it on jobs that already have it.
 */
final class CarrierList
{
    public const MAX_NAMES = 200;
    public const MAX_LENGTH = 100;

    /** @return array<int,string> the carriers, in the order they were typed */
    public static function all(): array
    {
        $text = (string) SettingsService::get('carriers', '');
        // A comma or semicolon at the end of a line (a list typed like "ken, dylan,") is not part of the name.
        return $text === '' ? [] : array_values(array_filter(array_map(static fn (string $n): string => rtrim(trim($n), ", ;\t"), explode("\n", $text)), static fn (string $n): bool => $n !== ''));
    }

    /** True when the list has names: a carrier must then be chosen when a job goes In Transit. */
    public static function required(): bool
    {
        return self::all() !== [];
    }

    /** The list's own spelling of a name (matched ignoring letter case), or null when it is not on the list. */
    public static function find(string $name): ?string
    {
        $needle = mb_strtolower(trim($name));
        foreach (self::all() as $carrier) {
            if (mb_strtolower($carrier) === $needle) {
                return $carrier;
            }
        }
        return null;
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
     * Returns the list's spelling, or null when the name is not usable or the list is full. The change is audited like a Settings change.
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
        $all = self::all();
        if (count($all) >= self::MAX_NAMES) {
            return null;
        }
        $all[] = $tidy;
        SettingsService::update(['carriers' => implode("\n", $all)]);
        return $tidy;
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
