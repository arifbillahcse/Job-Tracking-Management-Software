<?php
/**
 * The Notices page (notices.manage): the notices on the Notice Board, by tab.
 * @var string $show  @var array<int,array<string,mixed>> $notices  @var array<string,int> $counts
 */
use App\Services\NoticeService;
?>
<div class="jt-page-actions">
    <p class="text-body-secondary mb-0 me-auto jt-section-note">Live notices are shown on everyone's <strong>Dashboard</strong>. An <strong>Urgent</strong> one is also a red banner at the top of every page until each person presses <em>Got it</em>. A notice with a <strong>Show until</strong> date leaves the board after that day. Archived notices are kept and can be restored.</p>
    <a class="btn btn-primary" href="<?= e(url('/notices/create')) ?>"><?= icon('plus') ?> New notice</a>
</div>

<ul class="nav nav-tabs mb-3">
    <?php foreach (NoticeService::VIEWS as $key => $label): ?>
        <li class="nav-item"><a class="nav-link<?= $show === $key ? ' active' : '' ?>"<?= $show === $key ? ' aria-current="page"' : '' ?> href="<?= e($key === 'live' ? url('/notices') : list_url('/notices', ['show' => $key])) ?>"><?= e($label) ?> <span class="badge text-bg-light border"><?= e($counts[$key]) ?></span></a></li>
    <?php endforeach; ?>
</ul>

<?php if ($notices === []): ?>
    <div class="card jt-card">
        <?= \App\Core\View::partial('partials/empty-state', [
            'emptyIcon' => 'bell',
            'heading' => $show === 'live' ? 'No notices on the board' : 'Nothing here',
            'message' => $show === 'live' ? 'Post a notice to show it on everyone\'s dashboard.' : ($show === 'expired' ? 'Notices whose Show until date has passed appear here.' : 'Archived notices appear here and can be restored.'),
        ] + ($show === 'live' ? ['actionUrl' => '/notices/create', 'actionLabel' => 'New notice', 'actionIcon' => 'plus'] : [])) ?>
    </div>
<?php else: ?>
    <div class="card jt-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0 jt-table table-cards">
                <thead>
                <tr>
                    <th scope="col">Notice</th><th scope="col">Priority</th><th scope="col">Show until</th><th scope="col">Posted</th>
                    <th scope="col"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($notices as $n): ?>
                    <tr>
                        <td data-label="Notice"><strong><?= e($n['title']) ?></strong><?= (int) $n['pinned'] === 1 ? ' <span class="badge text-bg-dark">Pinned</span>' : '' ?>
                            <?php if (($n['message'] ?? '') !== ''): ?><div class="jt-subtle jt-notice-preview"><?= e(mb_strimwidth((string) $n['message'], 0, 140, '…')) ?></div><?php endif; ?></td>
                        <td data-label="Priority"><span class="badge jt-notice-badge-<?= e($n['priority']) ?>"><?= e(NoticeService::PRIORITIES[$n['priority']] ?? $n['priority']) ?></span></td>
                        <td data-label="Show until"><?= e($n['show_until'] !== null ? fmt_date($n['show_until']) : 'Until archived') ?></td>
                        <td data-label="Posted"><?= e(fmt_datetime($n['created_at'])) ?><div class="jt-subtle">by <?= e($n['created_by_name'] ?? '—') ?></div></td>
                        <td class="text-md-end text-nowrap">
                            <?php if ($n['archived_at'] === null): ?>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/notices/' . $n['id'] . '/edit')) ?>">Edit</a>
                                <form class="d-inline" method="post" action="<?= e(url('/notices/' . $n['id'] . '/archive')) ?>" data-loading><?= csrf_field() ?><button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Archive this notice? It leaves the board and is kept under Archived.">Archive</button></form>
                            <?php else: ?>
                                <form class="d-inline" method="post" action="<?= e(url('/notices/' . $n['id'] . '/restore')) ?>" data-loading><?= csrf_field() ?><button type="submit" class="btn btn-sm btn-outline-primary"><?= icon('rotate-ccw') ?> Restore</button></form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
