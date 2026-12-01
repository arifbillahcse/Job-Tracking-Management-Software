<?php
/**
 * One customer: their jobs and invoices (v1.40.0). There is no customer list; a customer is matched by phone, or by name when there is no phone.
 * @var string $name  @var string $phone  @var array{by:string,value:string}|null $key  @var array<int,array<string,mixed>> $jobs  @var array<int,array<string,mixed>> $invoices
 */
?>
<div class="jt-page-actions">
    <p class="text-body-secondary mb-0 me-auto jt-section-note">
        <?php if ($key === null): ?>
            Open a customer from a job page to see all their jobs and invoices.
        <?php elseif ($key['by'] === 'phone'): ?>
            Everything for <strong><?= e($name !== '' ? $name : $phone) ?></strong>, matched by the phone number <strong><?= e($phone) ?></strong> (spaces, dashes and brackets ignored).
        <?php else: ?>
            Everything for <strong><?= e($name) ?></strong>, matched by name (letter case ignored), because there is no phone number.
        <?php endif; ?>
    </p>
</div>

<?php if ($key !== null): ?>
    <div class="card jt-card mb-3">
        <div class="card-header bg-transparent fw-semibold d-flex align-items-center gap-2"><?= icon('truck') ?> Jobs <span class="badge text-bg-secondary"><?= count($jobs) ?></span></div>
        <?php if ($jobs === []): ?>
            <div class="card-body"><p class="text-body-secondary mb-0">No jobs found for this customer.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 jt-table table-cards">
                    <thead><tr><th scope="col">Job #</th><th scope="col">Status</th><th scope="col">Customer</th><th scope="col">Phone</th><th scope="col">From</th><th scope="col">To</th><th scope="col">Loaded</th><th scope="col">Broker</th><th scope="col">Carrier</th></tr></thead>
                    <tbody>
                    <?php foreach ($jobs as $j): ?>
                        <tr>
                            <td data-label="Job #"><a class="jt-jobno" href="<?= e(url('/jobs/' . $j['id'])) ?>"><?= e($j['job_number']) ?></a></td>
                            <td data-label="Status"><?= status_badge((string) $j['status']) ?></td>
                            <td data-label="Customer"><?= e(trim($j['customer_first_name'] . ' ' . $j['customer_last_name'])) ?></td>
                            <td data-label="Phone"><?= e((string) ($j['customer_phone'] ?? '')) ?></td>
                            <td data-label="From"><?= e((string) $j['from_location']) ?></td>
                            <td data-label="To"><?= e((string) $j['to_location']) ?></td>
                            <td data-label="Loaded"><?= empty($j['loaded_date']) ? '—' : e(fmt_date((string) $j['loaded_date'])) ?></td>
                            <td data-label="Broker"><?= e((string) ($j['broker'] ?? '')) ?></td>
                            <td data-label="Carrier"><?= e((string) ($j['carrier_name'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if (can('invoices.view')): ?>
        <div class="card jt-card mb-3">
            <div class="card-header bg-transparent fw-semibold d-flex align-items-center gap-2"><?= icon('file-text') ?> Invoices <span class="badge text-bg-secondary"><?= count($invoices) ?></span></div>
            <?php if ($invoices === []): ?>
                <div class="card-body"><p class="text-body-secondary mb-0">No invoices found for this customer.</p></div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 jt-table table-cards">
                        <thead><tr><th scope="col">Invoice</th><th scope="col">Date</th><th scope="col">Company</th><th scope="col">Driver / Carrier</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($invoices as $inv): ?>
                            <tr>
                                <td data-label="Invoice"><a class="jt-jobno" href="<?= e(url('/invoices/' . $inv['id'])) ?>"><?= e(\App\Services\InvoiceService::number($inv)) ?></a></td>
                                <td data-label="Date"><?= e(fmt_date((string) $inv['invoice_date'])) ?></td>
                                <td data-label="Company"><?= e((string) ($inv['broker'] ?? '')) ?></td>
                                <td data-label="Driver / Carrier"><?= e(trim((string) ($inv['driver'] ?? '') . ((string) ($inv['carrier'] ?? '') !== '' ? ' / ' . $inv['carrier'] : ''), ' /')) ?></td>
                                <td data-label="Status"><?php if ($inv['voided_at'] !== null): ?><span class="badge text-bg-secondary">Cancelled</span><?php elseif ($inv['paid_on'] !== null): ?><span class="badge text-bg-success">Paid</span><?php else: ?><span class="badge text-bg-warning">Open</span><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
