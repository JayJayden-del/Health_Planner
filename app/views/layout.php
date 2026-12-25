<?php // 공통 페이지 레이아웃: 상단 헤더(네비게이션·로그아웃), 오늘 칼로리 요약, 본문(일지 또는 문의)을 조합한다. ?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f8f5ee">
    <title><?= escape($pageTitle) ?> · Health Planner</title>
    <?php require __DIR__ . '/head-assets.php'; ?>
</head>
<body class="<?= $page === 'exercise' ? 'page-exercise' : '' ?>">
    <a class="skip-link" href="#main">본문으로 건너뛰기</a>
    <header class="site-header">
        <div class="shell header-row">
            <a class="brand" href="./" aria-label="Health Planner 홈">
                <span class="brand-mark" aria-hidden="true"></span>
                <span>Health Planner<span class="brand-period" aria-hidden="true">.</span></span>
            </a>
            <nav aria-label="주 메뉴">
                <?php foreach ($pages as $key => [$label, $url]): ?>
                    <a href="<?= escape($url) ?>"<?= $key === $page ? ' aria-current="page"' : '' ?>><?= escape($label) ?></a>
                <?php endforeach; ?>
            </nav>
            <form class="account-control" action="?page=logout" method="post">
                <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                <span class="account-name"><?= escape($user['username']) ?></span>
                <button type="submit">로그아웃</button>
            </form>
        </div>
    </header>

    <main id="main" class="shell main" tabindex="-1">
        <?php if ($page === 'inquiries'): ?>
            <section class="board-intro" aria-labelledby="page-title">
                <div>
                    <h1 id="page-title">문의사항</h1>
                    <p class="hero-copy">궁금한 점이나 사용하면서 불편했던 점을 남겨 주세요.</p>
                </div>
                <a class="jump-link" href="#new-inquiry">문의 작성 <span aria-hidden="true">↓</span></a>
            </section>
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
                    <img src="assets/images/<?= $foodPage ? 'meal-journal.jpg' : 'movement-journal.jpg' ?>" alt="" width="1200" height="667" fetchpriority="high">
                </div>
            </section>

            <dl class="hero-totals" aria-label="오늘의 칼로리 합계">
                <div class="metric">
                    <dt><span class="metric-dot dot-food" aria-hidden="true"></span>오늘 섭취한 칼로리</dt>
                    <dd><?= $databaseReady ? number_format($foodTotal) : '—' ?> <small>kcal</small></dd>
                </div>
                <div class="metric">
                    <dt><span class="metric-dot dot-exercise" aria-hidden="true"></span>예상 운동 소모량</dt>
                    <dd><?= $databaseReady ? number_format($exerciseTotal) : '—' ?> <small>kcal</small></dd>
                </div>
            </dl>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <p class="message message-error" role="alert"><?= escape($error) ?></p>
        <?php elseif ($notice !== ''): ?>
            <p class="message" role="status"><?= escape($notice) ?></p>
        <?php endif; ?>

        <?php require __DIR__ . ($page === 'inquiries' ? '/inquiries.php' : '/ledger.php'); ?>
    </main>
</body>
</html>
