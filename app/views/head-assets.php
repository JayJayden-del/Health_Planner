<?php
// CSS/JS 파일 수정 시각(또는 개발 리비전 해시)을 쿼리 문자열에 붙여 캐시 무효화를 처리한다.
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
