<?php
// 회원가입(1: 이메일 → 2: 인증 코드 → 3: 아이디·비밀번호)과 로그인 화면을 렌더링한다.
$isSignup = $authMode === 'signup';
$title = $isSignup ? '회원가입' : '로그인';
$pendingSignup = $canAuthenticate && $isSignup ? ($_SESSION['signup'] ?? null) : null;
// 3단계(인증 완료) 세션이 만료되었으면 1단계부터 다시 시작하도록 정리한다.
if ($pendingSignup !== null && !empty($pendingSignup['verified']) && ($pendingSignup['expires'] ?? 0) <= time()) {
    unset($_SESSION['signup']);
    $pendingSignup = null;
}
$signupStep = !$isSignup ? 0 : ($pendingSignup === null ? 1 : (empty($pendingSignup['verified']) ? 2 : 3));
$signupStepLabels = [
    1 => '1 / 3 · 이메일 입력',
    2 => '2 / 3 · 인증 코드 확인',
    3 => '3 / 3 · 아이디·비밀번호 설정',
];
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f8f5ee">
    <title><?= escape($title) ?> · Health Planner</title>
    <?php require __DIR__ . '/head-assets.php'; ?>
</head>
<body>
    <header class="site-header">
        <div class="shell header-row">
            <a class="brand" href="./" aria-label="Health Planner 홈">
                <span class="brand-mark" aria-hidden="true"></span>
                <span>Health Planner<span class="brand-period" aria-hidden="true">.</span></span>
            </a>
        </div>
    </header>
    <main class="shell auth-main">
        <div class="auth-photo"><img src="assets/images/meal-journal.jpg" width="1200" height="667" alt=""></div>
        <section class="panel auth-panel" aria-labelledby="auth-title">
            <?php if ($canAuthenticate && $isSignup): ?>
                <p class="auth-step"><?= escape($signupStepLabels[$signupStep]) ?></p>
            <?php endif; ?>
            <h1 id="auth-title"><?= escape($title) ?></h1>
            <?php if ($authError !== ''): ?>
                <p class="message message-error" role="alert"><?= escape($authError) ?></p>
            <?php endif; ?>
            <?php if ($canAuthenticate): ?>
                <?php if ($signupStep === 3): ?>
                    <p class="hero-copy"><strong><?= escape($pendingSignup['address']) ?></strong> 인증을 완료했습니다. 사용할 아이디와 비밀번호를 설정해 주세요.</p>
                    <form class="entry-form" method="post" action="?page=signup">
                        <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                        <input type="hidden" name="intent" value="complete-signup">
                        <label class="field">
                            <span>아이디</span>
                            <input type="text" name="username" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" minlength="3" maxlength="24" pattern="[A-Za-z0-9][A-Za-z0-9_-]{2,23}" aria-describedby="username-hint" value="<?= escape(input($fields, 'username')) ?>" required>
                        </label>
                        <p class="field-hint" id="username-hint">영문 또는 숫자로 시작하는 3~24자 (영문, 숫자, _, -)</p>
                        <label class="field">
                            <span>비밀번호</span>
                            <input type="password" name="password" autocomplete="new-password" minlength="12" aria-describedby="password-hint" required>
                        </label>
                        <p class="field-hint" id="password-hint">비밀번호는 12자 이상이어야 합니다.</p>
                        <label class="field">
                            <span>비밀번호 확인</span>
                            <input type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required>
                        </label>
                        <button class="primary-button" type="submit">가입 완료<span aria-hidden="true">↗</span></button>
                    </form>
                    <form class="auth-actions" method="post" action="?page=signup">
                        <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                        <button type="submit" name="intent" value="change-email">이메일 변경</button>
                    </form>
                <?php elseif ($signupStep === 2): ?>
                    <p class="hero-copy"><strong><?= escape($pendingSignup['address']) ?></strong>의 받은편지함을 확인해 주세요. 인증 코드는 발송 후 10분 동안 유효합니다.</p>
                    <form class="entry-form" method="post" action="?page=signup">
                        <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                        <input type="hidden" name="intent" value="verify-code">
                        <label class="field">
                            <span>인증 코드</span>
                            <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" placeholder="6자리 숫자" required>
                        </label>
                        <button class="primary-button" type="submit">인증 코드 확인<span aria-hidden="true">↗</span></button>
                    </form>
                    <form class="auth-actions" method="post" action="?page=signup">
                        <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                        <button type="submit" name="intent" value="resend-code">코드 다시 받기</button>
                        <button type="submit" name="intent" value="change-email">이메일 변경</button>
                    </form>
                <?php elseif ($signupStep === 1): ?>
                    <p class="hero-copy">이메일로 받은 인증 코드를 확인한 뒤 아이디와 비밀번호를 설정할 수 있어요.</p>
                    <form class="entry-form" method="post" action="?page=signup">
                        <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                        <input type="hidden" name="intent" value="send-code">
                        <label class="field">
                            <span>이메일</span>
                            <input type="email" name="email" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="254" placeholder="name@example.com" value="<?= escape(input($fields, 'email')) ?>" required>
                        </label>
                        <button class="primary-button" type="submit">인증 코드 받기<span aria-hidden="true">↗</span></button>
                    </form>
                <?php else: ?>
                    <p class="hero-copy">같은 계정으로 어느 기기에서나 내 기록을 확인하세요.</p>
                    <form class="entry-form" method="post" action="?page=login">
                        <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                        <label class="field">
                            <span>아이디 또는 이메일</span>
                            <input type="text" name="identifier" inputmode="email" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="254" value="<?= escape(input($fields, 'identifier') ?: input($fields, 'username')) ?>" required>
                        </label>
                        <label class="field">
                            <span>비밀번호</span>
                            <input type="password" name="password" autocomplete="current-password" required>
                        </label>
                        <button class="primary-button" type="submit">로그인<span aria-hidden="true">↗</span></button>
                    </form>
                <?php endif; ?>
                <p class="auth-switch">
                    <?= $isSignup ? '이미 계정이 있나요?' : '처음 사용하시나요?' ?>
                    <a href="?page=<?= $isSignup ? 'login' : 'signup' ?>"><?= $isSignup ? '로그인' : '회원가입' ?></a>
                </p>
            <?php elseif ($authError === ''): ?>
                <p class="hero-copy">계정을 사용하려면 HTTPS로 연결해 주세요. iPhone에서는 새 개발 빌드를 사용하면 됩니다.</p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
