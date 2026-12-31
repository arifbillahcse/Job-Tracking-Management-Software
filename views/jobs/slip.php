<?php
/**
 * v1.81.0: Moving Order Slip for the moving team, on one page of the chosen paper (see .jt-slip in app.css), like the client's old program.
 * @var array<string,mixed> $job  @var string $statusLabel  @var array{total:?string,payments:string,balance:string}|null $money
 * @var string $logo  @var string $company  @var string $printedBy  @var string $printedAt  @var bool $autoPrint
 */
$customer = trim((string) $job['customer_first_name'] . ' ' . (string) $job['customer_last_name']);
$or = static fn (mixed $v): string => trim((string) ($v ?? '')) !== '' ? e(trim((string) $v)) : '&mdash;';
$lot = implode(' / ', array_filter([trim((string) ($job['job_lot'] ?? '')), trim((string) ($job['color'] ?? '')), trim((string) ($job['job_range'] ?? ''))], static fn (string $v): bool => $v !== ''));
$cf = ($job['cf'] ?? null) !== null && (float) $job['cf'] > 0 ? [fmt_number($job['cf']), 'Actual'] : (($job['estimated_cf'] ?? null) !== null && (float) $job['estimated_cf'] > 0 ? [fmt_number($job['estimated_cf']), 'Estimated'] : null);
$company2 = trim((string) ($job['carrier_name'] ?? '')) !== '' ? (string) $job['carrier_name'] : (string) ($job['foreman'] ?? '');
$line = static fn (mixed $v): string => trim((string) ($v ?? '')) !== '' ? '<span class="jt-slip-fill">' . e(trim((string) $v)) . '</span>' : '<span class="jt-slip-blank"></span>';
?>
<div class="jt-label-bar jt-noprint"<?= $autoPrint ? ' data-autoprint' : '' ?>>
    <button type="button" class="btn btn-primary" data-print><?= icon('file-text') ?> Print</button>
    <a class="btn btn-outline-secondary" href="<?= e(url('/jobs/' . $job['id'])) ?>">Back to job</a>
    <span class="text-body-secondary small">Prints on one page (Letter, Legal or A4; very long notes go on to a second). In the print window keep scale <strong>Default</strong> (100%).</span>
