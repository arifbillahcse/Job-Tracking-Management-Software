<?php
/**
 * Type a driver invoice (DI) or a company invoice (CI), or change the lines of a saved one.
 * @var array<string,mixed>|null $invoice  @var string $type  @var array<int,array<string,mixed>> $lines
 * @var array<int,string> $drivers  @var array<int,string> $companies  @var array<int,string> $carriers
 */
use App\Services\InvoiceService;

$isDriver = $type === 'DI';
$editing = $invoice !== null;
$action = $editing ? '/invoices/' . $invoice['id'] . '/lines' : '/invoices/new';
$val = static fn (string $key, mixed $fallback): string => old_or($key, $fallback);
$plain = static fn (mixed $v): string => $v === null || $v === '' ? '' : (string) $v;

// The lines to show: what was just typed (after an error), else the saved lines, else three blank rows.
$old = \App\Core\Session::flashed('old', []);
$rows = [];
if (is_array($old) && is_array($old['lines'] ?? null)) {
    foreach ($old['lines'] as $r) {
        if (is_array($r)) {
            $rows[] = [
                'job_id' => $r['job_id'] ?? '', 'job_number' => $r['job_number'] ?? '', 'party' => $r['party'] ?? '', 'customer' => $r['customer'] ?? '',
                'phone' => $r['phone'] ?? '', 'from' => $r['from'] ?? '', 'to' => $r['to'] ?? '', 'cf' => $r['cf'] ?? '', 'rate' => $r['rate'] ?? '',
                'balance' => $r['balance'] ?? '', 'original' => $r['original'] ?? '', 'remarks' => $r['remarks'] ?? '',
            ];
        }
    }
} else {
    foreach ($lines as $l) {
        $rows[] = [
            'job_id' => $l['job_id'] ?? '', 'job_number' => $l['job_number'], 'party' => $isDriver ? ($l['broker'] ?? '') : ($l['driver'] ?? ''), 'customer' => $l['customer'],
            'phone' => $l['phone'] ?? '', 'from' => $l['from_location'], 'to' => $l['to_location'], 'cf' => $plain($l['cf']), 'rate' => InvoiceService::rateText($l['rate']),
            'balance' => $plain($l['balance']), 'original' => $plain($l['original'] ?? null), 'remarks' => $l['remarks'] ?? '',
        ];
    }
}
while (count($rows) < ($editing ? 1 : 3)) {
    $rows[] = ['job_id' => '', 'job_number' => '', 'party' => '', 'customer' => '', 'phone' => '', 'from' => '', 'to' => '', 'cf' => '', 'rate' => '', 'balance' => '', 'original' => '', 'remarks' => ''];
}

$line = static function (string $i, array $r) use ($isDriver): string {
    $in = static fn (string $name, string $value, string $class = '', string $extra = ''): string =>
        '<input type="text" class="form-control form-control-sm ' . $class . '" name="lines[' . $i . '][' . $name . ']" value="' . e((string) $value) . '" autocomplete="off" ' . $extra . '>';
    return '<tr data-line>'
        . '<td><input type="hidden" name="lines[' . $i . '][job_id]" value="' . e((string) $r['job_id']) . '">' . $in('job_number', (string) $r['job_number'], '', 'maxlength="100" aria-label="Job number" data-job-number') . '<div class="form-text small mb-0" data-job-note aria-live="polite"></div></td>'
        . '<td>' . $in('party', (string) $r['party'], '', 'maxlength="150" list="' . ($isDriver ? 'inv-companies' : 'inv-drivers') . '" aria-label="' . ($isDriver ? 'Company' : 'Driver') . '"') . '</td>'
        . '<td>' . $in('customer', (string) $r['customer'], '', 'maxlength="150" aria-label="Customer"') . '</td>'
        . '<td>' . $in('phone', (string) $r['phone'], '', 'maxlength="30" inputmode="tel" aria-label="Phone"') . '</td>'
        . '<td>' . $in('from', (string) $r['from'], '', 'maxlength="150" aria-label="From"') . '</td>'
        . '<td>' . $in('to', (string) $r['to'], '', 'maxlength="150" aria-label="To"') . '</td>'
        . '<td>' . $in('cf', (string) $r['cf'], 'text-end jt-inv-num', 'inputmode="decimal" maxlength="11" data-calc="cf" aria-label="CF"') . '</td>'
        . '<td>' . $in('rate', (string) $r['rate'], 'text-end jt-inv-num', 'inputmode="decimal" maxlength="11" data-calc="rate" aria-label="Rate"') . '</td>'
        . '<td class="text-end text-nowrap" data-fee>0.00</td>'
        . '<td>' . $in('balance', (string) $r['balance'], 'text-end jt-inv-num', 'inputmode="decimal" maxlength="11" data-calc="balance" aria-label="Balance due"') . '</td>'
        . '<td>' . $in('original', (string) ($r['original'] ?? ''), 'text-end jt-inv-num', 'inputmode="decimal" maxlength="11" aria-label="Original"') . '</td>'
        . '<td>' . $in('remarks', (string) $r['remarks'], '', 'maxlength="1000" aria-label="Remarks"') . '</td>'
        . '<td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-line title="Remove this line" aria-label="Remove this line">' . icon('x') . '</button></td>'
        . '</tr>';
};
?>
<div class="jt-page-actions">
<?php $prefill = $prefill ?? []; $fromJob = (int) ($prefill['job_id'] ?? 0); ?>
    <a class="btn btn-outline-secondary" href="<?= e(url($editing ? '/invoices/' . $invoice['id'] : ($fromJob > 0 ? '/jobs/' . $fromJob : ($isDriver ? '/invoices/driver' : '/invoices/company')))) ?>">&laquo; <?= $editing ? 'Back to the invoice' : ($fromJob > 0 ? 'Back to the job' : 'Back') ?></a>
    <p class="text-body-secondary mb-0 me-auto jt-section-note">
        <?php if ($editing): ?>
            Change the lines and amounts of <strong><?= e(InvoiceService::number($invoice)) ?></strong>. Its number and its paid status stay as they are. Company invoices already made from it are not changed.
        <?php else: ?>
            <?php if ($isDriver): ?>Choose the carrier and the driver, then type each <strong>Job #</strong>: the company, customer, phone, from, to and balance are filled from the job (you can still change them). Type the <strong>CF</strong> yourself (it is not copied from the job); the <strong>Rate</strong> is filled from the job when it has one. A job can be on an invoice only once.<?php else: ?>Type a company invoice by hand.<?php endif; ?> The fee of each line is CF x Rate; the total is worked out when you save.
        <?php endif; ?>
    </p>
