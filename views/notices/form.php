<?php
/**
 * @var array<string,mixed>|null $notice  @var string $action
 */
use App\Services\NoticeService;

$val = static fn (string $key, string $fallback = ''): string => old_or($key, (string) ($notice[$key] ?? $fallback));
$pinned = $notice === null ? old_or('pinned', '') === '1' : old_or('pinned', (string) (int) $notice['pinned']) === '1';
?>
<div class="row">
    <div class="col-12 col-xl-7">
        <form class="card jt-card" method="post" action="<?= e(url($action)) ?>" novalidate data-loading data-unsaved>
            <?= csrf_field() ?>
            <div class="card-header bg-transparent fw-semibold"><?= $notice === null ? 'New notice' : 'Edit notice' ?></div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="title" class="form-label">Title <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control<?= has_error('title') ? ' is-invalid' : '' ?>" id="title" name="title" value="<?= e($val('title')) ?>" maxlength="<?= NoticeService::TITLE_MAX ?>" required placeholder="For example: Warehouse closed on Friday">
                    <?= error_text('title') ?>
                </div>
                <div class="mb-3">
                    <label for="message" class="form-label">Message <span class="text-body-secondary fw-normal">(optional)</span></label>
                    <textarea class="form-control<?= has_error('message') ? ' is-invalid' : '' ?>" id="message" name="message" rows="5" maxlength="<?= NoticeService::MESSAGE_MAX ?>"><?= e($val('message')) ?></textarea>
                    <div class="form-text">Up to <?= NoticeService::MESSAGE_MAX ?> characters. Line breaks are kept.</div>
                    <?= error_text('message') ?>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="priority" class="form-label">Priority</label>
                        <select class="form-select<?= has_error('priority') ? ' is-invalid' : '' ?>" id="priority" name="priority" aria-describedby="priority-help">
                            <?php foreach (NoticeService::PRIORITIES as $key => $label): ?>
                                <option value="<?= e($key) ?>"<?= $val('priority', 'info') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" id="priority-help">Urgent is also shown as a red banner on every page until each person presses <em>Got it</em>.</div>
                        <?= error_text('priority') ?>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="show_until" class="form-label">Show until <span class="text-body-secondary fw-normal">(optional)</span></label>
                        <input type="date" class="form-control<?= has_error('show_until') ? ' is-invalid' : '' ?>" id="show_until" name="show_until" value="<?= e($val('show_until')) ?>">
                        <div class="form-text">Leave empty to keep it until you archive it. It leaves the board after this day.</div>
                        <?= error_text('show_until') ?>
                    </div>
                </div>
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" id="pinned" name="pinned" value="1"<?= $pinned ? ' checked' : '' ?>>
                    <label class="form-check-label" for="pinned">Pin to the top of the board</label>
                </div>
            </div>
            <div class="card-footer bg-transparent d-flex gap-2">
                <a class="btn btn-outline-secondary" href="<?= e(url('/notices')) ?>">Cancel</a>
                <button type="submit" class="btn btn-primary"><?= $notice === null ? 'Post notice' : 'Save changes' ?></button>
            </div>
        </form>
        <?php if ($notice !== null && $notice['archived_at'] === null): ?>
            <form class="mt-3" method="post" action="<?= e(url('/notices/' . $notice['id'] . '/archive')) ?>" data-loading>
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger" data-confirm="Archive this notice? It leaves the board and is kept under Archived.">Archive this notice</button>
            </form>
        <?php endif; ?>
    </div>
</div>
