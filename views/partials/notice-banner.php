<?php
/** Urgent notices (v1.73.0) at the top of every page, until this person presses "Got it". */
if (!can('dashboard.view')) {
    return;
}
$banners = \App\Services\NoticeService::bannerFor(\App\Core\Auth::id());
$here = \App\Core\Request::current()?->pathWithQuery() ?? '/dashboard';
foreach ($banners as $b): ?>
    <div class="alert alert-danger jt-notice-banner d-flex flex-wrap gap-2 align-items-start" role="alert">
        <?= icon('alert-triangle') ?>
        <div class="flex-grow-1"><strong><?= e($b['title']) ?></strong><?php if (($b['message'] ?? '') !== ''): ?><div class="jt-notice-text"><?= nl2br(e((string) $b['message'])) ?></div><?php endif; ?></div>
        <form method="post" action="<?= e(url('/notices/' . $b['id'] . '/dismiss')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="back" value="<?= e($here) ?>">
            <button type="submit" class="btn btn-sm btn-outline-danger">Got it</button>
        </form>
    </div>
<?php endforeach;