</div>
<main class="jt-slip" aria-label="Moving order slip for job <?= e($job['job_number']) ?>">
    <div class="jt-slip-top">
        <span><?= e($printedAt) ?></span>
        <span class="jt-slip-doc">Moving Order Slip</span>
        <span><?= e($company) ?></span>
    </div>
    <header class="jt-slip-head">
        <?php if ($logo !== ''): ?><img class="jt-slip-logo" src="<?= e($logo) ?>" alt="<?= e($company) ?>"><?php endif; ?>
        <div>
            <div>This slip printout is for the Moving Team.</div>
            <div class="jt-slip-call">Please call Customer 24 hours in Advance!!!</div>
        </div>
    </header>

    <div class="jt-slip-box">
        <div class="jt-slip-grid5">
            <div class="jt-slip-h">Status</div><div class="jt-slip-h">Reference</div><div class="jt-slip-h">Job No.</div><div class="jt-slip-h">Customer Name</div><div class="jt-slip-h jt-slip-red">Date Customer Can Receive Delivery</div>
            <div class="jt-slip-v"><?= e($statusLabel) ?></div><div class="jt-slip-v"><?= $or($job['reference'] ?? '') ?></div><div class="jt-slip-v jt-slip-big"><?= e($job['job_number']) ?></div><div class="jt-slip-v"><?= e($customer) ?></div><div class="jt-slip-v"><?= e(fmt_available($job['first_available_date'] ?? null)) ?></div>
        </div>
        <div class="jt-slip-grid2 jt-slip-dates">
            <div>Pick-Up: <strong class="jt-slip-mid"><?= $or(fmt_date((string) ($job['pickup_date'] ?? ''))) ?></strong><?php if (trim((string) ($job['pickup_time'] ?? '')) !== ''): ?> <span class="jt-slip-small"><?= e($job['pickup_time']) ?></span><?php endif; ?></div>
            <div>Delivery: <strong class="jt-slip-mid"><?= trim((string) ($job['delivery_date'] ?? '')) !== '' ? e(fmt_date((string) $job['delivery_date'])) : '' ?></strong></div>
        </div>
        <div class="jt-slip-grid2 jt-slip-places">
            <section>
                <div class="jt-slip-cap">From</div>
                <div class="jt-slip-name"><?= e($customer) ?></div>
                <div class="jt-slip-city"><?= e($job['from_location']) ?></div>
                <div>Phone: <strong><?= $or($job['customer_phone'] ?? '') ?></strong><?php if (trim((string) ($job['customer_phone_2'] ?? '')) !== ''): ?> &middot; <strong><?= e($job['customer_phone_2']) ?></strong><?php endif; ?></div>
                <?php if (trim((string) ($job['customer_email'] ?? '')) !== ''): ?><div>Email: <strong><?= e($job['customer_email']) ?></strong></div><?php endif; ?>
                <?php if ($cf !== null): ?><div class="jt-slip-cf"><?= e($cf[0]) ?> cf. <small>( <?= e($cf[1]) ?> )</small></div><?php endif; ?>
            </section>
            <section>
                <div class="jt-slip-cap">To</div>
                <div class="jt-slip-name"><?= e($customer) ?></div>
                <div class="jt-slip-city"><?= e($job['to_location']) ?></div>
                <div>Job location: <strong><?= $or($job['job_location'] ?? '') ?></strong></div>
            </section>
        </div>
        <div class="jt-slip-grid2 jt-slip-bottom">
            <section>
                <div>Delivery Company: <strong class="jt-slip-mid"><?= $or($company2) ?></strong></div>
                <div class="jt-slip-lot">Lot / Color / Range: <strong><?= $lot !== '' ? e($lot) : '&mdash;' ?></strong></div>
                <div>Pads: <strong><?= $or($job['pads'] ?? '') ?></strong> &nbsp; Broker: <strong><?= $or($job['broker'] ?? '') ?></strong></div>
                <div class="jt-slip-notes"><span>Operation Notes:</span> <?= nl2br(e(trim((string) ($job['notes'] ?? '')))) ?></div>
            </section>
            <section>
                <div class="jt-slip-sign"><span>Driver:</span><?= $line($job['driver_name'] ?? '') ?></div>
                <div class="jt-slip-sign"><span>Phone #:</span><?= $line($job['driver_phone'] ?? '') ?></div>
                <div class="jt-slip-sign"><span>X</span><span class="jt-slip-blank"></span></div>
                <?php if ($money !== null): ?>
                    <dl class="jt-slip-money">
                        <div><dt>Total For Services</dt><dd class="jt-slip-green"><?= $money['total'] !== null ? e(fmt_money($money['total'])) : '&mdash;' ?></dd></div>
                        <div><dt>Customer Payments</dt><dd class="jt-slip-blue"><?= (float) $money['payments'] > 0 ? '-' : '' ?><?= e(fmt_money($money['payments'])) ?></dd></div>
                        <?php if ((float) $money['discount'] !== 0.0): ?><div><dt>Discount</dt><dd class="jt-slip-blue"><?= (float) $money['discount'] > 0 ? '-' : '' ?><?= e(fmt_money($money['discount'])) ?></dd></div><?php endif; ?>
                        <div><dt>Customer Move Balance</dt><dd class="jt-slip-red"><?= e(fmt_money($money['balance'])) ?></dd></div>
                    </dl>
                <?php endif; ?>
            </section>
        </div>
    </div>
    <div class="jt-slip-foot">Information from Job Tracker &middot; printed by <?= e($printedBy !== '' ? $printedBy : '—') ?> &middot; <?= e($printedAt) ?></div>
</main>
