<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;

/**
 * THE single definition of the job sections. Dashboard counts and every list page build their
 * WHERE clause from condition(), so they cannot disagree. A job's section is never stored; it is
 * computed from status and 1st available date every time, so changing either moves the job automatically.
 *
 *   With the default basis "pickup" (assumption L1, settings.section_basis) the date is the pickup date (the 1st available date
 *   when a job has none): Ready = that date is no older than N days; More Than N Days = older than N days. With basis
 *   "first_available" the original rule below applies.
 *
 *   Ready for Delivery  status = booked AND available date from today - N days to today + N days   (assumptions A2, K1)
 *   More Than 30 Days   status = booked AND available date more than N days away, in the future OR in the past
 *                       (jobs that have already waited more than N days are the ones that carry the storage fee)
 *   Stage               status = staged (carrier and driver chosen; not on the road yet)
 *   In Transit          status = in_transit
 *   Delivered           status = delivered
 *   All Jobs            every job that is not deleted (also on hold / cancelled, which belong to no other section)
 *
 * N is settings.ready_threshold_days (default 30).
 */
final class JobBucket
{
    public const ALL = 'all';
    public const BOOKED = 'booked';
    public const FUTURE = 'future';
    public const READY = 'ready';
    public const LATER = 'later';
    public const STORAGE = 'storage';
    public const STAGE = 'stage';
    public const TRANSIT = 'transit';
    public const DELIVERED = 'delivered';

    /**
     * @return array<string,array{label:string,path:string,icon:string,tone:string}>
     */
    public static function definitions(): array
    {
        return [
            self::ALL       => ['label' => 'All Jobs',            'path' => '/jobs',             'icon' => 'briefcase',    'tone' => 'all'],
            self::BOOKED    => ['label' => 'Booked Jobs',         'path' => '/jobs/booked',      'icon' => 'inbox',        'tone' => 'booked'],
            self::FUTURE    => ['label' => 'Future Jobs',         'path' => '/jobs/future',      'icon' => 'calendar',     'tone' => 'future'],
            self::READY     => ['label' => 'Ready for Delivery',  'path' => '/jobs/ready',       'icon' => 'clock',        'tone' => 'ready'],
            self::LATER     => ['label' => 'More Than 30 Days',   'path' => '/jobs/more-than-30', 'icon' => 'calendar',     'tone' => 'later'],
            self::STORAGE   => ['label' => 'Jobs in Storage',     'path' => '/jobs/in-storage',  'icon' => 'archive',      'tone' => 'storage'],
            self::STAGE     => ['label' => 'Stage',               'path' => '/jobs/stage',       'icon' => 'inbox',        'tone' => 'stage'],
            self::TRANSIT   => ['label' => 'In Transit',          'path' => '/jobs/in-transit',  'icon' => 'truck',        'tone' => 'transit'],
            self::DELIVERED => ['label' => 'Delivered',           'path' => '/jobs/delivered',   'icon' => 'check-circle', 'tone' => 'delivered'],
        ];
    }

    public static function isValid(string $bucket): bool
    {
        return array_key_exists($bucket, self::definitions());
    }

    /** Section title with the configured threshold, e.g. "More Than 45 Days". */
    public static function label(string $bucket): string
    {
        $label = self::definitions()[$bucket]['label'] ?? $bucket;
        return $bucket === self::LATER ? 'More Than ' . self::threshold() . ' Days' : $label;
    }

    /** Days ahead that still count as "ready for delivery" (settings.ready_threshold_days). */
    public static function threshold(): int
    {
        $value = SettingsService::get('ready_threshold_days', '30');
        // A blank or non-numeric value must not silently become 0 (which would empty the Ready list).
        return is_numeric($value) ? max(0, min(3650, (int) $value)) : 30;
    }

    public const BASES = ['pickup' => 'Pickup date', 'first_available' => '1st available date'];

    /**
     * Which date the sections are counted from (settings.section_basis, assumption L1):
     * "pickup" = the pickup date, or the 1st available date when a job has no pickup date; "first_available" = the original rule.
     */
    public static function basis(): string
    {
        $basis = (string) SettingsService::get('section_basis', 'pickup');
        return isset(self::BASES[$basis]) ? $basis : 'pickup';
    }

