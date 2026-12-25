<?php
// ============================================================================
// 회원가입(3단계) 및 로그인 전용 화면 템플릿
// public/index.php에서 $authMode, $canAuthenticate, $authError, $formToken, $fields를 받아 렌더링합니다.
// ============================================================================

// 현재 화면이 회원가입 모드인지(true) 로그인 모드인지(false) 판별합니다.
$isSignup = $authMode === 'signup';
// 브라우저 탭과 제목(<h1>)에 표시할 문구를 결정합니다.
$title = $isSignup ? '회원가입' : '로그인';
// 회원가입 화면이면 세션에 진행 중인 가입 상태($_SESSION['signup'])를 꺼냅니다.
$pendingSignup = $canAuthenticate && $isSignup ? ($_SESSION['signup'] ?? null) : null;

// 3단계(이메일 인증 완료 상태)인데 15분 유효 시간이 지났다면 세션을 지워 1단계로 돌려보냅니다.
if ($pendingSignup !== null && !empty($pendingSignup['verified']) && ($pendingSignup['expires'] ?? 0) <= time()) {
    unset($_SESSION['signup']);
    $pendingSignup = null;
}

// 현재 회원가입 단계를 숫자로 계산합니다: 0=로그인, 1=이메일 입력, 2=인증 코드 확인, 3=아이디·비밀번호 설정
$signupStep = !$isSignup ? 0 : ($pendingSignup === null ? 1 : (empty($pendingSignup['verified']) ? 2 : 3));
// 상단 단계 배지에 표시할 문구 표입니다.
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
    <?php // 공통 CSS·JS(캐시 버전 포함)와 개발 자동 새로고침 스크립트를 불러옵니다. ?>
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
            <?php // 회원가입 화면일 때만 현재 진행 단계(1/3, 2/3, 3/3)를 상단에 표시합니다. ?>
            <?php if ($canAuthenticate && $isSignup): ?>
                <p class="auth-step"><?= escape($signupStepLabels[$signupStep]) ?></p>
            <?php endif; ?>
            <h1 id="auth-title"><?= escape($title) ?></h1>
            <?php // 서버 검증 오류가 있으면 빨간 경고 배너(role="alert")로 출력합니다. ?>
            <?php if ($authError !== ''): ?>
                <p class="message message-error" role="alert"><?= escape($authError) ?></p>
            <?php endif; ?>
            <?php // HTTPS 또는 로컬 접속($canAuthenticate === true)일 때만 인증 폼을 보여줍니다. ?>
            <?php if ($canAuthenticate): ?>
                <?php // [회원가입 3단계] 이메일 인증 완료 후 아이디와 비밀번호를 설정하는 폼 ?>
                <?php if ($signupStep === 3): ?>
                    <p class="hero-copy"><strong><?= escape($pendingSignup['address']) ?></strong> 인증을 완료했습니다. 사용할 아이디와 비밀번호를 설정해 주세요.</p>
                    <form class="entry-form" method="post" action="?page=signup">
                        <?php // 모든 POST 폼에는 CSRF 방어용 숨겨진 token과 작업 종류(intent)를 함께 보냅니다. ?>
                        <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                        <input type="hidden" name="intent" value="complete-signup">
                        <label class="field">
                            <span>아이디</span>
                            <?php // 검증 실패로 다시 렌더링돼도 사용자가 입력한 아이디가 사라지지 않게 value에 유지합니다. ?>
                            <input type="text" name="username" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" minlength="3" maxlength="24" pattern="[A-Za-z0-9][A-Za-z0-9_-]{2,23}" aria-describedby="username-hint" value="<?= escape(input($fields, 'username')) ?>" required>
                        </label>
                        <p class="field-hint" id="username-hint">영문 또는 숫자로 시작하는 3~24자 (영문, 숫자, _, -)</p>
                        <label class="field">
                            <span>비밀번호</span>
                            <?php // 보안을 위해 비밀번호 입력칸에는 절대 이전 값을 value로 채우지 않습니다. ?>
                            <input type="password" name="password" autocomplete="new-password" minlength="12" aria-describedby="password-hint" required>
                        </label>
                        <p class="field-hint" id="password-hint">비밀번호는 12자 이상이어야 합니다.</p>
                        <label class="field">
                            <span>비밀번호 확인</span>
                            <input type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required>
                        </label>
                        <button class="primary-button" type="submit">가입 완료<span aria-hidden="true">↗</span></button>
                    </form>
                    <?php // 다른 이메일로 다시 가입하고 싶을 때 1단계로 돌아가는 보조 폼 ?>
                    <form class="auth-actions" method="post" action="?page=signup">
                        <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                        <button type="submit" name="intent" value="change-email">이메일 변경</button>
                    </form>
                <?php // [회원가입 2단계] 이메일로 발송된 6자리 인증 코드만 확인하는 폼 ?>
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
                    <?php // 코드 재발송(1분 제한) 또는 이메일 변경 버튼 ?>
                    <form class="auth-actions" method="post" action="?page=signup">
                        <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                        <button type="submit" name="intent" value="resend-code">코드 다시 받기</button>
                        <button type="submit" name="intent" value="change-email">이메일 변경</button>
                    </form>
                <?php // [회원가입 1단계] 인증 코드를 받을 이메일 주소를 입력하는 폼 ?>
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
                <?php // [로그인 화면] 아이디 또는 이메일과 비밀번호로 로그인하는 폼 ?>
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
                <?php // 회원가입 ↔ 로그인 화면 전환 링크 ?>
                <p class="auth-switch">
                    <?= $isSignup ? '이미 계정이 있나요?' : '처음 사용하시나요?' ?>
                    <a href="?page=<?= $isSignup ? 'login' : 'signup' ?>"><?= $isSignup ? '로그인' : '회원가입' ?></a>
                </p>
            <?php // 안전하지 않은 연결(외부 HTTP)로 차단됐을 때 보여주는 안내 문구 ?>
            <?php elseif ($authError === ''): ?>
                <p class="hero-copy">계정을 사용하려면 HTTPS로 연결해 주세요. iPhone에서는 새 개발 빌드를 사용하면 됩니다.</p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
