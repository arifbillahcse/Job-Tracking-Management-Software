<?php
/**
 * Carriers (the carrier companies, with their details).
 * @var string $q  @var array<int,array<string,mixed>> $carriers  @var array<int,array{carrier:string,jobs:int}> $unlinked
 */
?>
<div class="jt-page-actions">
    <p class="text-body-secondary mb-0 me-auto jt-section-note">One list for carriers and companies (they are the same). A name here is a job's <strong>Carrier</strong> (matched by name, letter case ignored) and the <strong>Company</strong> on invoices. This is the list the Carrier box offers on a job; a carrier typed on a job is added here. Keep its address, city, phone, US DOT and MC number.</p>
    <a class="btn btn-primary" href="<?= e(url('/carriers/create')) ?>"><?= icon('plus') ?> New carrier / company</a>
</div>

<div class="card jt-card mb-3">
    <div class="card-body">
        <form method="get" action="<?= e(url('/carriers')) ?>" class="d-flex flex-wrap gap-2 align-items-end">
            <div class="flex-grow-1">
                <label class="form-label" for="co-q">Search</label>
                <input type="text" class="form-control" id="co-q" name="q" maxlength="100" placeholder="Name, address, city, phone, DOT or MC" value="<?= e($q) ?>">
            </div>
            <button type="submit" class="btn btn-primary">Search</button>
            <a class="btn btn-outline-secondary" href="<?= e(url('/carriers')) ?>">Clear</a>
        </form>
    </div>
</div>

<?php if ($carriers === []): ?>
    <div class="card jt-card mb-3">
        <?= \App\Core\View::partial('partials/empty-state', [
            'emptyIcon' => 'users', 'heading' => $q === '' ? 'No carriers yet' : 'No carrier matches', 'message' => $q === '' ? 'Add a carrier to keep its phone, address, DOT and MC number.' : 'Try another search.',
            'actionUrl' => '/carriers/create', 'actionLabel' => 'New carrier', 'actionIcon' => 'plus',
        ]) ?>
    </div>
<?php else: ?>
    <div class="card jt-card mb-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 jt-table table-cards">
                <thead>
                <tr>
                    <th scope="col">Name</th><th scope="col">Address</th><th scope="col">City</th><th scope="col">Phone</th><th scope="col">US DOT</th><th scope="col">MC</th>
                    <th scope="col" class="text-md-end">Jobs</th><th scope="col"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($carriers as $c): ?>
                    <tr>
                        <td data-label="Name"><strong><?= e($c['name']) ?></strong></td>
                        <td data-label="Address"><?= e((string) ($c['address'] ?? '')) ?: '—' ?></td>
                        <td data-label="City"><?= e((string) ($c['city'] ?? '')) ?: '—' ?></td>
                        <td data-label="Phone"><?= tel_link($c['phone']) ?></td>
                        <td data-label="US DOT"><?= e($c['dot_number'] ?: '—') ?></td>
                        <td data-label="MC"><?= e($c['mc_number'] ?: '—') ?></td>
                        <td data-label="Jobs" class="text-md-end"><?= (int) $c['job_count'] > 0 ? '<a href="' . e(list_url('/jobs', ['carrier_id' => $c['id']])) . '" title="Show these jobs">' . e($c['job_count']) . '</a>' : e($c['job_count']) ?></td>
                        <td class="text-md-end text-nowrap"><?php if (can('invoices.view')): ?><a class="btn btn-sm btn-outline-secondary me-1" href="<?= e(list_url('/invoices', ['company' => $c['name']])) ?>" title="Invoices of this carrier / company">Invoices</a><?php endif; ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/carriers/' . $c['id'] . '/edit')) ?>">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php if ($unlinked !== []): ?>
    <div class="card jt-card">
        <div class="card-header bg-transparent fw-semibold">Carriers on jobs that are not in the list</div>
        <div class="card-body">
            <p class="form-text mt-0">These names are on jobs but are not in the list yet. Add them to keep their phone, address, DOT and MC number.</p>
            <ul class="list-unstyled mb-0">
                <?php foreach ($unlinked as $u): ?>
                    <li class="d-flex flex-wrap gap-2 align-items-center mb-1">
                        <span><?= e($u['carrier']) ?></span><span class="text-body-secondary small"><?= e($u['jobs']) ?> job<?= $u['jobs'] === 1 ? '' : 's' ?></span>
                        <a class="btn btn-sm btn-outline-primary" href="<?= e(list_url('/carriers/create', ['name' => $u['carrier']])) ?>">Add to the list</a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>