    /** SQL expression for the date a booked job's age is counted from. */
    public static function dateSql(string $alias = 'j'): string
    {
        return self::basis() === 'pickup' ? "COALESCE({$alias}.pickup_date, {$alias}.first_available_date)" : "{$alias}.first_available_date";
    }

    /**
     * The date this job's age is counted from (PHP twin of dateSql()).
     *
     * @param array<string,mixed> $job
     */
    public static function dateOf(array $job): string
    {
        $pickup = (string) ($job['pickup_date'] ?? '');
        return self::basis() === 'pickup' && $pickup !== '' ? substr($pickup, 0, 10) : substr((string) ($job['first_available_date'] ?? ''), 0, 10);
    }

    /** v1.77.0: the job's 1st available date, or '' when it is TBA. */
    public static function availableOf(array $job): string
    {
        return substr((string) ($job['first_available_date'] ?? ''), 0, 10);
    }

    /** True when the pickup basis is active but this job has no pickup date, so its 1st available date is used instead. */
    public static function usesFallback(array $job): bool
    {
        return self::basis() === 'pickup' && (string) ($job['pickup_date'] ?? '') === '';
    }

    /** Oldest available date that is still "ready": today - threshold (older jobs have waited too long and move to More Than N Days). */
    public static function pastCutoff(): string
    {
        return Clock::addDays(Clock::today(), -self::threshold());
    }

    /** Last available date that is still "ready": today + threshold. */
    public static function cutoff(): string
    {
        return Clock::addDays(Clock::today(), self::threshold());
    }

    /**
     * SQL condition (positional parameters) selecting the jobs of a section.
     *
     * @return array{0:string,1:array<int,mixed>}
     */
    public static function condition(string $bucket, string $alias = 'j'): array
    {
        $base = "{$alias}.deleted_at IS NULL";
        $d = self::dateSql($alias);

        if ($bucket === self::BOOKED) {
            // Every job that has not been delivered yet (booked, on the road, on hold); delivered and cancelled jobs are not booked.
            return ["{$base} AND {$alias}.status IN (?, ?, ?, ?)", ['booked', 'staged', 'in_transit', 'on_hold']];
        }
        if ($bucket === self::STORAGE) {
            // v1.76.0 (client: "Jobs in Storage"): the goods are in the warehouse: booked or on hold, and picked up
            // (pickup date before today: v1.78.0, today's pickup is still a Future Job; a job with no pickup date counts). Overlaps Ready / More Than N Days.
            if (self::basis() === 'first_available') {
                // v1.85.0 (client, 1st available basis): ONLY picked-up jobs whose 1st available date is TBA or more than N days away;
                // the ones more than N days away are also in More Than N Days, and a date within N days (or passed) is Ready for Delivery.
                // A picked-up job on hold stays here whatever its date: it is in the warehouse and in no other section.
                return ["{$base} AND ({$alias}.pickup_date IS NULL OR {$alias}.pickup_date < ?) AND ({$alias}.status = ? OR ({$alias}.status = ? AND ({$alias}.first_available_date IS NULL OR {$alias}.first_available_date > ?)))", [Clock::today(), 'on_hold', 'booked', self::cutoff()]];
            }
            return ["{$base} AND {$alias}.status IN (?, ?) AND ({$alias}.pickup_date IS NULL OR {$alias}.pickup_date < ?)", ['booked', 'on_hold', Clock::today()]];
        }
        if ($bucket === self::FUTURE) {
            // Booked jobs with a pickup date today or later: not picked up yet (v1.78.0, client: "today job still in future if I am picking it up after").
            // A job with no pickup date is not a future job.
            return ["{$base} AND {$alias}.status = ? AND {$alias}.pickup_date IS NOT NULL AND {$alias}.pickup_date >= ?", ['booked', Clock::today()]];
        }

        if (self::basis() === 'pickup' && in_array($bucket, [self::READY, self::LATER], true)) {
            // Age rule: picked up from N days ago up to yesterday is Ready; older than N days is More Than N Days; today or later is Future Jobs.
            return $bucket === self::READY
                // v1.77.0 (client, option A): Ready also needs a 1st available date within N days; TBA or further away = Jobs in Storage only
                ? ["{$base} AND {$alias}.status = ? AND {$d} >= ? AND ({$alias}.pickup_date IS NULL OR {$alias}.pickup_date < ?) AND {$alias}.first_available_date IS NOT NULL AND {$alias}.first_available_date <= ?", ['booked', self::pastCutoff(), Clock::today(), self::cutoff()]]
                : ["{$base} AND {$alias}.status = ? AND {$d} < ?", ['booked', self::pastCutoff()]];
        }

        // v1.85.0 (client, 1st available basis): a job not picked up yet (pickup today or later) is in Future Jobs only. A picked-up job is
        // Ready for Delivery when its 1st available date is within N days or has passed (client: "should be ready for delivery"), and
        // More Than N Days (and Jobs in Storage) when it is more than N days away. TBA = Jobs in Storage only.
        $picked = "({$alias}.pickup_date IS NULL OR {$alias}.pickup_date < ?)";
        return match ($bucket) {
            self::READY => ["{$base} AND {$alias}.status = ? AND {$picked} AND {$alias}.first_available_date IS NOT NULL AND {$alias}.first_available_date <= ?", ['booked', Clock::today(), self::cutoff()]],
            self::LATER => ["{$base} AND {$alias}.status = ? AND {$picked} AND {$alias}.first_available_date > ?", ['booked', Clock::today(), self::cutoff()]],
            self::STAGE => ["{$base} AND {$alias}.status = ?", ['staged']],
            self::TRANSIT => ["{$base} AND {$alias}.status = ?", ['in_transit']],
            self::DELIVERED => ["{$base} AND {$alias}.status = ?", ['delivered']],
            default => [$base, []],
        };
    }

