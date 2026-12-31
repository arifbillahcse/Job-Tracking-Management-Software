<?php
/**
 * @var array<string,mixed> $job  @var bool $showFinancials  @var array<int,array<string,mixed>> $transitions
 * @var array<int,array<string,mixed>> $timeline  @var string|null $autoOpen
 */
$dispatched = !empty($job['carrier_name']) || !empty($job['driver_name']) || !empty($job['driver_phone']);
$dl = static function (string $label, string $valueHtml): string {
    return '<dt class="col-5 col-sm-4 text-body-secondary fw-normal">' . e($label) . '</dt><dd class="col-7 col-sm-8">' . $valueHtml . '</dd>';
};
?>
<div class="card jt-card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <div class="me-auto">
            <div class="text-body-secondary small">Job #</div>
            <div class="h3 mb-0 jt-jobno"><?= e($job['job_number']) ?></div>
        </div>
        <?= status_badge((string) $job['status']) ?>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="<?= e(url('/jobs')) ?>">Back to jobs</a>
            <?php if (can('jobs.edit')): ?>
                <a class="btn btn-primary" href="<?= e(url('/jobs/' . $job['id'] . '/edit')) ?>"><?= icon('edit') ?> Edit</a>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" href="<?= e(url('/jobs/' . $job['id'] . '/storage-label') . '?print=1') ?>" target="_blank" rel="noopener"><?= icon('file-text') ?> Print Storage Label</a>
            <a class="btn btn-outline-secondary" href="<?= e(url('/jobs/' . $job['id'] . '/slip') . '?print=1') ?>" target="_blank" rel="noopener"><?= icon('file-text') ?> Print Slip</a>
            <?php if (can('jobs.delete')): ?>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteJobModal"><?= icon('trash') ?> Delete</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($transitions !== []): ?>
    <div class="card jt-card mb-4">
        <div class="card-body d-flex flex-wrap align-items-center gap-2">
            <span class="fw-semibold me-2">Update status</span>
            <?php foreach ($transitions as $t): ?>
                <?php if ($t['form'] === 'none'): ?>
                    <?= \App\Core\View::partial('jobs/_quick_move', ['job' => $job, 't' => $t, 'size' => '']) ?>
                <?php else: ?>
                    <button type="button" class="btn btn-<?= e($t['style']) ?>" data-bs-toggle="modal" data-bs-target="#statusModal-<?= e($t['to']) ?>"><?= e($t['label']) ?></button>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-12 col-lg-6">
        <div class="card jt-card h-100">
            <div class="card-header bg-transparent fw-semibold">Customer &amp; route</div>
            <div class="card-body">
                <dl class="row mb-0 gy-2">
                    <?= $dl('Customer', e($job['customer_first_name'] . ' ' . $job['customer_last_name'])) ?><?php /* v1.47.0: no "All jobs & invoices" link here (client request); /customers still works */ ?>
                    <?= $dl('Customer phone', tel_link($job['customer_phone'] ?? null)) ?>
                    <?php if (!empty($job['customer_phone_2'])): ?><?= $dl('Second phone', tel_link($job['customer_phone_2'])) ?><?php endif; ?>
                    <?php if (!empty($job['customer_email'])): ?><?= $dl('Customer email', '<a href="mailto:' . e($job['customer_email']) . '">' . e($job['customer_email']) . '</a>') ?><?php endif; ?>
                    <?= $dl('From', e($job['from_location'])) ?>
                    <?= $dl('To', e($job['to_location'])) ?>
                    <?= $dl('Job location', e($job['job_location'] ?: '—')) ?>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card jt-card h-100">
            <div class="card-header bg-transparent fw-semibold">Dates &amp; cargo</div>
            <div class="card-body">
                <dl class="row mb-0 gy-2">
                    <?= $dl('Pickup date', e(fmt_date($job['pickup_date']) ?: '—')) ?>
                    <?= $dl('1st available', e(fmt_available($job['first_available_date'])) . ' ' . availability_chip($job)) ?>
                    <?= $dl('Pickup time', e($job['pickup_time'] ?? '') ?: '—') ?>
                    <?= $dl('Reference', e($job['reference'] ?? '') ?: '—') ?>
                    <?= $dl('Checks', implode(' &middot; ', array_map(static fn (string $k, string $label): string => '<span class="' . (!empty($job[$k]) ? 'text-success fw-semibold' : 'text-body-secondary') . '">' . (!empty($job[$k]) ? '&#10003; ' : '&#9744; ') . e($label) . '</span>', array_keys(\App\Services\JobService::CHECKS), \App\Services\JobService::CHECKS))) ?>
                    <?php if (!empty($job['loaded_date'])): ?>
                        <?= $dl('Loaded date', e(fmt_date((string) $job['loaded_date']))) ?>
                    <?php endif; ?>
                    <?php if ((string) $job['status'] === 'delivered' && !empty($job['delivery_date'])): ?>
                        <?= $dl('Delivery date', e(fmt_date((string) $job['delivery_date']))) ?>
                    <?php endif; ?>
                    <?= $dl('E-CF', e(fmt_number($job['estimated_cf'] ?? null) ?: '—')) ?>
                    <?= $dl('A-CF', e(fmt_number($job['cf']) ?: '—')) ?>
                    <?= $dl('Foreman', e($job['foreman'] ?? '') ?: '—') ?>
                    <?= $dl('Trip', empty($job['trip_id']) || empty($job['trip_number']) ? '—' : (can('trips.view') ? '<a class="jt-jobno" href="' . e(url('/trips/' . $job['trip_id'])) . '">' . e($job['trip_number']) . '</a>' : e($job['trip_number']))) ?>
                    <?= $dl('Job lot', e($job['job_lot'] ?? '') ?: '—') ?>
                    <?= $dl('Color', e($job['color'] ?? '') ?: '—') ?>
                    <?= $dl('Range', e($job['job_range'] ?? '') ?: '—') ?>
                    <?= $dl('Pads', e($job['pads'] ?? '') ?: '—') ?>
                    <?= $dl('Broker', e($job['broker'] ?? '') ?: '—') ?>
                    <?php if ($showFinancials): ?>
                        <?php foreach (['estimated_total' => 'E-Total', 'deposit' => 'Deposit', 'grand_total' => 'Grand total', 'bh_total' => 'Total to BH', 'paid' => 'Paid', 'discount' => 'Discount'] as $field => $label): ?>
                            <?= $dl($label, ($job[$field] ?? null) === null ? '—' : e(fmt_money($job[$field]))) ?>
                        <?php endforeach; ?>
                        <?= $dl('Carrier rate', ($job['carrier_rate'] ?? null) === null ? '—' : e(fmt_money($job['carrier_rate'])) . ' per CF') ?>
                        <?= $dl('Balance', e(fmt_money($job['balance']))) ?>
                        <?= $dl('Paid at delivery', ($job['paid_at_delivery'] ?? null) === null ? '—' : e(fmt_money($job['paid_at_delivery']))) ?>
                        <?= $dl('Storage fee', e(fmt_money($job['storage_fee'])) . '<div class="jt-subtle">' . e(storage_fee_note($job)) . '</div>') ?>
                        <?= $dl('Storage paid', e(fmt_money($job['storage_paid'] ?? 0))) ?>
                        <?= $dl('Storage due', '<strong>' . e(fmt_money(\App\Services\StoragePaymentService::due($job))) . '</strong>') ?>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card jt-card h-100">
            <div class="card-header bg-transparent fw-semibold">Carrier</div>
            <div class="card-body">
                <?php
                // v1.70.0 (client): a job in Stage or In Transit must have a carrier and a driver; one saved before that rule is flagged.
                $missingCarrier = array_keys(array_filter(['carrier' => 'carrier_name', 'driver' => 'driver_name'], static fn (string $c): bool => trim((string) ($job[$c] ?? '')) === ''));
                if (in_array((string) $job['status'], ['staged', 'in_transit'], true) && $missingCarrier !== [] && \App\Services\CarrierList::required()): ?>
                    <div class="alert alert-warning py-2 small" role="alert"><?= icon('alert-triangle') ?> <?= e(ucfirst(implode(' and ', $missingCarrier))) ?> missing. A job in <?= e((string) \App\Core\Config::get('statuses.statuses.' . $job['status'] . '.label', '')) ?> needs a carrier and a driver<?= can('jobs.edit') ? ': use Edit to add ' . (count($missingCarrier) === 2 ? 'them' : 'it') : '' ?>.</div>
                <?php endif; ?>
                <?php if ($dispatched): ?>
                    <dl class="row mb-0 gy-2">
                        <?= $dl('Carrier', e($job['carrier_name'] ?: '—')) ?>
                        <?= $dl('Driver', e($job['driver_name'] ?: '—')) ?>
                        <?= $dl('Phone', tel_link($job['driver_phone'])) ?>

                    </dl>
                <?php else: ?>
                    <p class="text-body-secondary mb-0">No carrier yet. The carrier and the driver are chosen when the job moves to Stage.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card jt-card h-100">
            <div class="card-header bg-transparent fw-semibold">History</div>
            <div class="card-body">
                <?= \App\Core\View::partial('jobs/_timeline', ['timeline' => $timeline, 'job' => $job]) ?>
                <?php if ((string) $job['updated_at'] !== (string) $job['created_at']): ?>
                    <div class="jt-subtle mt-3 pt-3 border-top">
                        Last updated <?= e(fmt_datetime($job['updated_at'])) ?><?= !empty($job['updated_by_name']) ? ' by ' . e($job['updated_by_name']) : '' ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($showFinancials): $pay = \App\Services\JobPaymentService::summary($job); $jobPayments = $jobPayments ?? []; ?>
        <div class="col-12" id="payments">
            <div class="card jt-card">
                <div class="card-header bg-transparent fw-semibold d-flex flex-wrap align-items-center gap-2">
                    Payments
                    <span class="jt-subtle fw-normal ms-auto">Paid <?= e(fmt_money($pay['paid'])) ?><?= (float) $pay['before'] != 0 && $pay['count'] > 0 ? ' (' . e(fmt_money($pay['before'])) . ' before the payments below)' : '' ?> &middot; <strong>Balance due <?= e(fmt_money($pay['balance'])) ?></strong></span>
                </div>
                <div class="card-body">
                    <p class="small text-body-secondary mb-2">Record each payment the customer makes. It is added to <strong>Paid</strong> and the <strong>Balance due</strong> goes down (Total to BH &minus; Paid &minus; Discount &minus; Paid at delivery).</p>
                    <?php if (!empty($canRecordStorage)): ?>
                        <?php if ((float) $pay['balance'] > 0): ?>
                            <form method="post" action="<?= e(url('/jobs/' . $job['id'] . '/payments')) ?>" class="row g-2 align-items-end mb-3">
                                <?= csrf_field() ?>
                                <div class="col-6 col-md-3">
                                    <label class="form-label small" for="jp-amount">Amount paid</label>
                                    <input type="number" class="form-control" id="jp-amount" name="amount" step="0.01" min="0.01" max="<?= e($pay['balance']) ?>" inputmode="decimal" required>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label small" for="jp-date">Paid on</label>
                                    <input type="date" class="form-control" id="jp-date" name="paid_on" value="<?= e(\App\Core\Clock::today()) ?>" max="<?= e(\App\Core\Clock::today()) ?>" required>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label small" for="jp-note">Note (optional)</label>
                                    <input type="text" class="form-control" id="jp-note" name="note" maxlength="255" placeholder="e.g. Zelle, check #1234">
                                </div>
                                <div class="col-12 col-md-2"><button type="submit" class="btn btn-primary w-100">Record payment</button></div>
                            </form>
                        <?php else: ?>
                            <p class="text-body-secondary">Nothing is owed on this job right now (Balance due <?= e(fmt_money($pay['balance'])) ?>).</p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($jobPayments === []): ?>
                        <p class="text-body-secondary mb-0">No payments recorded yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr><th scope="col">Paid on</th><th scope="col" class="text-end">Amount</th><th scope="col">Note</th><th scope="col">Recorded by</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($jobPayments as $p): ?>
                                    <tr>
                                        <td><?= e(fmt_date((string) $p['paid_on'])) ?></td>
                                        <td class="text-end"><?= e(fmt_money($p['amount'])) ?></td>
                                        <td><?= e($p['note'] ?? '') ?: '<span class="text-body-secondary">&mdash;</span>' ?></td>
                                        <td><?= e($p['recorded_by'] ?? '') ?: '<span class="text-body-secondary">&mdash;</span>' ?></td>
                                        <td class="text-end">
                                            <?php if (!empty($canRecordStorage)): ?>
                                                <form method="post" action="<?= e(url('/jobs/' . $job['id'] . '/payments/' . $p['id'] . '/delete')) ?>" class="d-inline">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary" data-confirm="<?= e('Remove this payment of ' . fmt_money($p['amount']) . '? It comes off Paid and the Balance due goes up again.') ?>">Remove</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="fw-semibold"><td>Total recorded</td><td class="text-end"><?= e(fmt_money($pay['recorded'])) ?></td><td colspan="3"></td></tr>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($showFinancials): $storageDue = \App\Services\StoragePaymentService::due($job); ?>
        <div class="col-12" id="storage">
            <div class="card jt-card">
                <div class="card-header bg-transparent fw-semibold d-flex flex-wrap align-items-center gap-2">
                    Storage fee payments
                    <span class="jt-subtle fw-normal ms-auto">Fee <?= e(fmt_money($job['storage_fee'])) ?> &minus; paid <?= e(fmt_money($job['storage_paid'] ?? 0)) ?> = <strong>due <?= e(fmt_money($storageDue)) ?></strong></span>
                </div>
                <div class="card-body">
                    <?php if (!empty($canRecordStorage)): ?>
                        <?php if ((float) $storageDue > 0): ?>
                            <form method="post" action="<?= e(url('/jobs/' . $job['id'] . '/storage-payments')) ?>" class="row g-2 align-items-end mb-3">
                                <?= csrf_field() ?>
                                <div class="col-6 col-md-3">
                                    <label class="form-label small" for="sp-amount">Amount paid</label>
                                    <input type="number" class="form-control" id="sp-amount" name="amount" step="0.01" min="0.01" max="<?= e($storageDue) ?>" inputmode="decimal" required>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label small" for="sp-date">Paid on</label>
                                    <input type="date" class="form-control" id="sp-date" name="paid_on" value="<?= e(\App\Core\Clock::today()) ?>" max="<?= e(\App\Core\Clock::today()) ?>" required>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label small" for="sp-note">Note (optional)</label>
                                    <input type="text" class="form-control" id="sp-note" name="note" maxlength="255" placeholder="e.g. November storage, Zelle">
                                </div>
                                <div class="col-12 col-md-2"><button type="submit" class="btn btn-primary w-100">Record payment</button></div>
                            </form>
                        <?php else: ?>
                            <p class="text-body-secondary">No storage fee is due on this job right now. A payment can be recorded once the fee is due.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($storagePayments === []): ?>
                        <p class="text-body-secondary mb-0">No storage payments recorded yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr><th scope="col">Paid on</th><th scope="col" class="text-end">Amount</th><th scope="col">Note</th><th scope="col">Recorded by</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($storagePayments as $p): ?>
                                    <tr>
                                        <td><?= e(fmt_date((string) $p['paid_on'])) ?></td>
                                        <td class="text-end"><?= e(fmt_money($p['amount'])) ?></td>
                                        <td><?= e($p['note'] ?? '') ?: '<span class="text-body-secondary">&mdash;</span>' ?></td>
                                        <td><?= e($p['recorded_by'] ?? '') ?: '<span class="text-body-secondary">&mdash;</span>' ?></td>
                                        <td class="text-end">
                                            <?php if (!empty($canRecordStorage)): ?>
                                                <form method="post" action="<?= e(url('/jobs/' . $job['id'] . '/storage-payments/' . $p['id'] . '/delete')) ?>" class="d-inline">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary" data-confirm="<?= e('Remove this storage payment of ' . fmt_money($p['amount']) . '? The amount becomes due again.') ?>">Remove</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (can('trips.view')): ?>
        <div class="col-12 col-lg-6" id="trips">
            <div class="card jt-card h-100">
                <div class="card-header bg-transparent fw-semibold d-flex align-items-center gap-2"><?= icon('truck') ?> Foreman trips</div>
                <div class="card-body">
                    <?php if ($jobTrips === []): ?>
                        <p class="text-body-secondary mb-2">This job is not on any trip yet.</p>
                    <?php else: ?>
                        <ul class="list-unstyled mb-3">
                            <?php foreach ($jobTrips as $t): ?>
                                <li class="mb-2"><a class="jt-jobno" href="<?= e(url('/trips/' . $t['id'])) ?>"><?= e($t['trip_number']) ?></a>
                                    <span class="text-body-secondary">&middot; <?= e($t['foreman_name']) ?><?= !empty($t['begins_on']) ? ' &middot; ' . e(fmt_date($t['begins_on'])) : '' ?></span>
                                    <?php if (can('trips.manage')): ?>
                                        <div class="d-flex flex-wrap gap-2 mt-1">
                                            <form method="post" action="<?= e(url('/trips/' . $t['id'] . '/jobs/' . $job['id'] . '/remove')) ?>">
                                                <?= csrf_field() ?><input type="hidden" name="back" value="<?= e((string) $job['id']) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="<?= e('Take job ' . $job['job_number'] . ' (all its entries on this trip) off trip ' . $t['trip_number'] . '? The job stays on the board and the trip is not deleted; the entries\' expenses are kept in the audit log.') ?>">Remove from trip</button>
                                            </form>
                                            <?php $others = $tripChoices; // trips that do not carry this job yet ?>
                                            <?php if ($others !== []): ?>
                                                <form class="d-flex gap-2" method="post" action="<?= e(url('/trips/' . $t['id'] . '/jobs/' . $job['id'] . '/move')) ?>">
                                                    <?= csrf_field() ?><input type="hidden" name="back" value="job">
                                                    <label class="visually-hidden" for="move-<?= e((string) $t['id']) ?>">Move to another trip</label>
                                                    <select class="form-select form-select-sm" id="move-<?= e((string) $t['id']) ?>" name="to_trip" required>
                                                        <option value="">Move to trip / foreman&hellip;</option>
                                                        <?php foreach ($others as $o): ?><option value="<?= e((string) $o['id']) ?>"><?= e($o['trip_number']) ?> &middot; <?= e($o['foreman_name']) ?></option><?php endforeach; ?>
                                                    </select>
                                                    <button type="submit" class="btn btn-sm btn-outline-primary">Move</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if (can('trips.manage')): ?>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <?php if ($tripChoices !== []): ?>
                                <form class="d-flex gap-2" method="post" action="<?= e(url('/jobs/' . $job['id'] . '/trip')) ?>">
                                    <?= csrf_field() ?>
                                    <label class="visually-hidden" for="add-trip">Add this job to a trip</label>
                                    <select class="form-select form-select-sm" id="add-trip" name="trip" required>
                                        <option value="">Add to a trip&hellip;</option>
                                        <?php foreach ($tripChoices as $t): ?>
                                            <option value="<?= e($t['id']) ?>"><?= e($t['trip_number']) ?> &middot; <?= e($t['foreman_name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-outline-primary">Add</button>
                                </form>
                            <?php endif; ?>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= e(list_url('/trips/create', ['job' => $job['job_number']])) ?>"><?= icon('plus') ?> New trip with this job</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (can('invoices.view')): ?>
        <div class="col-12 col-lg-6">
            <div class="card jt-card h-100">
                <div class="card-header bg-transparent fw-semibold d-flex align-items-center gap-2"><?= icon('file-text') ?> Invoices
                    <?php $onOpenDi = array_filter($jobInvoices ?? [], static fn (array $i): bool => (($i['type'] ?? '') === 'DI' || \App\Services\InvoiceService::onePerJob()) && $i['voided_at'] === null) !== []; ?>
                    <?php if (can('invoices.manage') && $job['deleted_at'] === null && !$onOpenDi): ?>
                        <a class="btn btn-sm btn-primary ms-auto" href="<?= e(url('/invoices/new?type=DI&job=' . (int) $job['id'])) ?>"><?= icon('plus') ?> New invoice</a>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (($jobInvoices ?? []) === []): ?>
                        <p class="text-body-secondary mb-0">This job is not on any invoice yet.<?= can('invoices.manage') && $job['deleted_at'] === null ? ' Press "New invoice" to make a carrier invoice with this job on it' . (($addableInvoices ?? []) !== [] ? ', or add it to an existing one below.' : '.') : '' ?></p>
                    <?php else: ?>
                        <ul class="list-unstyled mb-0">
                            <?php foreach ($jobInvoices as $inv): ?>
                                <li class="mb-1"><a class="jt-jobno" href="<?= e(url('/invoices/' . $inv['id'])) ?>"><?= e(\App\Services\InvoiceService::number($inv)) ?></a>
                                    <span class="text-body-secondary small">&middot; <?= e(fmt_date((string) $inv['invoice_date'])) ?></span>
                                    <?php if ($inv['voided_at'] !== null): ?><span class="badge text-bg-secondary">Cancelled</span>
                                    <?php elseif ($inv['paid_on'] !== null): ?><span class="badge text-bg-success">Paid</span>
                                    <?php else: ?><span class="badge text-bg-warning">Open</span><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if (can('invoices.manage') && $job['deleted_at'] === null && !$onOpenDi && ($addableInvoices ?? []) !== []): ?>
                        <?php /* v1.58.0 (client: "also add existing invoices"): put this job on an open carrier invoice instead of a new one */ ?>
                        <form method="get" action="<?= e(url('/invoices/add-job')) ?>" class="mt-3" data-add-existing>
                            <input type="hidden" name="job" value="<?= e((string) (int) $job['id']) ?>">
                            <label class="form-label small mb-1" for="add-existing-invoice">Or add it to an existing invoice<?= trim((string) ($job['carrier_name'] ?? '')) !== '' ? ' of ' . e((string) $job['carrier_name']) : '' ?> (open, not paid)</label>
                            <div class="d-flex gap-2">
                                <select class="form-select form-select-sm" id="add-existing-invoice" name="invoice" required>
                                    <?php foreach ($addableInvoices as $ai): ?>
                                        <option value="<?= e((string) $ai['id']) ?>"><?= e(\App\Services\InvoiceService::number($ai) . ' · ' . $ai['carrier'] . ($ai['driver'] !== null && $ai['driver'] !== '' ? ' / ' . $ai['driver'] : '') . ' · ' . fmt_date((string) $ai['invoice_date']) . ' · ' . fmt_money($ai['total'])) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap"><?= icon('plus') ?> Add to invoice</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($job['notes'])): ?>
        <div class="col-12">
            <div class="card jt-card">
                <div class="card-header bg-transparent fw-semibold">Notes</div>
                <div class="card-body jt-notes"><?= e($job['notes']) ?></div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if (can('jobs.delete')): ?>
    <?= \App\Core\View::partial('partials/confirm-modal', [
        'modalId' => 'deleteJobModal',
        'heading' => 'Delete job ' . $job['job_number'] . '?',
        'message' => 'The job will be moved to the trash and removed from all lists. You can restore it from the Trash page.',
        'action' => '/jobs/' . $job['id'] . '/delete',
        'confirmLabel' => 'Delete job',
    ]) ?>
<?php endif; ?>

<?php if ($transitions !== []): ?>
    <?= \App\Core\View::partial('jobs/_status_modals', ['job' => $job, 'transitions' => $transitions, 'autoOpen' => $autoOpen]) ?>
<?php endif; ?>
