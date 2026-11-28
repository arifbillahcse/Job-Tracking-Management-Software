<?php
/** @var array<string,string> $values  @var array<int,string> $timezones  @var array<int,string> $pageSizes */
$val = static fn (string $key): string => old_or($key, $values[$key] ?? '');
?>
<div class="row">
    <div class="col-12 col-xl-7">
        <form class="card jt-card" method="post" action="<?= e(url('/settings')) ?>" novalidate data-loading data-unsaved>
            <?= csrf_field() ?>
            <div class="card-header bg-transparent fw-semibold">Application settings</div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="company_name" class="form-label">Company name <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control<?= has_error('company_name') ? ' is-invalid' : '' ?>" id="company_name" name="company_name" value="<?= e($val('company_name')) ?>" maxlength="60" required aria-describedby="company_name-help">
                    <div class="form-text" id="company_name-help">Shown in the menu, page titles and the sign-in page.</div>
                    <?= error_text('company_name') ?>
                </div>

                <div class="mb-3">
                    <label for="ready_threshold_days" class="form-label">Ready-for-delivery limit (days) <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="number" class="form-control<?= has_error('ready_threshold_days') ? ' is-invalid' : '' ?>" id="ready_threshold_days" name="ready_threshold_days" value="<?= e($val('ready_threshold_days')) ?>" min="1" max="365" step="1" required inputmode="numeric" aria-describedby="ready_threshold_days-help">
                    <div class="form-text" id="ready_threshold_days-help">The number of days for the rule below. With the pickup rule, a booked job picked up longer ago than this is in <strong>More Than <?= e($val('ready_threshold_days')) ?> Days</strong>, otherwise <strong>Ready for Delivery</strong>. With the 1st-available-date rule, a job whose date is within this many days of today is Ready, and jobs further away, <strong>or that have already waited longer</strong>, are in <strong>More Than <?= e($val('ready_threshold_days')) ?> Days</strong>. Jobs move between sections automatically and immediately when this changes.</div>
                    <?= error_text('ready_threshold_days') ?>
                </div>

                <div class="mb-3">
                    <label for="section_basis" class="form-label">Count the days from <span class="text-danger" aria-hidden="true">*</span></label>
                    <select class="form-select<?= has_error('section_basis') ? ' is-invalid' : '' ?>" id="section_basis" name="section_basis" required aria-describedby="section_basis-help">
                        <?php foreach (\App\Services\JobBucket::BASES as $key => $label): ?>
                            <option value="<?= e($key) ?>"<?= $val('section_basis') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text" id="section_basis-help"><strong>Pickup date</strong>: a booked job picked up more than the limit ago moves to More Than <?= e($val('ready_threshold_days')) ?> Days; jobs with no pickup date use their 1st available date. <strong>1st available date</strong>: the original rule (see above).</div>
                    <?= error_text('section_basis') ?>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-sm-4">
                        <label for="currency_symbol" class="form-label">Currency symbol <span class="text-danger" aria-hidden="true">*</span></label>
                        <input type="text" class="form-control<?= has_error('currency_symbol') ? ' is-invalid' : '' ?>" id="currency_symbol" name="currency_symbol" value="<?= e($val('currency_symbol')) ?>" maxlength="3" required>
                        <?= error_text('currency_symbol') ?>
                    </div>
                    <div class="col-12 col-sm-8">
                        <label for="page_size" class="form-label">Rows per page <span class="text-danger" aria-hidden="true">*</span></label>
                        <select class="form-select<?= has_error('page_size') ? ' is-invalid' : '' ?>" id="page_size" name="page_size" required>
                            <?php foreach ($pageSizes as $size): ?>
                                <option value="<?= e($size) ?>"<?= $val('page_size') === $size ? ' selected' : '' ?>><?= e($size) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= error_text('page_size') ?>
                    </div>
                </div>

                <div class="mb-0">
                    <label for="timezone" class="form-label">Business time zone <span class="text-danger" aria-hidden="true">*</span></label>
                    <select class="form-select<?= has_error('timezone') ? ' is-invalid' : '' ?>" id="timezone" name="timezone" required aria-describedby="timezone-help">
                        <?php foreach ($timezones as $zone): ?>
                            <option value="<?= e($zone) ?>"<?= $val('timezone') === $zone ? ' selected' : '' ?>><?= e($zone) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text" id="timezone-help">Decides what "today" means for sections, overdue flags and displayed times.</div>
                    <?= error_text('timezone') ?>
                </div>
            </div>
            <div class="card-body border-top">
                <div class="fw-semibold mb-2">Company details on printed statements</div>
                <p class="form-text mt-0">Printed at the top of the Carrier Statement, under the company name. All optional; an empty line is not printed. The logo is uploaded in the box on the right.</p>
                <?php foreach (\App\Services\CompanyProfile::FIELDS as $key => [$label, $max]): ?>
                    <div class="mb-3">
                        <label for="<?= e($key) ?>" class="form-label"><?= e($label) ?></label>
                        <input type="text" class="form-control<?= has_error($key) ? ' is-invalid' : '' ?>" id="<?= e($key) ?>" name="<?= e($key) ?>" maxlength="<?= e($max) ?>" value="<?= e($val($key)) ?>">
                        <?= error_text($key) ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="card-body border-top">
                <div class="fw-semibold mb-2">Tracking buttons</div>
                <p class="form-text mt-0">Two orange buttons at the top of every page. Each opens its address in a new tab. Leave an address empty to hide its button.</p>
                <div class="mb-3">
                    <label for="tracking_driver_url" class="form-label">Driver Tracking address</label>
                    <input type="url" class="form-control<?= has_error('tracking_driver_url') ? ' is-invalid' : '' ?>" id="tracking_driver_url" name="tracking_driver_url" maxlength="300" value="<?= e($val('tracking_driver_url')) ?>" placeholder="https://...">
                    <?= error_text('tracking_driver_url') ?>
                </div>
                <div class="mb-3">
                    <label for="tracking_job_url" class="form-label">Job Tracking address</label>
                    <input type="url" class="form-control<?= has_error('tracking_job_url') ? ' is-invalid' : '' ?>" id="tracking_job_url" name="tracking_job_url" maxlength="300" value="<?= e($val('tracking_job_url')) ?>" placeholder="https://...">
                    <?= error_text('tracking_job_url') ?>
                </div>
            </div>
            <div class="card-body border-top">
                <label for="carriers" class="form-label">Carriers</label>
                <textarea class="form-control<?= has_error('carriers') ? ' is-invalid' : '' ?>" id="carriers" name="carriers" rows="6" aria-describedby="carriers-help"><?= e($val('carriers')) ?></textarea>
                <div class="form-text" id="carriers-help">One carrier per line (a foreman can be listed too). While the list is empty nothing is required. Once it has names, a job needs one of them to be moved to Stage (or straight to In Transit), and the carrier is picked from this list. Renaming a carrier here does not rename it on jobs that already have it.</div>
                <?= error_text('carriers') ?>
            </div>
            <?= \App\Core\View::partial('settings/_storage_fields', ['values' => $values, 'val' => $val]) ?>
            <div class="card-footer bg-transparent d-flex gap-2">
                <button type="submit" class="btn btn-primary">Save settings</button>
                <a class="btn btn-outline-secondary" href="<?= e(url('/settings')) ?>">Reset</a>
            </div>
        </form>
    </div>
    <div class="col-12 col-xl-5 mt-3 mt-xl-0">
        <?php $logo = \App\Services\CompanyProfile::logoUrl(); ?>
        <div class="card jt-card mb-3">
            <div class="card-header bg-transparent fw-semibold">Company logo</div>
            <div class="card-body">
                <?php if ($logo !== ''): ?>
                    <img class="jt-stmt-logo mb-3 d-block" src="<?= e($logo) ?>" alt="Current company logo">
                <?php else: ?>
                    <p class="text-body-secondary small">No logo yet. Statements and invoices print the company name only.</p>
                <?php endif; ?>
                <form method="post" action="<?= e(url('/settings/logo')) ?>" enctype="multipart/form-data" data-loading>
                    <?= csrf_field() ?>
                    <label for="logo" class="form-label">Upload a logo</label>
                    <input type="file" class="form-control" id="logo" name="logo" accept="image/png,image/jpeg" required aria-describedby="logo-help">
                    <div class="form-text" id="logo-help">PNG or JPG, under 1 MB. A transparent PNG about 300 to 600 pixels wide prints best. It replaces the current logo.</div>
                    <button type="submit" class="btn btn-primary mt-2">Upload logo</button>
                </form>
                <?php if (\App\Services\CompanyLogo::path() !== null): ?>
                    <form method="post" action="<?= e(url('/settings/logo/remove')) ?>" class="mt-2">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-danger btn-sm" data-confirm="Remove the logo?">Remove logo</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <div class="card jt-card">
            <div class="card-header bg-transparent fw-semibold d-flex align-items-center gap-2"><?= icon('info') ?> Good to know</div>
            <div class="card-body small text-body-secondary">
                <ul class="mb-0 ps-3">
                    <li>Every change is recorded in the <?= can('audit.view') ? '<a href="' . e(url('/audit')) . '">audit log</a>' : 'audit log' ?> with the old and new value.</li>
                    <li>Session length, sign-in lockout and password rules are server configuration (<code>.env</code>), not settings, so a mistake here cannot lock people out.</li>
                    <li>Storage fees are calculated automatically from the storage fee settings (rate, days, month rule). A fee typed on a job always wins over the calculation.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
