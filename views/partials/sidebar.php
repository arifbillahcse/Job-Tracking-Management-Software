<?php
$logo = \App\Services\CompanyProfile::logoUrl();
$brand = $logo !== ''
    ? '<img class="jt-brand-logo" src="' . e($logo) . '" alt="' . e(app_name()) . '">'
    : icon('truck') . ' <span>' . e(app_name()) . '</span>';
$current = \App\Core\Request::current()?->path() ?? '/';
$items = array_filter(
    (array) \App\Core\Config::get('navigation', []),
    static fn (array $item): bool => $item['permission'] === null || can($item['permission'])
);
// An invoice's own page (view, edit, new) lights up the menu item of its kind (Invoice / Driver or Invoice / Company).
$navPath = $current;
if (preg_match('#^/invoices/(\d+)(?:/edit)?$#', $current, $m) === 1) {
    $iv = \App\Services\InvoiceService::find((int) $m[1]);
    $navPath = $iv !== null && $iv['type'] === 'CI' ? '/invoices/company' : '/invoices/driver';
} elseif ($current === '/invoices/new') {
    $navPath = (\App\Core\Request::current()?->queryStr('type') ?? '') === 'CI' ? '/invoices/company' : '/invoices/driver';
}
?>
<aside class="jt-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="sidebar" aria-labelledby="sidebarLabel">
    <div class="offcanvas-header d-lg-none">
        <span class="jt-brand" id="sidebarLabel"><?= $brand ?></span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close menu"></button>
    </div>
    <div class="offcanvas-body flex-column p-0">
        <a class="jt-brand d-none d-lg-flex" href="<?= e(url('/dashboard')) ?>"><?= $brand ?></a>
        <nav class="jt-nav" aria-label="Main">
            <?php $lastGroup = null; foreach ($items as $item):
                if (($item['group'] ?? null) !== $lastGroup && isset($item['group'])): ?>
                    <div class="jt-nav-heading"><?= e($item['group']) ?></div>
                <?php endif;
                $lastGroup = $item['group'] ?? null;
                // Items sharing a path prefix (/jobs vs /jobs/ready) declare an explicit match pattern.
                $active = isset($item['match'])
                    ? preg_match($item['match'], $navPath) === 1
                    : $current === $item['path'] || str_starts_with($current, rtrim($item['path'], '/') . '/');
                ?>
                <a class="jt-nav-link<?= $active ? ' active' : '' ?>" href="<?= e(url($item['path'])) ?>"<?= $active ? ' aria-current="page"' : '' ?>>
                    <?= icon($item['icon']) ?> <span><?= e($item['label'] === 'More Than 30 Days' ? \App\Services\JobBucket::label('later') : $item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
</aside>
