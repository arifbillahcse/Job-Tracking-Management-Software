<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Response;
use App\Repositories\TripRepository;
use Generator;

/**
 * CSV export of trips (trips.export): the filtered trip list as one line per job row with the trip details repeated
 * (the shape of the client's sheet), and the foreman-wise report. UTF-8 with a BOM so Excel reads it, streamed in
 * chunks, and spreadsheet formulas are neutralised exactly as in the job export. Expense columns only for users
 * with trips.financials.
 */
final class TripExportService
{
    public const MAX_ROWS = 50000;
    private const CHUNK = 500;

    private const ACTIVITY_LABELS = ['pickup' => 'Pickup', 'delivery' => 'Delivery', 'other' => 'Other'];
    private const MONEY_LABELS = ['diesel' => 'Diesel', 'hotels' => 'Hotels', 'helper' => 'Helpers', 'misc' => 'MISC', 'commission' => 'Commission', 'extra' => 'Extra'];
    private const COLLECTED_LABELS = ['zelle' => 'Zelle'];
    // v1.56.0 (client: "where it says BH change it to BH collected, where it says Foreman change it to Foreman collected"): the old BH
    // (text) and Foreman (pay) columns are no longer typed; what they hold is kept and exported last, marked (old).
    private const OLD_LABELS = ['bh' => 'BH (old)', 'foreman_pay' => 'Foreman (old)'];
    private const SHEET_LABELS = ['addio' => 'Addio', 'total_to_bh' => 'Total to BH'];

    public function __construct(private TripRepository $trips = new TripRepository())
    {
    }

    /** @return array<string,string> column key => heading, in file order (the client's sheet labels) */
    public static function columns(bool $money, bool $phone = false): array
    {
        $columns = [
            'trip_number' => 'Trip Number', 'begins_on' => 'Trip Begins', 'ends_on' => 'Trip Ends',
            'job_number' => 'Job #', 'customer_name' => 'Customer Name', 'customer_phone' => 'Customer Phone', 'job_date' => 'Date', 'activity' => 'Activity',
            'from_location' => 'From', 'to_location' => 'To',
        ];
        if (!$phone) {
            unset($columns['customer_phone']);
        }
        if ($money) {
            $columns += self::SHEET_LABELS;
        }
        if ($money) {
            $columns += ['bh_collected' => 'BH Collected', 'foreman_collected' => 'Foreman Collected'];
            $columns += ['diesel' => self::MONEY_LABELS['diesel'], 'gallon' => 'Gallon'] + self::MONEY_LABELS; // v1.57.0: Gallon next to Diesel
        }
        $columns += ['remark' => 'Remarks', 'foreman_name' => 'Foreman Name'];
        // v1.34.0: the new columns go last, so the positions of the columns people already use do not move.
        return $money ? $columns + self::COLLECTED_LABELS + self::OLD_LABELS : $columns + ['bh' => 'BH (old)'];
    }

    public function tooLarge(TripCriteria $criteria): bool
    {
        return $this->trips->countJobRows($criteria) > self::MAX_ROWS;
    }

    public function csv(TripCriteria $criteria, bool $money): Response
    {
        $columns = self::columns($money, \App\Core\Auth::can('jobs.view'));
        $count = min($this->trips->countJobRows($criteria), self::MAX_ROWS);
        AuditService::record('trips_exported', 'trip', null, null, ['format' => 'csv', 'rows' => $count, 'filters' => $criteria->linkParams()]);

        return $this->stream('trips-' . gmdate('Ymd-His') . '.csv', array_values($columns), $this->rows($criteria, array_keys($columns)));
    }

    /** @param array{rows:array<int,array<string,mixed>>,totals:array<string,string|int>,money:bool} $report */
    public function reportCsv(array $report, TripCriteria $criteria): Response
    {
        $head = ['Foreman', 'Trips', 'Jobs', 'Entries'];
        if ($report['money']) {
            $head = [...$head, ...array_values(self::MONEY_LABELS), 'Total Expenses'];
        }
        $lines = (function () use ($report): Generator {
            foreach ($report['rows'] as $r) {
                yield $this->reportLine($r['name'], $r, $report['money']);
            }
            yield $this->reportLine('Total', $report['totals'], $report['money']);
        })();
        AuditService::record('trips_exported', 'trip', null, null, ['format' => 'csv', 'report' => 'by foreman', 'rows' => count($report['rows']), 'filters' => $criteria->linkParams()]);

        return $this->stream('trips-by-foreman-' . gmdate('Ymd-His') . '.csv', $head, $lines);
    }

    /**
     * @param array<string,mixed> $r
     * @return array<int,string>
     */
    private function reportLine(string $name, array $r, bool $money): array
    {
        $line = [$name, (string) $r['trips'], (string) $r['jobs'], (string) $r['entries']];
        if ($money) {
            foreach ([...array_keys(self::MONEY_LABELS), 'total'] as $k) {
                $line[] = (string) $r[$k];
            }
        }
        return $line;
    }

    /**
     * @param array<int,string> $heading
     * @param iterable<int,array<int,string|null>> $lines
     */
    private function stream(string $filename, array $heading, iterable $lines): Response
    {
        return Response::stream(static function () use ($heading, $lines): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $heading, ',', '"', '');
            foreach ($lines as $line) {
                fputcsv($out, array_map([ExportService::class, 'safeCell'], $line), ',', '"', '');
            }
            fclose($out);
        }, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * @param array<int,string> $keys
     * @return Generator<int,array<int,string|null>>
     */
    private function rows(TripCriteria $criteria, array $keys): Generator
    {
        $sent = 0;
        $counted = [];
        for ($offset = 0; $sent < self::MAX_ROWS; $offset += self::CHUNK) {
            $chunk = $this->trips->jobRows($criteria, min(self::CHUNK, self::MAX_ROWS - $sent), $offset);
            if ($chunk === []) {
                return;
            }
            foreach ($chunk as $row) {
                if (($row['total_to_bh'] ?? null) === null && (\App\Core\Auth::can('jobs.view_financials') || \App\Core\Auth::can('jobs.edit_financials'))) {
                    $row['total_to_bh'] = $row['job_bh_total'] ?? null; // the job's own Total to BH by default, as on the trip page
                }
                // v1.72.0: a job's Total to BH once per trip, as on the trip page (rows of a trip come together, oldest first).
                $key = \App\Services\TripService::sameJobKey($row);
                if ($key !== null && ($row['total_to_bh'] ?? null) !== null && $row['total_to_bh'] !== '') {
                    $tripKey = (string) ($row['trip_id'] ?? '') . '|' . $key;
                    if (isset($counted[$tripKey])) {
                        $row['total_to_bh'] = null;
                    } else {
                        $counted[$tripKey] = true;
                    }
                }
                yield array_map(static function (string $k) use ($row): ?string {
                    $v = $row[$k] ?? null;
                    if ($v === null) {
                        return null;
                    }
                    if ($k === 'activity') {
                        return self::ACTIVITY_LABELS[$v] ?? (string) $v;
                    }
                    return (isset(self::MONEY_LABELS[$k]) || in_array($k, ['grand', 'job_beg', 'depo', 'addio', 'total_to_bh', 'foreman_pay', 'zelle', 'bh_collected', 'foreman_collected', 'gallon'], true)) ? number_format((float) $v, $k === 'gallon' ? 3 : 2, '.', '') : (string) $v;
                }, $keys);
                $sent++;
            }
            if (count($chunk) < self::CHUNK) {
                return;
            }
        }
    }
}
