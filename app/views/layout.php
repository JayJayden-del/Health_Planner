<?php
// ============================================================================
// 로그인 후 공통 페이지 레이아웃 템플릿
// 상단 헤더(로고·메뉴·로그아웃), 상단 배너·오늘 칼로리 합계, 알림 메시지,
// 그리고 하단 본문(문의사항 inquiries.php 또는 식사/운동 ledger.php)을 조합합니다.
// ============================================================================
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f8f5ee">
    <title><?= escape($pageTitle) ?> · Health Planner</title>
    <?php // 스타일시트·스크립트·개발 자동 새로고침 태그 포함 ?>
    <?php require __DIR__ . '/head-assets.php'; ?>
</head>
<?php // 운동 페이지일 때는 CSS 강조 색상을 녹색 계열로 바꾸기 위해 'page-exercise' 클래스를 붙입니다. ?>
<body class="<?= $page === 'exercise' ? 'page-exercise' : '' ?>">
    <a class="skip-link" href="#main">본문으로 건너뛰기</a>
    <header class="site-header">
        <div class="shell header-row">
            <a class="brand" href="./" aria-label="Health Planner 홈">
                <span class="brand-mark" aria-hidden="true"></span>
                <span>Health Planner<span class="brand-period" aria-hidden="true">.</span></span>
            </a>
            <nav aria-label="주 메뉴">
                <?php // $pages 배열(['food' => ['식사 기록', './'], ...])을 순회해 메뉴 링크를 생성합니다. ?>
                <?php foreach ($pages as $key => [$label, $url]): ?>
                    <?php // 현재 보고 있는 메뉴($key === $page)에는 aria-current="page"를 붙여 밑줄 강조를 표시합니다. ?>
                    <a href="<?= escape($url) ?>"<?= $key === $page ? ' aria-current="page"' : '' ?>><?= escape($label) ?></a>
                <?php endforeach; ?>
            </nav>
            <?php // 로그아웃은 상태를 바꾸는 동작이므로 링크(GET)가 아니라 CSRF 토큰이 포함된 POST 폼으로 처리합니다. ?>
            <form class="account-control" action="?page=logout" method="post">
                <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                <span class="account-name"><?= escape($user['username']) ?></span>
                <button type="submit">로그아웃</button>
            </form>
        </div>
    </header>

    <main id="main" class="shell main" tabindex="-1">
        <?php // 문의사항 페이지 상단 헤더 ?>
        <?php if ($page === 'inquiries'): ?>
            <section class="board-intro" aria-labelledby="page-title">
                <div>
                    <h1 id="page-title">문의사항</h1>
                    <p class="hero-copy">궁금한 점이나 사용하면서 불편했던 점을 남겨 주세요.</p>
                </div>
                <a class="jump-link" href="#new-inquiry">문의 작성 <span aria-hidden="true">↓</span></a>
            </section>
        <?php // 식사 기록 또는 운동 기록 페이지 상단 배너 + 오늘 칼로리 합계 ?>
        <?php else: ?>
            <?php $foodPage = $page === 'food'; ?>
            <section class="hero" aria-labelledby="page-title">
                <div class="hero-intro">
                    <time class="hero-date" datetime="<?= escape($today) ?>"><?= escape($dateLabel) ?></time>
                    <h1 id="page-title"><?= $foodPage ? '오늘의 식사' : '오늘의 운동' ?></h1>
                    <p class="hero-copy"><?= $foodPage ? '먹은 음식과 양을 적고, 오늘 얼마나 섭취했는지 확인해 보세요.' : '운동한 시간과 체중을 입력해, 오늘 얼마나 소모했는지 확인해 보세요.' ?></p>
                    <a class="jump-link" href="#new-entry"><?= $foodPage ? '음식 기록하기' : '운동 기록하기' ?> <span aria-hidden="true">↓</span></a>
                </div>
                <div class="hero-photo">
                    <?php // 식사/운동 화면에 맞춰 서로 다른 대표 사진을 표시합니다. ?>
                    <img src="assets/images/<?= $foodPage ? 'meal-journal.jpg' : 'movement-journal.jpg' ?>" alt="" width="1200" height="667" fetchpriority="high">
                </div>
            </section>

            <dl class="hero-totals" aria-label="오늘의 칼로리 합계">
                <div class="metric">
                    <dt><span class="metric-dot dot-food" aria-hidden="true"></span>오늘 섭취한 칼로리</dt>
                    <?php // DB 연결 성공 시 number_format()으로 천 단위 쉼표를 붙여 출력하고, 실패 시 '—'를 표시합니다. ?>
                    <dd><?= $databaseReady ? number_format($foodTotal) : '—' ?> <small>kcal</small></dd>
                </div>
                <div class="metric">
                    <dt><span class="metric-dot dot-exercise" aria-hidden="true"></span>예상 운동 소모량</dt>
                    <dd><?= $databaseReady ? number_format($exerciseTotal) : '—' ?> <small>kcal</small></dd>
                </div>
            </dl>
        <?php endif; ?>

        <?php // 오류 메시지($error)가 있으면 빨간 경고, 없고 성공 알림($notice)이 있으면 초록 상태 메시지를 출력합니다. ?>
        <?php if ($error !== ''): ?>
            <p class="message message-error" role="alert"><?= escape($error) ?></p>
        <?php elseif ($notice !== ''): ?>
            <p class="message" role="status"><?= escape($notice) ?></p>
        <?php endif; ?>

        <?php // 현재 페이지에 맞는 본문 하위 템플릿(inquiries.php 또는 ledger.php)을 끼워 넣습니다. ?>
        <?php require __DIR__ . ($page === 'inquiries' ? '/inquiries.php' : '/ledger.php'); ?>
    </main>
</body>
</html>
