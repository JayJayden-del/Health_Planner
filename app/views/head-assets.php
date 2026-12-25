<?php
// 정적 파일(CSS, JS)이 들어있는 public/assets 폴더 경로를 구합니다.
$assetDirectory = dirname(__DIR__, 2) . '/public/assets';
// 개발 자동 새로고침이 켜져 있으면 전체 파일 해시($revision)를, 아니면 null을 담습니다.
$revision = developmentReloadEnabled() ? developmentRevision() : null;
// 파일이 수정될 때마다 ?v=... 값이 바뀌어 브라우저가 옛날 CSS/JS 캐시를 쓰지 않도록 합니다.
// filemtime()은 파일의 마지막 수정 시각(유닉스 타임스탬프)을 반환합니다.
$stylesheetVersion = $revision ?? (string) filemtime($assetDirectory . '/app.css');
$scriptVersion = $revision ?? (string) filemtime($assetDirectory . '/app.js');
?>
<?php /* 짧은 출력 태그('<?='로 시작하는 태그)는 'echo'와 동일하게 HTML에 값을 바로 출력합니다. */ ?>
<link rel="stylesheet" href="assets/app.css?v=<?= escape($stylesheetVersion) ?>">
<script src="assets/app.js?v=<?= escape($scriptVersion) ?>" defer></script>
<?php // 개발 환경($revision이 null이 아닐 때)에서만 자동 새로고침용 메타 태그와 dev-reload.js를 포함합니다. ?>
<?php if ($revision !== null): ?>
    <meta name="health-planner-development-revision" content="<?= escape($revision) ?>">
    <script src="assets/dev-reload.js?v=<?= escape($revision) ?>" defer></script>
<?php endif; ?>
