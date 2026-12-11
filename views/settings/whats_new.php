<?php
/**
 * v1.66.0 (temporary): the changelog for administrators, shown until the date in Settings.
 * @var array<int,array{version:string,title:string,html:string}> $versions  @var string $until
 */
$open = 15;
$card = static function (array $v, bool $current): string {
    return '<article class="card jt-card mb-3 jt-changelog" id="v' . e(str_replace('.', '-', $v['version'])) . '">'
        . '<div class="card-header bg-transparent d-flex flex-wrap align-items-center gap-2"><h2 class="fw-semibold">Version ' . e($v['version']) . '</h2>'
        . ($current ? '<span class="badge text-bg-success">Installed now</span>' : '')
        . ($v['title'] !== '' ? '<span class="text-body-secondary">' . e($v['title']) . '</span>' : '') . '</div>'
        . '<div class="card-body">' . $v['html'] . '</div></article>';
};
?>
<div class="alert alert-info d-flex flex-wrap gap-2 align-items-center">
    <span>Every change made to the app, newest first. This page is temporary: it is shown until <strong><?= e(fmt_date($until)) ?></strong> (Settings).</span>
</div>
<?php if ($versions === []): ?>
    <p class="text-body-secondary">The list of changes is not available on this server.</p>
<?php else: ?>
    <?php foreach (array_slice($versions, 0, $open) as $v): ?>
        <?= $card($v, $v['version'] === app_version()) ?>
    <?php endforeach; ?>
    <?php if (count($versions) > $open): ?>
        <details class="mb-4">
            <summary class="btn btn-outline-secondary mb-3">Show older versions (<?= e((string) (count($versions) - $open)) ?>)</summary>
            <?php foreach (array_slice($versions, $open) as $v): ?>
                <?= $card($v, $v['version'] === app_version()) ?>
            <?php endforeach; ?>
        </details>
    <?php endif; ?>
<?php endif; ?>
