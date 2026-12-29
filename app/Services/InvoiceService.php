<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;

/**
 * Saved invoices (v1.16.0; company invoices v1.17.0). A Carrier Statement is saved as a numbered invoice (DI-1, DI-2, ...): a SNAPSHOT of its lines, so editing a
 * job later never changes an invoice that was already given out. Everything is recomputed here from the jobs; nothing the browser
 * posts (amounts, lines) is trusted. A job is on at most one open invoice: jobs already on an invoice are left out unless asked for,
 * and voiding an invoice frees its jobs again (a job may be on one open driver invoice AND one open company invoice, they are different
 * documents). A carrier / driver statement is saved as a driver invoice (DI), a company-only statement as a company invoice (CI), and the
 * company invoices of a driver invoice can be generated from it. Money is added in whole cents.
 *
 *   total = subtotal (Bal. Due total) - carrier_fee (CF Pay total) - labor - pads + paid_amount
 */
final class InvoiceService
{
    public const TYPES = ['DI' => 'Carrier Invoice', 'CI' => 'Company Invoice']; // DI shown as Carrier Invoice since v1.45.0 (menu: Invoice / Carrier)
    public const MAX_REMARKS = 2000;
    public const PER_PAGE = 25;
    /** Lines on a typed invoice (the form posts about 11 fields per line and PHP allows 1000 by default). */
    public const MAX_MANUAL_LINES = 60;
    private const MAX_FEE_CENTS = 9999999999; // one line's CF Pay may be at most $99,999,999.99

    /** The number as printed, like DI-12. @param array<string,mixed> $invoice */
    public static function number(array $invoice): string
    {
        return (string) $invoice['type'] . '-' . (int) $invoice['seq'];
    }

    /**
     * The names for the Company and Driver drop-downs of the invoice list: the saved companies and drivers plus every name that is on an
     * invoice (an imported invoice may name one that has no record).
     *
     * @return array{companies:array<int,string>,drivers:array<int,string>}
     */
    public static function choices(): array
    {
        $names = static function (string $sql): array {
            $out = [];
            foreach (Database::fetchAll($sql) as $r) {
                $n = trim((string) $r['n']);
                if ($n !== '' && !isset($out[mb_strtolower($n)])) {
                    $out[mb_strtolower($n)] = $n;
                }
            }
            ksort($out);
            return array_values($out);
        };
        return [
            'companies' => $names("SELECT name AS n FROM carriers UNION SELECT broker AS n FROM invoices WHERE broker IS NOT NULL UNION SELECT broker AS n FROM invoice_lines WHERE broker IS NOT NULL"),
            'drivers' => $names("SELECT name AS n FROM drivers UNION SELECT driver AS n FROM invoices WHERE driver IS NOT NULL UNION SELECT driver AS n FROM invoice_lines WHERE driver IS NOT NULL"),
        ];
    }

    /** @param array<string,mixed> $invoice @return string open | paid | void */
    public static function status(array $invoice): string
    {
        if (($invoice['voided_at'] ?? null) !== null) {
            return 'void';
        }
        return ($invoice['paid_on'] ?? null) !== null ? 'paid' : 'open';
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM invoices WHERE id = ?', [$id]);
    }

    /** @return array<int,array<string,mixed>> */
    public static function lines(int $id): array
    {
        return Database::fetchAll('SELECT * FROM invoice_lines WHERE invoice_id = ? ORDER BY sort_order ASC, id ASC', [$id]);
    }

    /**
     * The invoices (not voided) that hold each job, for marking jobs on the statement.
     *
     * @param array<int,int> $jobIds
     * @param string $type only invoices of this type (DI or CI), or '' for all
     * @return array<int,array<int,string>> job id => numbers
     */
    public static function numbersForJobs(array $jobIds, string $type = ''): array
    {
        $jobIds = array_values(array_unique(array_filter(array_map('intval', $jobIds), static fn (int $id): bool => $id > 0)));
        if ($jobIds === []) {
            return [];
        }
        $out = [];
        foreach (array_chunk($jobIds, 400) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            $rows = Database::fetchAll(
                "SELECT il.job_id, iv.type, iv.seq FROM invoice_lines il JOIN invoices iv ON iv.id = il.invoice_id WHERE iv.voided_at IS NULL AND il.job_id IN ({$marks})" . ($type !== '' ? ' AND iv.type = ?' : '') . ' ORDER BY iv.id ASC',
                $type !== '' ? [...$chunk, $type] : $chunk
            );
            foreach ($rows as $r) {
                $out[(int) $r['job_id']][] = (string) $r['type'] . '-' . (int) $r['seq'];
            }
        }
        return $out;
    }

    /**
     * The invoices that hold a job (v1.39.0, shown on the job page), newest first, cancelled ones included and marked by voided_at.
     *
     * @return array<int,array<string,mixed>> id, type, seq, invoice_date, total, paid_on, voided_at
     */
    public static function forJob(int $jobId): array
    {
        return Database::fetchAll(
            'SELECT DISTINCT iv.id, iv.type, iv.seq, iv.invoice_date, iv.total, iv.paid_on, iv.voided_at FROM invoices iv JOIN invoice_lines il ON il.invoice_id = iv.id WHERE il.job_id = ? ORDER BY iv.id DESC LIMIT 50',
            [$jobId]
        );
    }

    /** The type a statement is saved as: a carrier or driver statement is a driver invoice (DI), a company-only one a company invoice (CI), nothing chosen = ''. */
    public static function typeFor(string $carrier, string $driver, string $broker): string
    {
        if ($carrier !== '' || $driver !== '') {
            return 'DI';
        }
        return $broker !== '' ? 'CI' : '';
    }

