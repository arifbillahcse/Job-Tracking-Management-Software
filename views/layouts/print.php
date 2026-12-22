<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e(($title ?? 'Print') . ' · ' . app_name()) ?></title>
<?= \App\Core\View::partial('partials/head-assets') ?>
</head>
<body class="jt-print-body">
<?= $content ?>
<?php /* v1.81.2: app.js runs the Print button and ?print=1 (it was missing here, so the button did nothing) */ ?>
<?= \App\Core\View::partial('partials/foot-scripts') ?>
</body>
</html>
