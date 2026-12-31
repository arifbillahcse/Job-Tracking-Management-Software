<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Database\Migrator;
use App\Repositories\ForemanRepository;
use App\Repositories\JobRepository;
use App\Repositories\TripRepository;
use Throwable;

/**
 * Read-only check of a deployment (php cli/verify.php). It runs every query the application uses for jobs, trips and foremen
 * against the real database, which proves they work on that database engine (the automated tests only run on SQLite),
 * and reports the settings and data that decide what people see. It never writes anything.
 *
 * Levels: ok, info (a fact), warn (check this), fail (broken).
 */
final class DeployCheck
{
    /** @return array<int,array{level:string,label:string,detail:string}> */
    public static function run(): array
    {
        $rows = [];
        $add = static function (string $level, string $label, string $detail = '') use (&$rows): void {
            $rows[] = ['level' => $level, 'label' => $label, 'detail' => $detail];
        };
        $try = static function (string $label, callable $fn) use ($add): void {
            try {
                $detail = $fn();
                $add('ok', $label, is_string($detail) ? $detail : '');
            } catch (Throwable $e) {
                $add('fail', $label, substr(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '', 0, 240));
            }
        };

        $add('info', 'Code', 'version ' . app_version() . (app_build() !== null ? ', commit ' . app_build() : ', not a git clone'));
        try {
            $driver = Database::driver();
            $version = (string) Database::fetchValue($driver === 'sqlite' ? 'SELECT sqlite_version()' : 'SELECT VERSION()');
            $add('info', 'Database', $driver . ' ' . $version);
        } catch (Throwable $e) {
            $add('fail', 'Database is not reachable', $e->getMessage());
            return $rows;
        }

        $pending = array_filter((new Migrator())->status(), static fn (array $m): bool => !$m['applied']);
        $pending === [] ? $add('ok', 'All migrations applied', count((new Migrator())->status()) . ' files') : $add('fail', 'Migrations pending', implode(', ', array_column($pending, 'filename')));

        // Columns and tables the newer features need.
        $schema = [
            'jobs' => ['pickup_time', 'reference', 'carrier_rate', 'confirmed', 'e_signed', 'job_docs', 'bill_of_lading', 'storage_paid', 'job_range', 'pads', 'broker', 'customer_phone', 'customer_phone_2', 'customer_email', 'loaded_date', 'delivery_date', 'storage_fee_override', 'storage_rate', 'estimated_cf', 'estimated_total', 'deposit', 'grand_total', 'bh_total', 'paid', 'discount', 'paid_at_delivery', 'carrier_id', 'driver_id', 'broker_id', 'job_lot', 'color', 'foreman_id', 'trip_id'],
            'storage_payments' => ['id', 'job_id', 'amount', 'paid_on', 'note', 'created_by'],
            'invoice_payments' => ['id', 'invoice_id', 'amount', 'paid_on', 'note', 'created_by'],
            'job_payments' => ['id', 'job_id', 'amount', 'paid_on', 'note', 'created_by'],
            'notices' => ['id', 'title', 'message', 'priority', 'pinned', 'show_until', 'archived_at', 'created_by', 'updated_by', 'created_at', 'updated_at'],
            'notice_dismissals' => ['notice_id', 'user_id', 'dismissed_at'],
            'invoices' => ['id', 'type', 'seq', 'invoice_date', 'carrier', 'driver', 'broker', 'driver_phone', 'period_from', 'period_to', 'total_cf', 'subtotal', 'carrier_fee', 'labor', 'pads', 'paid_amount', 'total', 'remarks', 'paid_on', 'voided_at', 'void_reason', 'source_invoice_id', 'company_info', 'driver_license', 'created_by', 'created_at', 'updated_at'],
            'drivers' => ['id', 'name', 'phone', 'license', 'created_by', 'created_at', 'updated_at', 'role'],
            'companies' => ['id', 'name', 'address', 'city', 'phone', 'dot_number', 'mc_number', 'created_by', 'created_at', 'updated_at'],
            'carriers' => ['id', 'name', 'address', 'city', 'phone', 'dot_number', 'mc_number', 'created_by', 'created_at', 'updated_at'],
            'invoice_lines' => ['id', 'invoice_id', 'sort_order', 'job_id', 'job_number', 'status', 'customer', 'phone', 'from_location', 'to_location', 'broker', 'carrier', 'driver', 'cf', 'rate', 'fee', 'balance', 'original', 'remarks'],
            'foremen' => ['id', 'name', 'phone', 'active'],
            'trips' => ['id', 'trip_number', 'foreman_id', 'begins_on', 'ends_on', 'deleted_at', 'mile_start', 'mile_end'],
            'remember_tokens' => ['user_id', 'selector', 'token_hash', 'pw_marker', 'expires_at'],
            'trip_jobs' => ['id', 'trip_id', 'job_id', 'job_number', 'customer_name', 'activity', 'to_location', 'foreman_id', 'grand', 'job_beg', 'depo', 'addio', 'total_to_bh', 'foreman_pay', 'broker', 'zelle', 'bh_collected', 'foreman_collected', 'gallon', 'diesel', 'hotels', 'helper', 'misc', 'commission', 'extra', 'remark'],
        ];
        foreach ($schema as $table => $columns) {
            $try("Table {$table} has its columns", static function () use ($table, $columns): string {
                Database::fetchAll('SELECT ' . implode(', ', $columns) . " FROM {$table} WHERE 1 = 0");
                return count($columns) . ' columns';
            });
        }

        // Every list, filter, report and export query.
        $jobs = new JobRepository();
        foreach (array_keys(JobBucket::definitions()) as $bucket) {
            $try("Job list: {$bucket}", static function () use ($jobs, $bucket): string {
                $n = $jobs->count(JobCriteria::forBucket($bucket));
                $jobs->fetch(JobCriteria::forBucket($bucket), 5, 0);
                return $n . ' jobs';
            });
        }
        $req = static fn (array $q): JobCriteria => JobCriteria::fromRequest(\App\Core\Request::make('GET', '/jobs', [], $q), JobBucket::ALL, true);
        foreach ([['foreman' => '1'], ['foreman' => 'none'], ['carrier_id' => '1'], ['driver_id' => '1'], ['broker_id' => '1'], ['trip' => 'T'], ['q' => 'a'], ['sort' => 'assign', 'dir' => 'desc'], ['sort' => 'storage', 'dir' => 'desc']] as $q) {
            $try('Job list with ' . http_build_query($q), static function () use ($jobs, $req, $q): string {
                $jobs->count($req($q));
                $jobs->fetch($req($q), 5, 0);
                return '';
            });
        }
        $try('Customer page (by phone and by name)', static function (): string {
            foreach ([['by' => 'phone', 'value' => '5550100100'], ['by' => 'name', 'value' => 'ann lee']] as $key) {
                CustomerService::jobs($key);
                CustomerService::invoices($key);
            }
            return '';
        });
        $try('Invoices of a job', static function (): string {
            InvoiceService::forJob(1);
            return '';
        });
        $try('Dashboard figures', static function (): string {
            (new DashboardService())->build(true);
            return '';
        });

        $trips = new TripRepository();
        $tc = TripCriteria::fromRequest(\App\Core\Request::make('GET', '/trips', [], ['q' => 'a', 'foreman' => '1', 'from' => '2020-01-01', 'to' => '2030-01-01']));
        $tripQueries = [
            'Trip list and search' => static fn () => [$trips->count($tc), $trips->search($tc, 5, 0)],
            'Trip pick list (job form)' => static fn () => $trips->choices(1),
            'Trips a job can be added to' => static fn () => $trips->choicesForJob(1),
            'Trips of a job' => static fn () => $trips->forJob(1),
            'Foreman report' => static fn () => $trips->foremanReport($tc),
            'Dashboard trip figures' => static fn () => $trips->recentFigures('2020-01-01'),
            'Trip export lines' => static fn () => [$trips->countJobRows($tc), $trips->jobRows($tc, 5, 0)],
            'Trip rows with job status' => static fn () => $trips->rows(1),
        ];
        foreach ($tripQueries as $label => $fn) {
            $try($label, static function () use ($fn): string {
                $fn();
                return '';
            });
        }
        // The Carrier Statement and the saved invoices (read-only: nothing is saved).
        $statementQueries = [
            'Statement by carrier, driver and company' => static fn () => CarrierStatement::build('x', 'y', 'z', '2020-01-01', '2030-01-01', 0, 0, 0),
            'Statement leaving out invoiced jobs (DI and CI)' => static fn () => [CarrierStatement::build('x', '', '', '', '', 0, 0, 0, 'DI'), CarrierStatement::build('', '', 'z', '', '', 0, 0, 0, 'CI')],
            'Companies page and pick lists' => static fn () => [CompanyService::search('a'), CompanyService::unlinked(), CompanyService::brokerChoices(), CompanyService::findByName('x'), CompanyService::snapshot('x'), CompanyService::jobCount('x')],
            'Carriers page and pick list' => static fn () => [CarrierService::search('a'), CarrierService::unlinked(), CarrierList::all(), CarrierList::find('x'), CarrierService::findByName('x'), CarrierService::jobCount('x')],
            'Drivers page and pick lists' => static fn () => [DriverService::search('a', 'foreman'), DriverService::search('', 'helper'), DriverService::unlinked(), DriverService::choices(), DriverService::phones(), DriverService::findByName('x'), DriverService::jobCount('x')],
            'Invoice dashboard figures' => static fn () => InvoiceService::dashboard(),
            'Invoice export (invoices, lines, companies, drivers)' => static fn () => [InvoiceExport::summaryRows(['status' => 'open', 'type' => 'DI', 'q' => 'a']), InvoiceExport::lineRows(['from' => '2020-01-01']), InvoiceExport::companyRows(), InvoiceExport::driverRows()],
            'Statement drop-downs' => static fn () => [CarrierStatement::carriers(), CarrierStatement::drivers(), CarrierStatement::brokers()],
            'Invoice list, search and totals' => static fn () => [
                InvoiceService::search(['q' => 'DI-1', 'status' => 'open', 'type' => 'DI', 'from' => '2020-01-01', 'to' => '2030-01-01'], 5, 0),
                InvoiceService::search(['q' => 'abc', 'status' => 'void', 'type' => 'CI'], 5, 0),
            ],
            'Invoice list: company, driver, customer, phone filters and the drop-down names' => static fn () => [
                InvoiceService::search(['company' => 'x', 'driver' => 'x', 'customer' => 'x', 'phone' => '1', 'q' => 'x', 'type' => 'DI', 'status' => 'open'], 5, 0),
                InvoiceService::search([], 500, 0),
                InvoiceService::choices(),
            ],
            'Invoice, its lines and the invoices that hold a job' => static fn () => [
                InvoiceService::find(1), InvoiceService::lines(1), InvoiceService::children(1), InvoiceService::numbersForJobs([1, 2, 3]), InvoiceService::numbersForJobs([1], 'DI'),
            ],
        ];
        foreach ($statementQueries as $label => $fn) {
            $try($label, static function () use ($fn): string {
                $fn();
                return '';
            });
        }
        $foremen = new ForemanRepository();
        $try('Foremen page, pick list and filter', static function () use ($foremen): string {
            $n = count($foremen->allWithTotals());
            $foremen->options(1);
            $foremen->allForFilter();
            return $n . ' foremen';
        });
        $try('Storage fee calculation', static function (): string {
            $fee = StorageFeeService::assess(['status' => 'booked', 'cf' => '1000', 'pickup_date' => '2020-01-01', 'first_available_date' => '2020-01-01', 'loaded_date' => null, 'delivery_date' => null, 'storage_rate' => null, 'storage_fee_override' => null], '2020-02-15');
            return 'A-CF 1000 x ' . StorageFeeService::rate() . ' after 45 days = ' . $fee['fee'];
        });

        // Settings that decide what the client sees.
        foreach (['section_basis' => 'pickup', 'storage_fee_basis' => 'pickup', 'storage_fee_mode' => 'monthly'] as $key => $wanted) {
            $value = (string) SettingsService::get($key, '');
            $value === $wanted ? $add('ok', "Setting {$key}", $value) : $add('warn', "Setting {$key} is \"{$value}\"", "the client asked for \"{$wanted}\"; change it under Settings if that is not on purpose");
        }
        $add('info', 'Storage fee', 'rate ' . StorageFeeService::rate() . ' per CF, after ' . StorageFeeService::days() . ' days; ready limit ' . JobBucket::threshold() . ' days');

        // The data itself.
        $count = static fn (string $sql): int => (int) Database::fetchValue($sql);
        try {
            $add('info', 'Data', sprintf(
                '%d jobs (%d with a foreman, %d with a trip), %d foremen, %d live trips, %d trip rows',
                $count('SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL'),
                $count('SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL AND foreman_id IS NOT NULL'),
                $count('SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL AND trip_id IS NOT NULL'),
                $count('SELECT COUNT(*) FROM foremen'),
                $count('SELECT COUNT(*) FROM trips WHERE deleted_at IS NULL'),
                $count('SELECT COUNT(*) FROM trip_jobs')
            ));
        } catch (Throwable $e) {
            $add('fail', 'Data counts', substr(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '', 0, 240));
        }
        $checks = [
            'Jobs assigned to a trip that is deleted or missing' => 'SELECT COUNT(*) FROM jobs j LEFT JOIN trips t ON t.id = j.trip_id WHERE j.deleted_at IS NULL AND j.trip_id IS NOT NULL AND (t.id IS NULL OR t.deleted_at IS NOT NULL)',
            'Jobs linked to a carrier that is not in the list' => 'SELECT COUNT(*) FROM jobs j LEFT JOIN carriers c ON c.id = j.carrier_id WHERE j.carrier_id IS NOT NULL AND c.id IS NULL',
            'Jobs whose carrier is in the list but not linked to it' => "SELECT COUNT(*) FROM jobs j WHERE j.carrier_id IS NULL AND j.carrier_name IS NOT NULL AND j.carrier_name <> '' AND LOWER(j.carrier_name) IN (SELECT LOWER(name) FROM carriers)",
            'Jobs linked to a driver that is not in the list' => 'SELECT COUNT(*) FROM jobs j LEFT JOIN drivers d ON d.id = j.driver_id WHERE j.driver_id IS NOT NULL AND d.id IS NULL',
            'Jobs whose driver is in the list but not linked to them' => "SELECT COUNT(*) FROM jobs j WHERE j.driver_id IS NULL AND j.driver_name IS NOT NULL AND j.driver_name <> '' AND LOWER(j.driver_name) IN (SELECT LOWER(name) FROM drivers)",
            'Jobs linked to a broker company that is not in the list' => 'SELECT COUNT(*) FROM jobs j LEFT JOIN carriers c ON c.id = j.broker_id WHERE j.broker_id IS NOT NULL AND c.id IS NULL',
            'Jobs on more than one invoice (not voided): void or edit the extra one' => "SELECT COUNT(*) FROM (SELECT il.job_id FROM invoice_lines il JOIN invoices iv ON iv.id = il.invoice_id WHERE iv.voided_at IS NULL AND il.job_id IS NOT NULL GROUP BY il.job_id HAVING COUNT(DISTINCT iv.id) > 1) x",
            'Invoice lines whose job number is a job but not linked to it' => "SELECT COUNT(*) FROM invoice_lines il WHERE il.job_id IS NULL AND il.job_number <> '' AND LOWER(TRIM(il.job_number)) IN (SELECT LOWER(job_number) FROM jobs)",
            'Jobs whose broker company is in the list but not linked to it' => "SELECT COUNT(*) FROM jobs j WHERE j.broker_id IS NULL AND j.broker IS NOT NULL AND j.broker <> '' AND LOWER(j.broker) IN (SELECT LOWER(name) FROM carriers)",
            'Jobs assigned to a foreman that does not exist' => 'SELECT COUNT(*) FROM jobs j LEFT JOIN foremen f ON f.id = j.foreman_id WHERE j.foreman_id IS NOT NULL AND f.id IS NULL',
            'Jobs whose foreman differs from their trip\'s foreman' => 'SELECT COUNT(*) FROM jobs j JOIN trips t ON t.id = j.trip_id WHERE j.deleted_at IS NULL AND t.deleted_at IS NULL AND j.foreman_id <> t.foreman_id',
            'Jobs assigned to a trip that has no row for them' => 'SELECT COUNT(*) FROM jobs j WHERE j.deleted_at IS NULL AND j.trip_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM trip_jobs tj WHERE tj.trip_id = j.trip_id AND tj.job_id = j.id)',
            'Booked jobs with no pickup date (counted from their 1st available date; the pickup date is required on the next save since v1.77.1)' => "SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL AND status = 'booked' AND pickup_date IS NULL",
            // v1.75.2: their storage fee cannot be worked out; enter the delivery date on the job to fix it
            'Delivered jobs with no delivery date (enter it so the storage fee stops on the right day)' => "SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL AND status = 'delivered' AND delivery_date IS NULL",
        ];
        foreach ($checks as $label => $sql) {
            try {
                $n = $count($sql);
                $n === 0 ? $add('ok', $label, 'none') : $add('warn', $label, $n . ' job(s)');
            } catch (Throwable $e) {
                $add('fail', $label, substr(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '', 0, 240));
            }
        }

        return $rows;
    }
}