    /**
     * Save the current statement as an invoice.
     *
     * @return array{ok:bool,error?:string,id?:int,number?:string}
     */
    public static function create(
        string $carrier,
        string $driver,
        string $broker,
        string $from,
        string $to,
        int $laborCents,
        int $padsCents,
        int $paidCents,
        string $remarks,
        string $date,
        bool $includeInvoiced
    ): array {
        $type = self::typeFor($carrier, $driver, $broker);
        if ($type === '') {
            return ['ok' => false, 'error' => 'Choose a carrier, a driver or a company to save an invoice.'];
        }
        $date = trim($date) === '' ? Clock::today() : trim($date);
        if (CarrierStatement::parseDate($date, 'Invoice date')['error'] !== null) {
            return ['ok' => false, 'error' => 'The invoice date is not a valid date.'];
        }
        $remarks = trim($remarks);
        if (mb_strlen($remarks) > self::MAX_REMARKS) {
            return ['ok' => false, 'error' => 'The remarks can be at most ' . self::MAX_REMARKS . ' characters.'];
        }

        if (self::onePerJob()) {
            $includeInvoiced = false; // v1.51.0: a job already on an invoice of any kind is never put on another one
        }
        $statement = CarrierStatement::build($carrier, $driver, $broker, $from, $to, $laborCents, $padsCents, $paidCents, $includeInvoiced ? '' : (self::onePerJob() ? 'ANY' : $type));
        if ($statement['rows'] === []) {
            $any = CarrierStatement::build($carrier, $driver, $broker, $from, $to);
            return ['ok' => false, 'error' => $any['rows'] !== [] && !$includeInvoiced
                ? (self::onePerJob() ? 'Every job here is already on a saved invoice. A job can be on only one invoice.' : 'Every job here is already on a saved ' . strtolower(self::TYPES[$type]) . '. Tick "Also include jobs already on an invoice" to invoice them again.')
                : 'There are no jobs to invoice.'];
        }
        if ($statement['truncated']) {
            return ['ok' => false, 'error' => 'There are too many jobs for one invoice (more than ' . CarrierStatement::MAX_ROWS . '). Choose dates to narrow it down.'];
        }
        $incomplete = (int) $statement['totals']['incomplete'];
        if ($incomplete > 0) {
            return ['ok' => false, 'error' => $incomplete . ' job' . ($incomplete === 1 ? ' has' : 's have') . ' no carrier rate or no actual CF, so its CF Pay is unknown. Enter the Carrier rate and the A-CF on the job first, then save the invoice.'];
        }

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $id = (int) Database::transaction(static fn (): int => self::insert($type, $statement, $carrier, $driver, $broker, $from, $to, $remarks, $date));
                $invoice = self::find($id) ?? [];
                AuditService::record('invoice_created', 'invoice', $id, null, [
                    'number' => self::number($invoice), 'carrier' => $carrier, 'driver' => $driver, 'company' => $broker,
                    'jobs' => $statement['totals']['jobs'], 'total' => $statement['totals']['due'],
                ]);
                self::fillJobsFromInvoice($id);
                return ['ok' => true, 'id' => $id, 'number' => self::number($invoice)];
            } catch (\PDOException $e) {
                if ((string) $e->getCode() !== '23000' || $attempt === 3) { // 23000: two people took the same number at once, so take the next one
                    throw $e;
                }
            }
        }
        return ['ok' => false, 'error' => 'The invoice could not be saved. Please try again.'];
    }

    /** @param array<string,mixed> $statement */
    private static function insert(string $type, array $statement, string $carrier, string $driver, string $broker, string $from, string $to, string $remarks, string $date): int
    {
        $t = $statement['totals'];
        $now = gmdate('Y-m-d H:i:s');
        // The driver's phone comes from the jobs, else from the driver's record; the licence is copied from the record (a snapshot, like the lines).
        $record = $driver === '' ? null : DriverService::findByName($driver);
        $phone = (string) $statement['driver_phone'] !== '' ? (string) $statement['driver_phone'] : (string) ($record['phone'] ?? '');
        $license = (string) ($record['license'] ?? '');
        $seq = (int) Database::fetchValue('SELECT COALESCE(MAX(seq), 0) + 1 FROM invoices WHERE type = ?', [$type]);
        $id = Database::insert(
            'INSERT INTO invoices (type, seq, invoice_date, carrier, driver, broker, company_info, driver_phone, driver_license, period_from, period_to, total_cf, subtotal, carrier_fee, labor, pads, paid_amount, total, remarks, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $type, $seq, $date, $carrier === '' ? null : $carrier, $driver === '' ? null : $driver, $broker === '' ? null : $broker,
                $broker === '' ? null : CompanyService::snapshot($broker),
                $phone === '' ? null : $phone, $license === '' ? null : $license, $from === '' ? null : $from, $to === '' ? null : $to,
                $t['cf'], $t['subtotal'], $t['fee'], $t['labor'], $t['pads'], $t['paid'], $t['due'], $remarks === '' ? null : $remarks, Auth::id(), $now, $now,
            ]
        );
        $order = 0;
        foreach ($statement['rows'] as $r) {
            Database::execute(
                'INSERT INTO invoice_lines (invoice_id, sort_order, job_id, job_number, status, customer, phone, from_location, to_location, broker, carrier, driver, cf, rate, fee, balance, remarks)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $id, ++$order, $r['id'], $r['job_number'], $r['status'], $r['customer'], $r['phone'] === '' ? null : $r['phone'], $r['from'], $r['to'],
                    $r['broker'] === '' ? null : $r['broker'], $r['carrier'] === '' ? null : $r['carrier'], $r['driver'] === '' ? null : $r['driver'],
                    $r['cf'], $r['rate'], $r['fee'], $r['balance'], $r['remarks'] === '' ? null : $r['remarks'],
                ]
            );
        }
        return $id;
    }

    /**
     * Change the date, remarks, Labor, Pads or Paid of an invoice that is not voided; the total is recomputed from the saved lines.
     *
     * @param array<string,mixed> $input
     * @return array{ok:bool,error?:string}
     */
    public static function update(int $id, array $input): array
    {
        $invoice = self::find($id);
        if ($invoice === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if (self::status($invoice) === 'void') {
            return ['ok' => false, 'error' => 'A voided invoice cannot be changed.'];
        }
        $money = [];
        foreach (['labor' => 'Labor cost', 'pads' => 'Pads', 'paid_amount' => 'Paid'] as $key => $label) {
            $m = CarrierStatement::parseMoney($input[$key] ?? '', $label);
            if ($m['error'] !== null) {
                return ['ok' => false, 'error' => $m['error']];
            }
            $money[$key] = $m['cents'];
        }
        $date = trim(is_string($input['invoice_date'] ?? null) ? $input['invoice_date'] : '');
        if ($date === '' || CarrierStatement::parseDate($date, 'Invoice date')['error'] !== null) {
            return ['ok' => false, 'error' => 'The invoice date is not a valid date.'];
        }
        $remarks = trim(is_string($input['remarks'] ?? null) ? $input['remarks'] : '');
        if (mb_strlen($remarks) > self::MAX_REMARKS) {
            return ['ok' => false, 'error' => 'The remarks can be at most ' . self::MAX_REMARKS . ' characters.'];
        }

        $cents = static fn (mixed $v): int => (int) round((float) $v * 100);
        $totalCents = $cents($invoice['subtotal']) - $cents($invoice['carrier_fee']) - $money['labor'] - $money['pads'] + $money['paid_amount'];
        $fmt = static fn (int $c): string => number_format($c / 100, 2, '.', '');
        $new = ['invoice_date' => $date, 'labor' => $fmt($money['labor']), 'pads' => $fmt($money['pads']), 'paid_amount' => $fmt($money['paid_amount']), 'total' => $fmt($totalCents), 'remarks' => $remarks];
        $old = [];
        $changed = [];
        foreach ($new as $key => $value) {
            $was = $invoice[$key] === null ? '' : (string) $invoice[$key];
            $same = in_array($key, ['labor', 'pads', 'paid_amount', 'total'], true) ? $cents($was) === $cents($value) : $was === $value;
            if (!$same) {
                $old[$key] = $was;
                $changed[$key] = $value;
            }
        }
        if ($changed === []) {
            return ['ok' => true];
        }
        Database::transaction(static function () use ($id, $new, $old, $changed, $invoice): void {
            Database::execute(
                'UPDATE invoices SET invoice_date = ?, labor = ?, pads = ?, paid_amount = ?, total = ?, remarks = ?, updated_at = ? WHERE id = ?',
                [$new['invoice_date'], $new['labor'], $new['pads'], $new['paid_amount'], $new['total'], $new['remarks'] === '' ? null : $new['remarks'], gmdate('Y-m-d H:i:s'), $id]
            );
            AuditService::record('invoice_updated', 'invoice', $id, ['number' => self::number($invoice)] + $old, $changed);
        });
        return ['ok' => true];
    }

    /**
     * Check a typed invoice (v1.24.0: Invoice / Driver and Invoice / Company pages) and work out its figures. Nothing the browser sends is
     * trusted for money: the fee of every line, the subtotal and the total are computed here.
     *
     *   line fee = CF x Rate;  subtotal = Bal. Due total;  total = subtotal - fee total - labor - pads + paid
     *
     * @param array<string,mixed> $input
     * @param array<int,int> $ownJobIds the jobs already on this invoice (only these job links may be kept)
     * @return array{errors:array<int,string>,data:array<string,mixed>}
     */
    public static function parseManual(string $type, array $input, array $ownJobIds = []): array
    {
        $errors = [];
        $text = static fn (mixed $v, int $max): string => is_string($v) ? mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v) ?? ''), 0, $max + 1) : '';
        $data = ['type' => $type, 'carrier' => '', 'driver' => '', 'broker' => ''];

        if ($type === 'DI') {
            $data['driver'] = $text($input['driver'] ?? '', 150);
            $data['carrier'] = $text($input['carrier'] ?? '', 150);
            // v1.44.0 (client): both are required on an Invoice / Carrier
            if ($data['carrier'] === '') {
                $errors[] = 'Enter the carrier of this invoice.';
            }
            if ($data['driver'] === '') {
                $errors[] = 'Enter the driver of this invoice.';
            }
            if (mb_strlen($data['driver']) > 150 || mb_strlen($data['carrier']) > 150) {
                $errors[] = 'The driver and the carrier can be at most 150 characters.';
            }
        } else {
            $data['broker'] = $text($input['company'] ?? '', 100);
            if ($data['broker'] === '') {
                $errors[] = 'Enter the company of this invoice.';
            } elseif (mb_strlen($data['broker']) > 100) {
                $errors[] = 'The company can be at most 100 characters.';
            }
        }

        $date = $text($input['invoice_date'] ?? '', 10);
        $data['date'] = $date === '' ? Clock::today() : $date;
        if (CarrierStatement::parseDate($data['date'], 'Invoice date')['error'] !== null) {
            $errors[] = 'The invoice date is not a valid date.';
        }
        $remarks = $text($input['remarks'] ?? '', self::MAX_REMARKS);
        if (mb_strlen($remarks) > self::MAX_REMARKS) {
            $errors[] = 'The remarks can be at most ' . self::MAX_REMARKS . ' characters.';
        }
        $data['remarks'] = $remarks;

        $head = [];
        foreach (['labor' => 'Labor cost', 'pads' => 'Pads', 'paid' => 'Paid'] as $key => $label) {
            $m = CarrierStatement::parseMoney($input[$key] ?? '', $label);
            if ($m['error'] !== null) {
                $errors[] = $m['error'];
            }
            $head[$key] = $m['cents'];
        }
        $data += ['labor' => $head['labor'], 'pads' => $head['pads'], 'paid' => $head['paid']];

        $lines = [];
        $seenJobs = [];
        $rows = is_array($input['lines'] ?? null) ? $input['lines'] : [];
        $n = 0;
        $partyMax = $type === 'DI' ? 100 : 150; // DI: the company of the line (100 in the table), CI: its driver
        foreach ($rows as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $f = [];
            foreach (['job_number' => 100, 'customer' => 150, 'phone' => 30, 'from' => 150, 'to' => 150, 'party' => $partyMax, 'remarks' => 1000] as $key => $max) {
                $f[$key] = $text($raw[$key] ?? '', $max);
            }
            $blank = implode('', $f) === '' && trim((string) ($raw['cf'] ?? '') . (string) ($raw['rate'] ?? '') . (string) ($raw['balance'] ?? '') . (string) ($raw['original'] ?? '')) === '';
            if ($blank) {
                continue; // an empty row is simply left out
            }
            $n++;
            $where = 'Line ' . $n . ': ';
            if ($f['job_number'] === '' && $f['customer'] === '') {
                $errors[] = $where . 'enter the job number or the customer.';
            }
            if ($f['job_number'] !== '') {
                // v1.44.0 (client): a job number is on an invoice only once
                $key = mb_strtolower($f['job_number']);
                if (isset($seenJobs[$key])) {
                    $errors[] = $where . 'job ' . $f['job_number'] . ' is already on line ' . $seenJobs[$key] . ' of this invoice. A job can be on an invoice only once.';
                } else {
                    $seenJobs[$key] = $n;
                }
            }
            foreach (['job_number' => 100, 'customer' => 150, 'phone' => 30, 'from' => 150, 'to' => 150, 'party' => $partyMax, 'remarks' => 1000] as $key => $max) {
                if (mb_strlen($f[$key]) > $max) {
                    $errors[] = $where . str_replace('_', ' ', $key) . ' can be at most ' . $max . ' characters.';
                }
            }
            if ($f['phone'] !== '' && preg_match('/^[0-9 ()+.\-\/xX#]+$/', $f['phone']) !== 1) {
                $errors[] = $where . 'the phone may only hold digits and ( ) + - . / # x.';
            }
            $money = [];
            foreach (['cf' => 'CF', 'balance' => 'Bal. Due'] as $key => $label) {
                $m = CarrierStatement::parseMoney($raw[$key] ?? '', $label);
                if ($m['error'] !== null) {
                    $errors[] = $where . $m['error'];
                }
                $money[$key] = $m;
            }
            $original = CarrierStatement::parseMoney($raw['original'] ?? '', 'Original');
            if ($original['error'] !== null) {
                $errors[] = $where . $original['error'];
            }
            $rate = self::parseRate($raw['rate'] ?? '', 'Rate');
            if ($rate['error'] !== null) {
                $errors[] = $where . $rate['error'];
            }
            $money['rate'] = ['cents' => $rate['tt'], 'value' => $rate['value']]; // "cents" of the rate = ten-thousandths
            $fee = self::feeCents($money['cf']['cents'], $rate['tt']);
            if (abs($fee) > self::MAX_FEE_CENTS) {
                $errors[] = $where . 'CF x Rate is too large.';
                $fee = 0;
            }
            $jobId = (int) ($raw['job_id'] ?? 0);
            $lines[] = $f + [
                'cf' => $money['cf']['cents'], 'rate' => $money['rate']['cents'], 'fee' => $fee, 'balance' => $money['balance']['cents'],
                'has_cf' => $money['cf']['value'] !== '', 'has_rate' => $money['rate']['value'] !== '', 'original' => $original['cents'], 'has_original' => $original['value'] !== '',
                'job_id' => in_array($jobId, $ownJobIds, true) ? $jobId : null,
            ];
        }
        if ($lines === []) {
            $errors[] = 'Add at least one job line.';
        }
        if (count($lines) > self::MAX_MANUAL_LINES) {
            $errors[] = 'An invoice can have at most ' . self::MAX_MANUAL_LINES . ' lines. Split it into two invoices.';
        }

        $data['lines'] = $lines;
        $data['cf_total'] = array_sum(array_column($lines, 'cf'));
        $data['subtotal'] = array_sum(array_column($lines, 'balance'));
        $data['fee_total'] = array_sum(array_column($lines, 'fee'));
        $data['total'] = $data['subtotal'] - $data['fee_total'] - $data['labor'] - $data['pads'] + $data['paid'];
        if (abs($data['total']) > 999999999999) {
            $errors[] = 'The total is too large.';
        }
        return ['errors' => array_values(array_unique($errors)), 'data' => $data];
    }

    /**
     * Save a typed invoice: a new one ($id null) or the lines and figures of an existing one that is not voided. The number of an
     * existing invoice and whether it was paid stay as they are.
     *
     * @param array<string,mixed> $input
     * @return array{ok:bool,error?:string,errors?:array<int,string>,id?:int,number?:string}
     */
    public static function saveManual(?int $id, string $type, array $input): array
    {
        $existing = null;
        if ($id !== null) {
            $existing = self::find($id);
            if ($existing === null) {
                return ['ok' => false, 'error' => 'not_found'];
            }
            if (self::status($existing) === 'void') {
                return ['ok' => false, 'error' => 'A voided invoice cannot be changed.'];
            }
            $type = (string) $existing['type'];
        } elseif (!isset(self::TYPES[$type])) {
            return ['ok' => false, 'error' => 'Choose a carrier invoice or a company invoice.'];
        }

        $own = $existing === null ? [] : array_values(array_filter(array_map(static fn (array $l): int => (int) ($l['job_id'] ?? 0), self::lines((int) $id))));
        if ($type === 'DI') {
            $input = self::fillFromJobs($input); // v1.59.0: what the browser did not fill is filled here (never the CF)
        }
        $parsed = self::parseManual($type, $input, $own);
        if ($parsed['errors'] !== []) {
            return ['ok' => false, 'errors' => $parsed['errors']];
        }
        $d = $parsed['data'];
        if ($type === 'DI' || self::onePerJob()) {
            // v1.50.0: a job on only one carrier invoice; v1.51.0 (one_invoice_per_job): on only one invoice of any kind.
            $any = self::onePerJob();
            $taken = [];
            foreach (array_values($d['lines']) as $i => $l) {
                $number = trim((string) ($l['job_number'] ?? ''));
                if ($number === '') {
                    continue;
                }
                $on = self::openInvoicesOf($number, $id, $any ? '' : 'DI');
                if ($on !== []) {
                    $taken[] = 'Line ' . ($i + 1) . ': job ' . $number . ' is already on ' . implode(', ', $on) . '. A job can be on only one ' . ($any ? 'invoice' : 'carrier invoice') . ': remove it from that invoice, or cancel (void) that invoice first.';
                }
            }
            if ($type === 'DI' && self::onePerJob()) {
                // v1.52.0 (client: "I cannot bill to different carrier same job"): a job that has a carrier goes only on an invoice of that carrier.
                // A job already on this invoice under an unchanged header carrier is kept: the carrier may have been renamed in the list
                // since (the jobs take the new name, the saved invoice keeps the old one), or the invoice predates this rule.
                $sameHeader = $existing !== null && mb_strtolower(trim((string) $existing['carrier'])) === mb_strtolower(trim((string) $d['carrier']));
                foreach (array_values($d['lines']) as $i => $l) {
                    $number = trim((string) ($l['job_number'] ?? ''));
                    $job = $number === '' ? null : Database::fetchOne('SELECT id, carrier_name FROM jobs WHERE LOWER(job_number) = ?', [mb_strtolower($number)]);
                    $jobCarrier = trim((string) ($job['carrier_name'] ?? ''));
                    if ($sameHeader && $job !== null && in_array((int) $job['id'], $own, true)) {
                        continue;
                    }
                    if ($existing !== null && $job !== null && in_array((int) $job['id'], $own, true)
                        && isset(self::filledByInvoice((int) $job['id'], self::number($existing))['carrier_name'])) {
                        continue; // v1.75.1: this invoice filled in that carrier, so correcting the invoice's carrier corrects the job's too
                    }
                    if ($jobCarrier !== '' && mb_strtolower($jobCarrier) !== mb_strtolower(trim((string) $d['carrier']))) {
                        $taken[] = 'Line ' . ($i + 1) . ': job ' . $number . ' belongs to carrier ' . $jobCarrier . ', not ' . $d['carrier'] . '. A job can be billed only to its own carrier.';
                    }
                }
            }
            if ($taken !== []) {
                return ['ok' => false, 'errors' => $taken];
            }
        }

        if ($existing === null) {
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                try {
                    $newId = (int) Database::transaction(static fn (): int => self::insertManual($d, null));
                    $invoice = self::find($newId) ?? [];
                    AuditService::record('invoice_created', 'invoice', $newId, null, [
                        'number' => self::number($invoice), 'typed' => 'yes', 'driver' => $d['driver'], 'carrier' => $d['carrier'], 'company' => $d['broker'],
                        'jobs' => (string) count($d['lines']), 'total' => self::money($d['total']),
                    ]);
                    self::fillJobsFromInvoice($newId);
                    return ['ok' => true, 'id' => $newId, 'number' => self::number($invoice)];
                } catch (\PDOException $e) {
                    if ((string) $e->getCode() !== '23000' || $attempt === 3) {
                        throw $e;
                    }
                }
            }
            return ['ok' => false, 'error' => 'The invoice could not be saved. Please try again.'];
        }

        $before = ['lines' => (string) count(self::lines((int) $id)), 'total' => (string) $existing['total'], 'date' => (string) $existing['invoice_date']];
        Database::transaction(static function () use ($d, $existing): void {
            self::insertManual($d, $existing);
        });
        AuditService::record('invoice_updated', 'invoice', (int) $id, ['number' => self::number($existing)] + $before, [
            'lines' => (string) count($d['lines']), 'total' => self::money($d['total']), 'date' => $d['date'],
        ]);
        self::fillJobsFromInvoice((int) $id);
        return ['ok' => true, 'id' => (int) $id, 'number' => self::number($existing)];
    }

    /**
     * v1.74.0 (client: "I made an invoice with the carrier and the driver; Move to Stage asks for them again. Can it be automatic?"):
     * saving a carrier invoice (DI) fills in the Carrier, the Driver and the driver phone of each job on it, but only where the job
     * has none yet. A carrier, driver or phone already on a job is never changed. The Move to Stage / In Transit dialog then opens
     * with them filled in. Voided invoices and deleted jobs are left alone. Each job that changes gets a job_updated audit entry.
     * v1.75.1: a value this invoice filled in itself (and nobody has changed since) follows the invoice when its carrier, driver or
     * phone is corrected; anything typed on the job stays.
     *
     * @return int how many jobs were filled in
     */
    /** @param array<int,array{job:string,invoice:string,set:array<string,string>}> $report filled in with what was (or would be) set */
    public static function fillJobsFromInvoice(int $invoiceId, bool $dryRun = false, array &$report = []): int
    {
        $invoice = self::find($invoiceId);
        if ($invoice === null || $invoice['type'] !== 'DI' || $invoice['voided_at'] !== null) {
            return 0;
        }
        $carrier = trim((string) ($invoice['carrier'] ?? ''));
        $driver = trim((string) ($invoice['driver'] ?? ''));
        $phone = trim((string) ($invoice['driver_phone'] ?? ''));
        if ($carrier === '' && $driver === '') {
            return 0;
        }
        $jobs = Database::fetchAll(
            'SELECT DISTINCT j.id, j.job_number, j.carrier_name, j.driver_name, j.driver_phone FROM invoice_lines il JOIN jobs j ON j.id = il.job_id
             WHERE il.invoice_id = ? AND j.deleted_at IS NULL',
            [$invoiceId]
        );
        $number = self::number($invoice);
        $filled = 0;
        foreach ($jobs as $job) {
            $ours = self::filledByInvoice((int) $job['id'], $number);
            // a field may be set when it is empty, or when this invoice filled it in before and it still holds that value
            $open = static fn (string $f): bool => trim((string) ($job[$f] ?? '')) === '' || isset($ours[$f]);
            $set = [];
            if ($carrier !== '' && $open('carrier_name') && (string) ($job['carrier_name'] ?? '') !== $carrier) {
                $set['carrier_name'] = $carrier;
            }
            if ($driver !== '' && $open('driver_name') && (string) ($job['driver_name'] ?? '') !== $driver) {
                $set['driver_name'] = $driver;
            }
            $jobDriver = $set['driver_name'] ?? (string) ($job['driver_name'] ?? '');
            if ($phone !== '' && $open('driver_phone') && (string) ($job['driver_phone'] ?? '') !== $phone && mb_strtolower(trim($jobDriver)) === mb_strtolower($driver)) {
                $set['driver_phone'] = $phone;
            }
            if ($set === []) {
                continue;
            }
            $report[] = ['job' => (string) $job['job_number'], 'invoice' => $number, 'set' => $set];
            if ($dryRun) {
                $filled++;
                continue;
            }
            $cols = implode(', ', array_map(static fn (string $c): string => $c . ' = ?', array_keys($set)));
            // updated_at moves on, so an edit form someone opened earlier is refused instead of emptying these again
            Database::execute('UPDATE jobs SET ' . $cols . ', updated_at = ? WHERE id = ?', [...array_values($set), gmdate('Y-m-d H:i:s'), (int) $job['id']]);
            if (isset($set['carrier_name'])) {
                CarrierService::relinkJobs((int) $job['id']);
            }
            if (isset($set['driver_name'])) {
                DriverService::relinkJobs((int) $job['id']);
            }
            $was = [];
            foreach (array_keys($set) as $f) {
                $was[$f] = ($job[$f] ?? null) === '' ? null : ($job[$f] ?? null);
            }
            AuditService::record('job_updated', 'job', (int) $job['id'], $was, $set + ['from_invoice' => $number]);
            $filled++;
        }
        return $filled;
    }

    /**
     * The carrier / driver / driver phone fields of a job that invoice $number filled in and that still hold that value.
     *
     * @return array<string,true>
     */
    private static function filledByInvoice(int $jobId, string $number): array
    {
        $job = Database::fetchOne('SELECT carrier_name, driver_name, driver_phone FROM jobs WHERE id = ?', [$jobId]);
        if ($job === null) {
            return [];
        }
        $rows = Database::fetchAll(
            "SELECT new_values FROM audit_logs WHERE action = 'job_updated' AND entity = 'job' AND entity_id = ? AND new_values LIKE ? ORDER BY id DESC",
            [$jobId, '%"from_invoice":' . json_encode($number) . '%']
        );
        $out = [];
        foreach ($rows as $row) {
            $values = json_decode((string) $row['new_values'], true);
            if (!is_array($values) || ($values['from_invoice'] ?? null) !== $number) {
                continue;
            }
            foreach (['carrier_name', 'driver_name', 'driver_phone'] as $f) {
                if (!isset($out[$f]) && isset($values[$f]) && trim((string) ($job[$f] ?? '')) !== ''
                    && mb_strtolower(trim((string) $job[$f])) === mb_strtolower(trim((string) $values[$f]))) {
                    $out[$f] = true;
                }
            }
        }
        return $out;
    }

    /**
     * A rate typed on an invoice line: up to 5 digits and 4 decimals (3.125, 2.5, 3.1250), empty = none.
     *
     * @return array{tt:int,value:string,error:?string} tt = the rate in ten-thousandths
     */
    public static function parseRate(mixed $input, string $label = 'Rate'): array
    {
        $text = is_string($input) ? trim($input) : '';
        if ($text === '') {
            return ['tt' => 0, 'value' => '', 'error' => null];
        }
        if (preg_match('/^(-?)(\d{1,5})(?:\.(\d{1,4}))?$/', $text, $m) !== 1) {
            return ['tt' => 0, 'value' => $text, 'error' => $label . ' must be an amount like 2.5 or 3.125 (up to 5 digits and at most 4 decimals).'];
        }
        $tt = ((int) $m[2]) * 10000 + (int) str_pad($m[3] ?? '', 4, '0');
        return ['tt' => $m[1] === '-' ? -$tt : $tt, 'value' => $text, 'error' => null];
    }

    /** CF (in cents) times a rate (in ten-thousandths) = the fee in cents, rounded half away from zero, in whole numbers. */
    public static function feeCents(int $cfCents, int $rateTt): int
    {
        $p = $cfCents * $rateTt;
        return intdiv($p + ($p >= 0 ? 5000 : -5000), 10000);
    }

    /** A stored rate as text: 3.1250 -> 3.125, 2.5000 -> 2.50, never fewer than 2 decimals. */
    public static function rateText(mixed $rate): string
    {
        if ($rate === null || $rate === '') {
            return '';
        }
        $text = number_format((float) $rate, 4, '.', '');
        $text = rtrim($text, '0');
        if (preg_match('/\.(\d*)$/', $text, $m) === 1 && strlen($m[1]) < 2) {
            $text .= str_repeat('0', 2 - strlen($m[1]));
        }
        return $text;
    }

    /** $3.125 (or -$3.125). */
    public static function rateMoney(mixed $rate): string
    {
        $t = self::rateText($rate);
        if ($t === '') {
            return '';
        }
        return str_starts_with($t, '-') ? '-$' . substr($t, 1) : '$' . $t;
    }

    private static function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * Insert a typed invoice, or (when $existing is given) rewrite its header and lines. The phone and licence of the driver and the
     * company details are kept as saved when the driver / company is the same, else taken again from the records.
     *
     * @param array<string,mixed> $d
     * @param array<string,mixed>|null $existing
     */
    private static function insertManual(array $d, ?array $existing): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $type = (string) $d['type'];
        $same = static fn (mixed $a, mixed $b): bool => mb_strtolower(trim((string) $a)) === mb_strtolower(trim((string) $b));
        $phone = $license = '';
        if ($d['driver'] !== '') {
            if ($existing !== null && $same($existing['driver'], $d['driver'])) {
                $phone = (string) ($existing['driver_phone'] ?? '');
                $license = (string) ($existing['driver_license'] ?? '');
            } else {
                $record = DriverService::findByName((string) $d['driver']);
                $phone = (string) ($record['phone'] ?? '');
                $license = (string) ($record['license'] ?? '');
            }
        }
        $info = null;
        if ($d['broker'] !== '') {
            $info = $existing !== null && $same($existing['broker'], $d['broker']) ? ($existing['company_info'] ?? null) : CompanyService::snapshot((string) $d['broker']);
        }
        $null = static fn (string $v): ?string => $v === '' ? null : $v;
        $c = static fn (int $cents): string => number_format($cents / 100, 2, '.', '');
        $r4 = static fn (int $tt): string => number_format($tt / 10000, 4, '.', '');

        if ($existing === null) {
            $seq = (int) Database::fetchValue('SELECT COALESCE(MAX(seq), 0) + 1 FROM invoices WHERE type = ?', [$type]);
            $id = Database::insert(
                'INSERT INTO invoices (type, seq, invoice_date, carrier, driver, broker, company_info, driver_phone, driver_license, period_from, period_to, total_cf, subtotal, carrier_fee, labor, pads, paid_amount, total, remarks, created_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $type, $seq, $d['date'], $null((string) $d['carrier']), $null((string) $d['driver']), $null((string) $d['broker']), $info,
                    $null($phone), $null($license), $c($d['cf_total']), $c($d['subtotal']), $c($d['fee_total']), $c($d['labor']), $c($d['pads']), $c($d['paid']),
                    $c($d['total']), $null((string) $d['remarks']), Auth::id(), $now, $now,
                ]
            );
        } else {
            $id = (int) $existing['id'];
            Database::execute(
                'UPDATE invoices SET invoice_date = ?, carrier = ?, driver = ?, broker = ?, company_info = ?, driver_phone = ?, driver_license = ?, total_cf = ?, subtotal = ?, carrier_fee = ?, labor = ?, pads = ?, paid_amount = ?, total = ?, remarks = ?, updated_at = ? WHERE id = ?',
                [
                    $d['date'], $null((string) $d['carrier']), $null((string) $d['driver']), $null((string) $d['broker']), $info, $null($phone), $null($license),
                    $c($d['cf_total']), $c($d['subtotal']), $c($d['fee_total']), $c($d['labor']), $c($d['pads']), $c($d['paid']), $c($d['total']), $null((string) $d['remarks']), $now, $id,
                ]
            );
            Database::execute('DELETE FROM invoice_lines WHERE invoice_id = ?', [$id]);
        }

        $order = 0;
        foreach ($d['lines'] as $l) {
            $isDriver = $type === 'DI';
            Database::execute(
                'INSERT INTO invoice_lines (invoice_id, sort_order, job_id, job_number, status, customer, phone, from_location, to_location, broker, carrier, driver, cf, rate, fee, balance, original, remarks)
                 VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $id, ++$order, $l['job_id'], $l['job_number'], $l['customer'], $null($l['phone']), $l['from'], $l['to'],
                    $isDriver ? $null($l['party']) : $null((string) $d['broker']),
                    $isDriver ? $null((string) $d['carrier']) : null,
                    $isDriver ? $null((string) $d['driver']) : $null($l['party']),
                    $l['has_cf'] ? $c($l['cf']) : null, $l['has_rate'] ? $r4($l['rate']) : null, ($l['has_cf'] && $l['has_rate']) ? $c($l['fee']) : null,
                    $c($l['balance']), $l['has_original'] ? $c($l['original']) : null, $null($l['remarks']),
                ]
            );
        }
        self::relinkLines($id); // each typed line points at its job when its job number is one
        return $id;
    }

    /**
     * v1.64.1 (final check after the trip fix): an invoice line keeps a copy of its job's number, and saving an invoice links each line by
     * that number again. So when a job is renamed, the lines linked to it (on invoices that are not voided) take the new number;
     * otherwise the next save of the invoice would cut the line off its job. Voided invoices stay exactly as they were.
     */
    public static function followJobNumber(int $jobId): int
    {
        $number = Database::fetchValue('SELECT job_number FROM jobs WHERE id = ?', [$jobId]);
        if ($number === null || $number === false) {
            return 0;
        }
        return Database::execute(
            'UPDATE invoice_lines SET job_number = ? WHERE job_id = ? AND job_number <> ? AND invoice_id IN (SELECT id FROM invoices WHERE voided_at IS NULL)',
            [(string) $number, $jobId, (string) $number]
        );
    }

    /**
     * Link invoice lines to their job by the job number (v1.42.0; letter case and outer spaces ignored). With an invoice id: every line of
     * that invoice follows its job number (empty when the number is not a job). Without: only lines with no link yet are filled, e.g. after
     * a job is added or imported whose number was already typed on an invoice. An existing link is never broken here.
     *
     * @return int lines changed
     */
    public static function relinkLines(?int $invoiceId = null): int
    {
        $match = '(SELECT j.id FROM jobs j WHERE LOWER(j.job_number) = LOWER(TRIM(invoice_lines.job_number)))';
        if ($invoiceId !== null) {
            return Database::execute("UPDATE invoice_lines SET job_id = {$match} WHERE invoice_id = ?", [$invoiceId]);
        }
        // v1.84.0 (client: "I already assigned carrier and driver, it does not assign automatically"): a carrier invoice typed BEFORE its
        // job existed fills in that job's carrier / driver as soon as the job is added, imported or renamed to that number, exactly as
        // saving the invoice does for jobs that already exist (only empty fields; nothing is overwritten).
        $waiting = "invoice_lines.job_id IS NULL AND invoice_lines.job_number <> '' AND LOWER(TRIM(invoice_lines.job_number)) IN (SELECT LOWER(job_number) FROM jobs)";
        $carrierInvoices = array_map('intval', array_column(Database::fetchAll(
            "SELECT DISTINCT i.id FROM invoice_lines JOIN invoices i ON i.id = invoice_lines.invoice_id WHERE i.type = 'DI' AND i.voided_at IS NULL AND {$waiting}"
        ), 'id'));
        $changed = Database::execute("UPDATE invoice_lines SET job_id = {$match} WHERE {$waiting}");
        foreach ($carrierInvoices as $carrierInvoice) {
            self::fillJobsFromInvoice($carrierInvoice);
        }
        return $changed;
    }

    /**
     * v1.84.0: fill in the empty carrier / driver / driver phone of every job on an open (not voided) carrier invoice, from that invoice.
     * The same rule as saving an invoice: only empty fields are filled, nothing is overwritten, each fill is in the job's history.
     * Catches up jobs linked before v1.84.0 (invoice typed first, job added later). With $dryRun nothing is written.
     *
     * @return array<int,array{job:string,invoice:string,set:array<string,string>}> what was (or would be) filled in
     */
    public static function fillAllCarrierInvoices(bool $dryRun = false): array
    {
        $done = [];
        foreach (Database::fetchAll("SELECT id FROM invoices WHERE type = 'DI' AND voided_at IS NULL ORDER BY id ASC") as $row) {
            self::fillJobsFromInvoice((int) $row['id'], $dryRun, $done);
        }
        return $done;
    }

    /**
     * The carrier invoices (DI, not voided) that already hold a job number, by its link or by the typed number (letter case and outer
     * spaces ignored), leaving out one invoice (the one being edited). @return array<int,string> like ['DI-3']
     */
    public static function openCarrierInvoicesOf(string $number, ?int $exceptInvoiceId = null): array
    {
        return self::openInvoicesOf($number, $exceptInvoiceId, 'DI');
    }

    /**
     * v1.53.0 (client: "the balance due on the invoice never changes"): the Bal. Due of an invoice line follows its job. For every open
     * invoice (not voided, not paid) with a line linked to the job (or to any job when $jobId is null), the line takes the job's balance and
     * the invoice's subtotal and total are worked out again (total = subtotal - CF Pay - labor - pads + paid). Paid and voided invoices are
     * records and are never changed. Returns the number of invoices changed.
     */
    public static function syncJobBalances(?int $jobId = null): int
    {
        $where = 'il.job_id IS NOT NULL AND iv.voided_at IS NULL AND iv.paid_on IS NULL AND j.balance IS NOT NULL';
        $params = [];
        if ($jobId !== null) {
            $where .= ' AND il.job_id = ?';
            $params[] = $jobId;
        }
        $rows = Database::fetchAll(
            "SELECT il.id, il.invoice_id, il.balance AS line_balance, j.balance AS job_balance FROM invoice_lines il
             JOIN invoices iv ON iv.id = il.invoice_id JOIN jobs j ON j.id = il.job_id WHERE {$where}",
            $params
        );
        $cents = static fn (mixed $v): int => (int) round((float) $v * 100);
        $fmt = static fn (int $c): string => number_format($c / 100, 2, '.', '');
        $touched = [];
        foreach ($rows as $r) {
            if ($r['line_balance'] === null || $cents($r['line_balance']) !== $cents($r['job_balance'])) {
                Database::execute('UPDATE invoice_lines SET balance = ? WHERE id = ?', [$fmt($cents($r['job_balance'])), (int) $r['id']]);
                $touched[(int) $r['invoice_id']] = true;
            }
        }
        foreach (array_keys($touched) as $invoiceId) {
            $invoice = self::find($invoiceId);
            if ($invoice === null) {
                continue;
            }
            $sub = 0;
            foreach (self::lines($invoiceId) as $l) {
                $sub += $cents($l['balance'] ?? 0);
            }
            $total = $sub - $cents($invoice['carrier_fee']) - $cents($invoice['labor']) - $cents($invoice['pads']) + $cents($invoice['paid_amount']);
            Database::execute('UPDATE invoices SET subtotal = ?, total = ?, updated_at = ? WHERE id = ?', [$fmt($sub), $fmt($total), gmdate('Y-m-d H:i:s'), $invoiceId]);
            AuditService::record('invoice_updated', 'invoice', $invoiceId, ['subtotal' => (string) $invoice['subtotal'], 'total' => (string) $invoice['total']], ['subtotal' => $fmt($sub), 'total' => $fmt($total), 'reason' => 'a job balance changed']);
        }
        return count($touched);
    }

    /**
     * v1.58.0 (client: "also add existing invoices" on the job page): the carrier invoices a job can be added to: not voided, not paid,
     * of the job's carrier when it has one (letter case ignored), newest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function addableFor(string $carrier, int $limit = 100): array
    {
        $carrier = mb_strtolower(trim($carrier));
        $sql = "SELECT id, type, seq, carrier, driver, invoice_date, total FROM invoices WHERE type = 'DI' AND voided_at IS NULL AND paid_on IS NULL";
        $params = [];
        if ($carrier !== '') {
            $sql .= ' AND LOWER(TRIM(carrier)) = ?';
            $params[] = $carrier;
        }
        return Database::fetchAll($sql . ' ORDER BY id DESC LIMIT ' . max(1, $limit), $params);
    }

    /** Whether a job may be on only one invoice of any kind (v1.51.0, app.one_invoice_per_job). */
    public static function onePerJob(): bool
    {
        return (bool) \App\Core\Config::get('app.one_invoice_per_job', true);
    }

    /** The invoices not voided that hold a job number (linked or typed, case ignored), of one type or ('' ) of any. @return array<int,string> */
    public static function openInvoicesOf(string $number, ?int $exceptInvoiceId = null, string $type = ''): array
    {
        $key = mb_strtolower(trim($number));
        if ($key === '') {
            return [];
        }
        $jobId = (int) (Database::fetchValue('SELECT id FROM jobs WHERE LOWER(job_number) = ?', [$key]) ?? 0);
        $params = [$key, $jobId];
        $sql = "SELECT DISTINCT iv.id, iv.type, iv.seq FROM invoices iv JOIN invoice_lines il ON il.invoice_id = iv.id
                WHERE iv.voided_at IS NULL AND (LOWER(TRIM(il.job_number)) = ? OR (il.job_id IS NOT NULL AND il.job_id = ?))";
        if ($type !== '') {
            $sql .= ' AND iv.type = ?';
            $params[] = $type;
        }
        if ($exceptInvoiceId !== null) {
            $sql .= ' AND iv.id <> ?';
            $params[] = $exceptInvoiceId;
        }
        return array_map(static fn (array $r): string => self::number($r), Database::fetchAll($sql . ' ORDER BY iv.id', $params));
    }

    /**
     * What a typed invoice line takes from a job (v1.44.0): typing the Job # fills the rest of the line; only CF and Rate are typed (they are
     * filled too when the job has them). Everything stays editable. Null when no job has this number (letter case and outer spaces ignored).
     *
     * @return array<string,mixed>|null
     */
    /**
     * v1.59.0 (client: "when I add a line it doesn't copy the information; I want it copied automatically, except the CF"): on saving a
     * carrier invoice, a line whose Job # is a job takes the company, customer, phone, from, to, Bal. Due and Rate from that job for every
     * box left empty (a Bal. Due of 0 counts as empty, v1.61.0). What was typed is kept; the CF is never filled. So the line is complete even when the page could not fill it.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function fillFromJobs(array $input): array
    {
        if (!isset($input['lines']) || !is_array($input['lines'])) {
            return $input;
        }
        $map = ['party' => 'company', 'customer' => 'customer', 'phone' => 'phone', 'from' => 'from', 'to' => 'to', 'balance' => 'balance', 'rate' => 'rate'];
        foreach ($input['lines'] as $k => $line) {
            if (!is_array($line) || !is_string($line['job_number'] ?? null) || trim($line['job_number']) === '') {
                continue;
            }
            $found = self::jobForLine($line['job_number']);
            if ($found === null) {
                continue;
            }
            foreach ($map as $box => $from) {
                $typed = trim((string) ($line[$box] ?? ''));
                // v1.61.0 (client: "balance due is not coming automatically"): a Bal. Due of 0 counts as empty, so a line saved
                // as 0.00 while the page could not fill it takes the job's balance (a job that owes nothing stays 0.00).
                $empty = $typed === '' || ($box === 'balance' && is_numeric(str_replace(',', '', $typed)) && (float) str_replace(',', '', $typed) == 0.0);
                if ($empty && (string) ($found[$from] ?? '') !== '') {
                    $line[$box] = (string) $found[$from];
                }
            }
            $input['lines'][$k] = $line;
        }
        return $input;
    }

    public static function jobForLine(string $number, ?int $exceptInvoiceId = null): ?array
    {
        $number = trim($number);
        if ($number === '' || mb_strlen($number) > 100) {
            return null;
        }
        $job = Database::fetchOne('SELECT * FROM jobs WHERE LOWER(job_number) = ?', [mb_strtolower($number)]);
        if ($job === null) {
            return null;
        }
        $money = static fn (mixed $v): string => $v === null || $v === '' ? '' : number_format((float) $v, 2, '.', '');
        $rate = $job['carrier_rate'] === null || $job['carrier_rate'] === '' ? '' : self::rateText($job['carrier_rate']);
        return [
            'job_id' => (int) $job['id'],
            'job_number' => (string) $job['job_number'],
            'deleted' => $job['deleted_at'] !== null,
            'company' => (string) ($job['broker'] ?? ''),
            'customer' => trim((string) $job['customer_first_name'] . ' ' . (string) $job['customer_last_name']),
            'phone' => (string) ($job['customer_phone'] ?? ''),
            'from' => (string) $job['from_location'],
            'to' => (string) $job['to_location'],
            'cf' => $money($job['cf'] ?? null),
            'rate' => $rate,
            'balance' => $money($job['balance'] ?? null),
            'carrier' => (string) ($job['carrier_name'] ?? ''),
            'driver' => (string) ($job['driver_name'] ?? ''),
            'invoices' => self::openInvoicesOf((string) $job['job_number'], $exceptInvoiceId, self::onePerJob() ? '' : 'DI'),
        ];
    }

    /** @return array{ok:bool,error?:string} */
    public static function markPaid(int $id, string $date): array
    {
        $invoice = self::find($id);
        if ($invoice === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if (self::status($invoice) === 'void') {
            return ['ok' => false, 'error' => 'A voided invoice cannot be marked paid.'];
        }
        $date = trim($date) === '' ? Clock::today() : trim($date);
        if (CarrierStatement::parseDate($date, 'Paid date')['error'] !== null) {
            return ['ok' => false, 'error' => 'The paid date is not a valid date.'];
        }
        if ($date > Clock::today()) {
            return ['ok' => false, 'error' => 'The paid date cannot be in the future.'];
        }
        Database::transaction(static function () use ($id, $date, $invoice): void {
            Database::execute('UPDATE invoices SET paid_on = ?, updated_at = ? WHERE id = ?', [$date, gmdate('Y-m-d H:i:s'), $id]);
            AuditService::record('invoice_paid', 'invoice', $id, ['paid_on' => (string) ($invoice['paid_on'] ?? '')], ['number' => self::number($invoice), 'paid_on' => $date]);
        });
        return ['ok' => true];
    }

    /** @return array{ok:bool,error?:string} */
    public static function markOpen(int $id): array
    {
        $invoice = self::find($id);
        if ($invoice === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if (self::status($invoice) === 'void') {
            return ['ok' => false, 'error' => 'A voided invoice cannot be reopened.'];
        }
        if ($invoice['paid_on'] === null) {
            return ['ok' => true];
        }
        Database::transaction(static function () use ($id, $invoice): void {
            Database::execute('UPDATE invoices SET paid_on = NULL, updated_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $id]);
            AuditService::record('invoice_reopened', 'invoice', $id, ['number' => self::number($invoice), 'paid_on' => (string) $invoice['paid_on']], ['paid_on' => '']);
        });
        return ['ok' => true];
    }

    /**
     * Cancel an invoice made by mistake: it stays on file (the number is never reused) and its jobs can be invoiced again.
     * A paid invoice has to be marked unpaid first.
     *
     * @return array{ok:bool,error?:string}
     */
    public static function void(int $id, string $reason): array
    {
        $invoice = self::find($id);
        if ($invoice === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if (self::status($invoice) === 'void') {
            return ['ok' => false, 'error' => 'This invoice is already voided.'];
        }
        if (self::status($invoice) === 'paid') {
            return ['ok' => false, 'error' => 'A paid invoice cannot be voided. Mark it unpaid first.'];
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            return ['ok' => false, 'error' => 'Give a reason for voiding the invoice (up to 255 characters).'];
        }
        Database::transaction(static function () use ($id, $reason, $invoice): void {
            Database::execute('UPDATE invoices SET voided_at = ?, void_reason = ?, updated_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $reason, gmdate('Y-m-d H:i:s'), $id]);
            AuditService::record('invoice_voided', 'invoice', $id, ['number' => self::number($invoice)], ['reason' => $reason]);
        });
        return ['ok' => true];
    }

    /** The company invoices made from a driver invoice. @return array<int,array<string,mixed>> */
    public static function children(int $id): array
    {
        return Database::fetchAll('SELECT * FROM invoices WHERE source_invoice_id = ? ORDER BY id ASC', [$id]);
    }

    /**
     * Make one company invoice (CI) per company (the job's broker) from the lines of a driver invoice (DI), copying the saved lines (the jobs
     * are not read again). Remarks and dates are copied; Labor, Pads and Paid start at 0 on each company invoice (copying them to every one
     * would count the same cost several times) and can be changed afterwards. Lines with no company are left out. It is refused while
     * company invoices made from this driver invoice are still open, so it cannot be done twice by accident (void them first to redo it).
     *
     * @return array{ok:bool,error?:string,numbers?:array<int,string>,skipped?:int}
     */
    public static function generateCompanyInvoices(int $id): array
    {
        $di = self::find($id);
        if ($di === null) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if ($di['type'] !== 'DI') {
            return ['ok' => false, 'error' => 'Company invoices are made from a carrier invoice.'];
        }
        if (self::onePerJob()) {
            return ['ok' => false, 'error' => 'A job can be on only one invoice, so company invoices are no longer made from a carrier invoice (its jobs are already on it).'];
        }
        if (self::status($di) === 'void') {
            return ['ok' => false, 'error' => 'A voided invoice cannot be split into company invoices.'];
        }
        $made = array_values(array_filter(self::children($id), static fn (array $c): bool => self::status($c) !== 'void'));
        if ($made !== []) {
            return ['ok' => false, 'error' => 'Company invoices were already made from ' . self::number($di) . ': ' . implode(', ', array_map([self::class, 'number'], $made)) . '. Void them first to make them again.'];
        }

        $groups = [];
        $names = [];
        $skipped = 0;
        foreach (self::lines($id) as $line) {
            $company = trim((string) ($line['broker'] ?? ''));
            if ($company === '') {
                $skipped++;
                continue;
            }
            $key = mb_strtolower($company);
            $names[$key] ??= $company;
            $groups[$key][] = $line;
        }
        if ($groups === []) {
            return ['ok' => false, 'error' => 'None of the jobs on this invoice has a company (broker), so there is nothing to split.'];
        }

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $created = Database::transaction(static fn (): array => self::insertCompanyInvoices($di, $groups, $names));
                $numbers = [];
                foreach ($created as $invoiceId) {
                    $invoice = self::find($invoiceId) ?? [];
                    $numbers[] = self::number($invoice);
                    AuditService::record('invoice_created', 'invoice', $invoiceId, null, [
                        'number' => self::number($invoice), 'company' => (string) $invoice['broker'], 'from' => self::number($di), 'total' => (string) $invoice['total'],
                    ]);
                }
                return ['ok' => true, 'numbers' => $numbers, 'skipped' => $skipped];
            } catch (\PDOException $e) {
                if ((string) $e->getCode() !== '23000' || $attempt === 3) {
                    throw $e;
                }
            }
        }
        return ['ok' => false, 'error' => 'The company invoices could not be saved. Please try again.'];
    }

    /**
     * @param array<string,mixed> $di
     * @param array<string,array<int,array<string,mixed>>> $groups
     * @param array<string,string> $names
     * @return array<int,int> the new invoice ids
     */
    private static function insertCompanyInvoices(array $di, array $groups, array $names): array
    {
        $cents = static fn (mixed $v): int => $v === null || $v === '' ? 0 : (int) round((float) $v * 100);
        $fmt = static fn (int $c): string => number_format($c / 100, 2, '.', '');
        $now = gmdate('Y-m-d H:i:s');
        $ids = [];
        foreach ($groups as $key => $lines) {
            $sub = 0;
            $fee = 0;
            $cf = 0;
            foreach ($lines as $l) {
                $sub += $cents($l['balance']);
                $fee += $cents($l['fee']);
                $cf += $cents($l['cf']);
            }
            $seq = (int) Database::fetchValue("SELECT COALESCE(MAX(seq), 0) + 1 FROM invoices WHERE type = 'CI'");
            $id = Database::insert(
                'INSERT INTO invoices (type, seq, invoice_date, carrier, driver, broker, company_info, driver_phone, driver_license, period_from, period_to, total_cf, subtotal, carrier_fee, labor, pads, paid_amount, total, remarks, source_invoice_id, created_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, ?, ?, ?, ?, ?, ?)',
                [
                    'CI', $seq, $di['invoice_date'], $di['carrier'], $di['driver'], $names[$key], CompanyService::snapshot($names[$key]), $di['driver_phone'], $di['driver_license'], $di['period_from'], $di['period_to'],
                    $fmt($cf), $fmt($sub), $fmt($fee), $fmt($sub - $fee), $di['remarks'], $di['id'], Auth::id(), $now, $now,
                ]
            );
            $order = 0;
            foreach ($lines as $l) {
                Database::execute(
                    'INSERT INTO invoice_lines (invoice_id, sort_order, job_id, job_number, status, customer, phone, from_location, to_location, broker, carrier, driver, cf, rate, fee, balance, original, remarks)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, ++$order, $l['job_id'], $l['job_number'], $l['status'], $l['customer'], $l['phone'], $l['from_location'], $l['to_location'], $l['broker'], $l['carrier'], $l['driver'], $l['cf'], $l['rate'], $l['fee'], $l['balance'], $l['original'] ?? null, $l['remarks']]
                );
            }
            $ids[] = $id;
        }
        AuditService::record('invoice_companies_made', 'invoice', (int) $di['id'], null, ['number' => self::number($di), 'company_invoices' => count($ids)]);
        return $ids;
    }

    /**
     * The invoice list: a page of invoices and the totals of what matches.
     *
     * @param array{q?:string,status?:string,type?:string,from?:string,to?:string} $filters
     * @return array{rows:array<int,array<string,mixed>>,total:int,sum:string,open_sum:string}
     */
    public static function search(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::where($filters);
        $total = (int) Database::fetchValue("SELECT COUNT(*) FROM invoices i WHERE {$where}", $params);
        $rows = Database::fetchAll(
            "SELECT i.*, (SELECT COUNT(*) FROM invoice_lines il WHERE il.invoice_id = i.id) AS line_count FROM invoices i WHERE {$where} ORDER BY i.id DESC LIMIT {$limit} OFFSET {$offset}",
            $params
        );
        $sum = (string) Database::fetchValue("SELECT COALESCE(SUM(i.total), 0) FROM invoices i WHERE {$where} AND i.voided_at IS NULL", $params);
        $open = (string) Database::fetchValue("SELECT COALESCE(SUM(i.total), 0) FROM invoices i WHERE {$where} AND i.voided_at IS NULL AND i.paid_on IS NULL", $params);
        $types = [];
        foreach (Database::fetchAll("SELECT i.type, COUNT(*) AS n, COALESCE(SUM(i.total), 0) AS sum, COALESCE(SUM(CASE WHEN i.paid_on IS NULL THEN i.total ELSE 0 END), 0) AS open_sum FROM invoices i WHERE {$where} AND i.voided_at IS NULL GROUP BY i.type", $params) as $r) {
            $types[(string) $r['type']] = ['count' => (int) $r['n'], 'sum' => number_format((float) $r['sum'], 2, '.', ''), 'open_sum' => number_format((float) $r['open_sum'], 2, '.', '')];
        }
        return ['rows' => $rows, 'total' => $total, 'sum' => number_format((float) $sum, 2, '.', ''), 'open_sum' => number_format((float) $open, 2, '.', ''), 'types' => $types];
    }

    /**
     * The invoice figures of the dashboard, kept apart per kind (a driver invoice and a company invoice can hold the same jobs, so adding
     * them together would count those jobs twice): the open ones (count and total still to settle), those paid in the last 30 days, and the latest few.
     *
     * @return array{types:array<string,array{label:string,open:int,open_sum:string,paid_30:int,all:int}>,recent:array<int,array<string,mixed>>}
     */
    public static function dashboard(): array
    {
        $since = Clock::addDays(Clock::today(), -30);
        $types = [];
        foreach (self::TYPES as $type => $label) {
            $row = Database::fetchOne(
                'SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN paid_on IS NULL THEN 1 ELSE 0 END), 0) AS open_n, COALESCE(SUM(CASE WHEN paid_on IS NULL THEN total ELSE 0 END), 0) AS open_sum,
                        COALESCE(SUM(CASE WHEN paid_on >= ? THEN 1 ELSE 0 END), 0) AS paid_n FROM invoices WHERE type = ? AND voided_at IS NULL',
                [$since, $type]
            ) ?? [];
            $types[$type] = ['label' => $label, 'open' => (int) ($row['open_n'] ?? 0), 'open_sum' => number_format((float) ($row['open_sum'] ?? 0), 2, '.', ''), 'paid_30' => (int) ($row['paid_n'] ?? 0), 'all' => (int) ($row['n'] ?? 0)];
        }
        // The old application's dashboard: totals of companies, drivers and invoices, and the latest invoices with their jobs and customers.
        $recent = Database::fetchAll(
            'SELECT i.*, (SELECT COUNT(*) FROM invoice_lines il WHERE il.invoice_id = i.id) AS line_count FROM invoices i WHERE i.voided_at IS NULL ORDER BY i.invoice_date DESC, i.id DESC LIMIT 6'
        );
        foreach ($recent as &$r) {
            $names = [];
            foreach (Database::fetchAll("SELECT DISTINCT customer FROM invoice_lines WHERE invoice_id = ? AND customer <> '' ORDER BY customer ASC LIMIT 4", [(int) $r['id']]) as $c) {
                $names[] = (string) $c['customer'];
            }
            $r['customers'] = $names;
        }
        unset($r);
        $counts = [
            'companies' => (int) Database::fetchValue('SELECT COUNT(*) FROM carriers'),
            'drivers' => (int) Database::fetchValue('SELECT COUNT(*) FROM drivers'),
            'invoices' => (int) Database::fetchValue('SELECT COUNT(*) FROM invoices WHERE voided_at IS NULL'),
        ];
        return ['types' => $types, 'recent' => $recent, 'counts' => $counts];
    }

    /**
     * @param array{q?:string,status?:string,type?:string,from?:string,to?:string} $f
     * @return array{0:string,1:array<int,mixed>}
     */
    public static function where(array $f): array
    {
        $where = '1 = 1';
        $params = [];
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            if (preg_match('/^([A-Za-z]{2})-?(\d+)$/', $q, $m) === 1) {
                $where .= ' AND i.type = ? AND i.seq = ?';
                array_push($params, strtoupper($m[1]), (int) $m[2]);
            } else {
                $like = '%' . strtr(mb_strtolower($q), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $where .= " AND (LOWER(COALESCE(i.carrier, '')) LIKE ? ESCAPE '!' OR LOWER(COALESCE(i.driver, '')) LIKE ? ESCAPE '!' OR LOWER(COALESCE(i.broker, '')) LIKE ? ESCAPE '!'
                    OR EXISTS (SELECT 1 FROM invoice_lines il WHERE il.invoice_id = i.id AND (LOWER(il.customer) LIKE ? ESCAPE '!' OR LOWER(COALESCE(il.phone, '')) LIKE ? ESCAPE '!' OR LOWER(il.job_number) LIKE ? ESCAPE '!')))";
                array_push($params, $like, $like, $like, $like, $like, $like);
            }
        }
        // Company / driver: the invoice's own, or one of its lines'. Customer / phone: on one of its lines.
        $company = trim((string) ($f['company'] ?? ''));
        if ($company !== '') {
            // Since v1.43.0 a company is also a carrier: its invoices are those with it as the company or as the carrier.
            $where .= " AND (LOWER(COALESCE(i.broker, '')) = ? OR LOWER(COALESCE(i.carrier, '')) = ? OR EXISTS (SELECT 1 FROM invoice_lines il WHERE il.invoice_id = i.id AND (LOWER(COALESCE(il.broker, '')) = ? OR LOWER(COALESCE(il.carrier, '')) = ?)))";
            array_push($params, mb_strtolower($company), mb_strtolower($company), mb_strtolower($company), mb_strtolower($company));
        }
        $driver = trim((string) ($f['driver'] ?? ''));
        if ($driver !== '') {
            $where .= " AND (LOWER(COALESCE(i.driver, '')) = ? OR EXISTS (SELECT 1 FROM invoice_lines il WHERE il.invoice_id = i.id AND LOWER(COALESCE(il.driver, '')) = ?))";
            array_push($params, mb_strtolower($driver), mb_strtolower($driver));
        }
        foreach (['customer' => 'il.customer', 'phone' => 'il.phone'] as $key => $column) {
            $text = trim((string) ($f[$key] ?? ''));
            if ($text !== '') {
                $like = '%' . strtr(mb_strtolower($text), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $where .= " AND EXISTS (SELECT 1 FROM invoice_lines il WHERE il.invoice_id = i.id AND LOWER(COALESCE({$column}, '')) LIKE ? ESCAPE '!')";
                $params[] = $like;
            }
        }
        $type = (string) ($f['type'] ?? '');
        if (isset(self::TYPES[$type])) {
            $where .= ' AND i.type = ?';
            $params[] = $type;
        }
        $status = (string) ($f['status'] ?? '');
        if ($status === 'open') {
            $where .= ' AND i.voided_at IS NULL AND i.paid_on IS NULL';
        } elseif ($status === 'paid') {
            $where .= ' AND i.voided_at IS NULL AND i.paid_on IS NOT NULL';
        } elseif ($status === 'void') {
            $where .= ' AND i.voided_at IS NOT NULL';
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            $date = (string) ($f[$key] ?? '');
            if ($date !== '' && CarrierStatement::parseDate($date, '')['error'] === null) {
                $where .= " AND i.invoice_date {$op} ?";
                $params[] = $date;
            }
        }
        return [$where, $params];
    }
}
