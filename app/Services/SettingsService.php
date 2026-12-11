<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Repositories\SettingsRepository;
use DateTimeZone;
use Throwable;

/**
 * Read access to the `settings` table with a per-request cache.
 * Falls back to the supplied default when the table is unavailable (e.g. before migrations ran).
 */
final class SettingsService
{
    /** @var array<string,string|null>|null */
    private static ?array $cache = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        if (self::$cache === null) {
            try {
                self::$cache = (new SettingsRepository())->all();
            } catch (Throwable) {
                self::$cache = [];
            }
        }
        return self::$cache[$key] ?? $default;
    }

    /** Drop the cache (after a setting changes, and in tests). */
    public static function flush(): void
    {
        self::$cache = null;
    }

    public const PAGE_SIZES = ['10', '25', '50', '100'];

    /**
     * Current value of every editable setting (stored value, else the shipped default).
     *
     * @return array<string,string>
     */
    public static function editable(): array
    {
        $defaults = (array) Config::get('settings', []);
        $out = [];
        foreach (self::KEYS as $key) {
            $out[$key] = (string) (self::get($key) ?? ($defaults[$key] ?? ''));
        }
        return $out;
    }

    /** Settings the page may change. Anything else in the table (or in a request) is ignored. */
    public const KEYS = ['company_name', 'ready_threshold_days', 'section_basis', 'currency_symbol', 'timezone', 'page_size', 'storage_fee_rate', 'storage_fee_after_days', 'storage_fee_basis', 'storage_fee_mode', 'carriers', 'company_address', 'company_phone', 'company_dot', 'company_mc', 'whats_new_until'];

    /** Changing any of these re-assesses every open job's storage fee. */
    public const STORAGE_KEYS = ['storage_fee_rate', 'storage_fee_after_days', 'storage_fee_basis', 'storage_fee_mode'];

    /**
     * @param array<string,mixed> $input
     * @return array{values:array<string,string>,errors:array<string,string>}
     */
    public static function validate(array $input): array
    {
        $errors = [];
        $values = [];

        $name = self::clean($input['company_name'] ?? '');
        if ($name === '' || mb_strlen($name) > 60) {
            $errors['company_name'] = 'Enter a company name of up to 60 characters.';
        }
        $values['company_name'] = $name;

        $days = is_string($input['ready_threshold_days'] ?? null) ? trim($input['ready_threshold_days']) : '';
        if (filter_var($days, FILTER_VALIDATE_INT) === false || (int) $days < 1 || (int) $days > 365) {
            $errors['ready_threshold_days'] = 'Enter a whole number of days from 1 to 365.';
        }
        $values['ready_threshold_days'] = (string) (int) $days;

        $sectionBasis = is_string($input['section_basis'] ?? null) ? trim($input['section_basis']) : '';
        if (!isset(JobBucket::BASES[$sectionBasis])) {
            $errors['section_basis'] = 'Choose pickup date or 1st available date.';
        }
        $values['section_basis'] = $sectionBasis;

        $symbol = self::clean($input['currency_symbol'] ?? '');
        if ($symbol === '' || mb_strlen($symbol) > 3) {
            $errors['currency_symbol'] = 'Enter a currency symbol of 1 to 3 characters.';
        }
        $values['currency_symbol'] = $symbol;

        $zone = is_string($input['timezone'] ?? null) ? trim($input['timezone']) : '';
        if (!in_array($zone, DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = 'Choose a time zone from the list.';
        }
        $values['timezone'] = $zone;

        $size = is_string($input['page_size'] ?? null) ? trim($input['page_size']) : '';
        if (!in_array($size, self::PAGE_SIZES, true)) {
            $errors['page_size'] = 'Choose one of ' . implode(', ', self::PAGE_SIZES) . '.';
        }
        $values['page_size'] = $size;

        $rate = is_string($input['storage_fee_rate'] ?? null) ? trim($input['storage_fee_rate']) : '';
        // Cents are accepted too: "60c", "60 cents" or "60¢" mean 0.6 dollars per CF.
        if (preg_match('/^(\d{1,6}(?:\.\d{1,4})?|\.\d{1,4})\s*(?:c|¢|cents?)$/iu', $rate, $cents) === 1) {
            $rate = rtrim(rtrim(number_format((float) $cents[1] / 100, 6, '.', ''), '0'), '.');
            $rate = $rate === '' ? '0' : $rate;
        }
        if (preg_match('/^(\d{1,4}(\.\d{1,4})?|\.\d{1,4})$/', $rate) !== 1 || (float) $rate > 1000) {
            $errors['storage_fee_rate'] = 'Enter a rate such as 0.6 (up to 4 decimals, at most 1000). Use 0 for no storage fee.';
        }
        $values['storage_fee_rate'] = $rate === '' ? '' : rtrim(rtrim(number_format((float) $rate, 4, '.', ''), '0'), '.');
        if ($values['storage_fee_rate'] === '' && !isset($errors['storage_fee_rate'])) {
            $values['storage_fee_rate'] = '0';
        }

        $storageDays = is_string($input['storage_fee_after_days'] ?? null) ? trim($input['storage_fee_after_days']) : '';
        if (filter_var($storageDays, FILTER_VALIDATE_INT) === false || (int) $storageDays < 0 || (int) $storageDays > 3650) {
            $errors['storage_fee_after_days'] = 'Enter a whole number of days from 0 to 3650.';
        }
        $values['storage_fee_after_days'] = (string) (int) $storageDays;

        $basis = is_string($input['storage_fee_basis'] ?? null) ? trim($input['storage_fee_basis']) : '';
        if (!isset(StorageFeeService::BASIS[$basis])) {
            $errors['storage_fee_basis'] = 'Choose where the waiting time is counted from.';
        }
        $values['storage_fee_basis'] = $basis;

        $mode = is_string($input['storage_fee_mode'] ?? null) ? trim($input['storage_fee_mode']) : '';
        if (!isset(StorageFeeService::MODES[$mode])) {
            $errors['storage_fee_mode'] = 'Choose whether the fee is charged every month or once.';
        }
        $values['storage_fee_mode'] = $mode;

        // The carrier list now lives on the Carriers page; a posted "carriers" text (an old form) is still checked and copied into it.
        if (array_key_exists('carriers', $input)) {
            $carriers = CarrierList::parse($input['carriers']);
            if ($carriers['error'] !== null) {
                $errors['carriers'] = $carriers['error'];
            }
            $values['carriers'] = $carriers['value'];
        }

        // v1.66.0: the last day "What's new" is shown (empty = off). Kept as it is when a form does not send it.
        if (array_key_exists('whats_new_until', $input)) {
            $until = is_string($input['whats_new_until']) ? trim($input['whats_new_until']) : '';
            $date = $until === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $until);
            if ($until !== '' && ($date === false || $date->format('Y-m-d') !== $until)) {
                $errors['whats_new_until'] = 'Enter a date, or leave it empty to switch "What\'s new" off.';
            }
            $values['whats_new_until'] = $until;
        }

        foreach (CompanyProfile::FIELDS as $key => [$label, $max, $pattern]) {
            $text = self::clean($input[$key] ?? '');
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
     * Save validated values. Returns only what actually changed, as old/new pairs; the change and its
     * audit entry are written together.
     *
     * @param array<string,string> $values
     * @return array{old:array<string,string>,new:array<string,string>}
     */
    public static function update(array $values): array
    {
        $current = self::editable();
        $old = [];
        $new = [];
        foreach (self::KEYS as $key) {
            if (isset($values[$key]) && $values[$key] !== $current[$key]) {
                $old[$key] = $current[$key];
                $new[$key] = $values[$key];
            }
        }
        if ($new === []) {
            return ['old' => [], 'new' => []];
        }

        Database::transaction(static function () use ($new, $old): void {
            $repo = new SettingsRepository();
            foreach ($new as $key => $value) {
                $repo->set($key, $value);
            }
            AuditService::record('settings_updated', 'settings', null, $old, $new);
        });
        self::flush();
        if (array_intersect(self::STORAGE_KEYS, array_keys($new)) !== []) {
            StorageFeeService::refresh();
        }

        return ['old' => $old, 'new' => $new];
    }

    /** Collapse whitespace and drop control characters. */
    private static function clean(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        return trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $value));
    }
}
