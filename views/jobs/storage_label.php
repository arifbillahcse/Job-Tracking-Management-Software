<?php
/**
 * v1.80.0: "Storage Job ID" sheet, one full A4 page (see .jt-label in app.css). Uses the logo uploaded in Settings.
 * @var array<string,mixed> $job  @var string $logo  @var string $company  @var string $deliveryDate  @var string $deliveryNote  @var bool $autoPrint
 */
$customer = trim((string) $job['customer_first_name'] . ' ' . (string) $job['customer_last_name']);
$rows = [
    ['Customer Name', $customer, ''],
    ['Job Number', (string) $job['job_number'], ''],
    ['Moving To', (string) $job['to_location'], ''],
    ['Pick Up Date', fmt_date((string) ($job['pickup_date'] ?? '')), ''],
    ['Delivery Date', $deliveryDate, $deliveryNote],
    // v1.81.0 (client: "forgot to add lot number and color"): lot, color and range (the sticker numbers), as on the old label
    ['Lot / Color', implode(' / ', array_filter([trim((string) ($job['job_lot'] ?? '')), trim((string) ($job['color'] ?? '')), trim((string) ($job['job_range'] ?? ''))], static fn (string $v): bool => $v !== '')), ''],
];
?>
<div class="jt-label-bar jt-noprint"<?= $autoPrint ? ' data-autoprint' : '' ?>>
    <button type="button" class="btn btn-primary" data-print><?= icon('file-text') ?> Print</button>
    <a class="btn btn-outline-secondary" href="<?= e(url('/jobs/' . $job['id'])) ?>">Back to job</a>
    <span class="text-body-secondary small">Prints on one A4 page. In the print window choose paper size <strong>A4</strong> and scale <strong>Default</strong> (100%).</span>
</div>
<main class="jt-label" aria-label="Storage Job ID for job <?= e($job['job_number']) ?>">
    <header class="jt-label-head">
        <?php if ($logo !== ''): ?>
            <img class="jt-label-logo" src="<?= e($logo) ?>" alt="<?= e($company) ?>">
        <?php else: ?>
            <div class="jt-label-company"><?= e($company) ?></div>
        <?php endif; ?>
    </header>
    <div class="jt-label-wave" aria-hidden="true"><span></span><span></span></div>
    <h1 class="jt-label-title">Storage Job ID</h1>
    <dl class="jt-label-fields">
        <?php foreach ($rows as [$label, $value, $note]): ?>
            <div class="jt-label-row">
                <dt><?= e($label) ?>:</dt>
                <?php $len = mb_strlen($value); ?>
                <dd class="<?= $len > 150 ? 'jt-label-max' : ($len > 90 ? 'jt-label-xxlong' : ($len > 44 ? 'jt-label-xlong' : ($len > 22 ? 'jt-label-long' : ''))) ?>"><?= $value !== '' ? e($value) : '&nbsp;' ?><?php if ($note !== ''): ?> <small>(<?= e($note) ?>)</small><?php endif; ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <div class="jt-label-wave jt-label-wave-foot" aria-hidden="true"><span></span><span></span></div>
</main>