</div>

<?php
// Why the invoice was not saved (v1.44.0: before this the form came back with the typed lines but without the reason).
$saveErrors = [];
foreach ((array) \App\Core\Session::flashed('errors', []) as $messages) {
    foreach ((array) $messages as $message) {
        $saveErrors[] = (string) $message;
    }
}
if ($saveErrors !== []): ?>
    <div class="alert alert-danger jt-alert" role="alert" data-invoice-errors>
        <div class="fw-semibold mb-1">The invoice was not saved:</div>
        <ul class="mb-0"><?php foreach ($saveErrors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>
<?php if ($editing && ($prefill['added'] ?? '') !== ''): ?>
    <div class="alert alert-info jt-alert" role="status">Job <strong><?= e((string) $prefill['added']) ?></strong> is added as a new line at the bottom. Type its <strong>CF</strong>, check the line, then press <strong>Save changes</strong>. Nothing is saved until then.</div>
<?php endif; ?>
<?php if (($prefill['invoices'] ?? []) !== []): ?>
    <div class="alert alert-danger jt-alert" role="alert">This job is already on <?= e(implode(', ', (array) $prefill['invoices'])) ?>. A job can be on only one <?= InvoiceService::onePerJob() ? 'invoice' : 'carrier invoice' ?>: remove it from that invoice, or cancel (void) that invoice, before you put it on a new one.</div>
<?php endif; ?>
<form method="post" action="<?= e(url($action)) ?>" class="card jt-card" novalidate data-loading data-unsaved data-invoice-form<?= $isDriver ? ' data-job-lookup="' . e(url('/invoices/job-lookup')) . '"' . ($editing ? ' data-invoice-id="' . e((string) $invoice['id']) . '"' : '') : '' ?> data-next-index="<?= e((string) count($rows)) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="type" value="<?= e($type) ?>">
    <div class="card-header bg-transparent fw-semibold"><?= $editing ? e(InvoiceService::number($invoice)) : ($isDriver ? 'New carrier invoice' : 'New company invoice') ?></div>
    <div class="card-body">
        <div class="row g-3">
            <?php if ($isDriver): ?>
                <div class="col-12 col-md-4">
                    <label class="form-label" for="f-carrier">Carrier <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control" id="f-carrier" name="carrier" maxlength="150" list="inv-carriers" value="<?= e($val('carrier', $invoice['carrier'] ?? ($prefill['carrier'] ?? ''))) ?>">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label" for="f-driver">Driver <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control" id="f-driver" name="driver" maxlength="150" list="inv-drivers" value="<?= e($val('driver', $invoice['driver'] ?? ($prefill['driver'] ?? ''))) ?>">
                </div>
            <?php else: ?>
                <div class="col-12 col-md-8">
                    <label class="form-label" for="f-company">Company <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control" id="f-company" name="company" maxlength="100" list="inv-companies" value="<?= e($val('company', $invoice['broker'] ?? '')) ?>">
                </div>
            <?php endif; ?>
            <div class="col-12 col-md-4">
                <label class="form-label" for="f-date">Invoice date</label>
                <input type="date" class="form-control" id="f-date" name="invoice_date" value="<?= e($val('invoice_date', $invoice['invoice_date'] ?? \App\Core\Clock::today())) ?>">
            </div>
        </div>
    </div>

    <div class="card-body border-top">
        <div class="table-responsive">
            <table class="table table-sm align-middle jt-inv-lines">
                <thead>
                    <tr>
                        <th>Job #</th><th><?= $isDriver ? 'Company' : 'Driver' ?></th><th>Customer</th><th>Phone</th><th>From</th><th>To</th>
                        <th class="text-end">CF</th><th class="text-end" title="Up to 4 decimals">Rate</th><th class="text-end" title="CF x Rate">Fee</th><th class="text-end">Bal. Due</th><th class="text-end">Original</th><th>Remarks</th><th><span class="visually-hidden">Remove</span></th>
                    </tr>
                </thead>
                <tbody data-lines>
                    <?php foreach ($rows as $i => $r): ?><?= $line((string) $i, $r) ?><?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <button type="button" class="btn btn-outline-primary btn-sm" data-add-line><?= icon('plus') ?> Add a line</button>
        <span class="form-text ms-2">Up to <?= e((string) InvoiceService::MAX_MANUAL_LINES) ?> lines. An empty line is left out. Amounts may be negative. Fee = CF x Rate (the Rate may have up to 4 decimals).</span>
        <template id="inv-line-template"><?= $line('__i__', ['job_id' => '', 'job_number' => '', 'party' => '', 'customer' => '', 'phone' => '', 'from' => '', 'to' => '', 'cf' => '', 'rate' => '', 'balance' => '', 'original' => '', 'remarks' => '']) ?></template>
    </div>

    <div class="card-body border-top">
        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <label class="form-label" for="f-remarks">Remarks</label>
                <textarea class="form-control" id="f-remarks" name="remarks" rows="4" maxlength="<?= e((string) InvoiceService::MAX_REMARKS) ?>"><?= e($val('remarks', $invoice['remarks'] ?? '')) ?></textarea>
            </div>
            <div class="col-12 col-lg-6">
                <div class="row g-2">
                    <?php foreach (['labor' => ['Labor cost', 'labor'], 'pads' => ['Pads', 'pads'], 'paid' => ['Paid / adjustment', 'paid_amount']] as $name => [$label, $col]): ?>
                        <div class="col-4">
                            <label class="form-label" for="f-<?= e($name) ?>"><?= e($label) ?></label>
                            <input type="text" class="form-control text-end" id="f-<?= e($name) ?>" name="<?= e($name) ?>" inputmode="decimal" maxlength="11" placeholder="0.00" autocomplete="off" data-calc="<?= e($name) ?>"
                                   value="<?= e($val($name, $invoice !== null && (float) $invoice[$col] != 0 ? $plain($invoice[$col]) : '')) ?>">
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="border rounded p-2 mt-3 small" aria-live="polite">
                    <div class="d-flex justify-content-between"><span>Subtotal (Bal. Due total)</span><span data-sum="subtotal">0.00</span></div>
                    <div class="d-flex justify-content-between"><span>CF Pay (CF x Rate total)</span><span data-sum="fee">0.00</span></div>
                    <div class="d-flex justify-content-between fw-semibold border-top pt-1 mt-1"><span>Total Due</span><span data-sum="total">0.00</span></div>
                </div>
                <div class="form-text">Total Due = Subtotal &minus; CF Pay &minus; Labor &minus; Pads + Paid. The server works it out again when you save.</div>
            </div>
        </div>
    </div>
    <div class="card-footer bg-transparent d-flex gap-2">
        <button type="submit" class="btn btn-primary"><?= $editing ? 'Save changes' : 'Save invoice' ?></button>
        <a class="btn btn-outline-secondary" href="<?= e(url($editing ? '/invoices/' . $invoice['id'] : ($fromJob > 0 ? '/jobs/' . $fromJob : ($isDriver ? '/invoices/driver' : '/invoices/company')))) ?>">Cancel</a>
    </div>
</form>

<datalist id="inv-drivers"><?php foreach ($drivers as $n): ?><option value="<?= e($n) ?>"><?php endforeach; ?></datalist>
<datalist id="inv-companies"><?php foreach ($companies as $n): ?><option value="<?= e($n) ?>"><?php endforeach; ?></datalist>
<datalist id="inv-carriers"><?php foreach ($carriers as $n): ?><option value="<?= e($n) ?>"><?php endforeach; ?></datalist>
