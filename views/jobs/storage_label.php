<?php
/**
 * v1.80.0: "Storage Job ID" sheet, one full A4 page (see .jt-label in app.css). Uses the logo uploaded in Settings.
 * @var array<string,mixed> $job  @var string $logo  @var string $company  @var string $deliveryDate  @var string $deliveryNote  @var bool $autoPrint
 */
$customer = trim((string) $job['customer_first_name'] . ' ' . (string) $job['customer_last_name']);
$clean = static fn ($v): string => trim((string) ($v ?? ''));
// v1.82.0: rows in the client's exact order (their sample label): Sticker Color = color - range, then Lot Number and Pads on their own lines
$rows = [
    ['Job Number', (string) $job['job_number'], ''],
    ['Customer Name', $customer, ''],
    ['Moving To', (string) $job['to_location'], ''],
    ['Pick Up Date', fmt_date((string) ($job['pickup_date'] ?? '')), ''],
    ['Delivery Date', $deliveryDate, $deliveryNote],
    ['Sticker Color', implode(' – ', array_filter([$clean($job['color'] ?? ''), $clean($job['job_range'] ?? '')], static fn (string $v): bool => $v !== '')), ''],
    ['Lot Number', $clean($job['job_lot'] ?? ''), ''],
    ['Pads', $clean($job['pads'] ?? ''), ''],
];
?>
<div class="jt-label-bar jt-noprint"<?= $autoPrint ? ' data-autoprint' : '' ?>>
    <button type="button" class="btn btn-primary" data-print><?= icon('file-text') ?> Print</button>
    <a class="btn btn-outline-secondary" href="<?= e(url('/jobs/' . $job['id'])) ?>">Back to job</a>
    <span class="text-body-secondary small">Prints on one page (Letter, Legal or A4). In the print window keep scale <strong>Default</strong> (100%) and margins <strong>Default</strong> or <strong>None</strong>.</span>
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