    /**
     * Which section a job currently belongs to, or null (on hold / cancelled). PHP twin of condition(),
     * used for display; the tests assert both agree.
     *
     * @param array<string,mixed> $job
     */
    public static function of(array $job): ?string
    {
        return match ((string) $job['status']) {
            // v1.77.0: a 1st available date that is TBA (or, counting from pickup, more than N days away) puts a picked-up job in Jobs in Storage only
            'booked' => self::basis() === 'pickup'
                ? ((string) ($job['pickup_date'] ?? '') !== '' && substr((string) $job['pickup_date'], 0, 10) >= Clock::today() ? self::FUTURE
                    : (self::dateOf($job) === '' ? self::STORAGE
                    : (self::dateOf($job) >= self::pastCutoff() ? (self::availableOf($job) !== '' && self::availableOf($job) <= self::cutoff() ? self::READY : self::STORAGE) : self::LATER)))
                : ((string) ($job['pickup_date'] ?? '') !== '' && substr((string) $job['pickup_date'], 0, 10) >= Clock::today() ? self::FUTURE
                    : (self::availableOf($job) === '' ? self::STORAGE
                    : (self::availableOf($job) <= self::cutoff() ? self::READY : self::LATER))),
            'staged' => self::STAGE,
            'in_transit' => self::TRANSIT,
            'delivered' => self::DELIVERED,
            default => null,
        };
    }

    /**
     * Countdown shown next to the available date of a booked job.
     *
     * @param array<string,mixed> $job
     * @return array{text:string,tone:string}|null tone: danger (overdue), warning (today), ready, later
     */
    public static function availability(array $job): ?array
    {
        if ((string) $job['status'] !== 'booked') {
            return null;
        }
        if (self::availableOf($job) === '') {
            return ['text' => 'TBA', 'tone' => 'later']; // v1.77.0: no 1st available date yet
        }

        $days = Clock::daysBetween(Clock::today(), (string) $job['first_available_date']);

        return match (true) {
            $days < 0 => ['text' => 'Overdue by ' . abs($days) . ' day' . (abs($days) === 1 ? '' : 's'), 'tone' => 'danger'],
            $days === 0 => ['text' => 'Today', 'tone' => 'warning'],
            $days === 1 => ['text' => 'Tomorrow', 'tone' => $days <= self::threshold() ? 'ready' : 'later'],
            default => ['text' => 'in ' . $days . ' days', 'tone' => $days <= self::threshold() ? 'ready' : 'later'],
        };
    }

    /** The day a booked job moves from "More Than N Days" into "Ready for Delivery". */
    public static function movesToReadyOn(string $availableDate): string
    {
        return Clock::addDays($availableDate, -self::threshold());
    }
}
