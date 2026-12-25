<?php
$assetDirectory = dirname(__DIR__, 2) . '/public/assets';
$revision = developmentReloadEnabled() ? developmentRevision() : null;
$stylesheetVersion = $revision ?? (string) filemtime($assetDirectory . '/app.css');
$scriptVersion = $revision ?? (string) filemtime($assetDirectory . '/app.js');
?>
<link rel="stylesheet" href="assets/app.css?v=<?= escape($stylesheetVersion) ?>">
<script src="assets/app.js?v=<?= escape($scriptVersion) ?>" defer></script>
<?php if ($revision !== null): ?>
    <meta name="health-planner-development-revision" content="<?= escape($revision) ?>">
    <script src="assets/dev-reload.js?v=<?= escape($revision) ?>" defer></script>
<?php endif; ?>
