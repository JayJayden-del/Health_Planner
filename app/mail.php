<?php
// 엄격한 타입 검사 활성화
declare(strict_types=1);

// Composer로 설치한 PHPMailer 라이브러리의 예외 클래스와 본체 클래스를 짧은 이름으로 가져옵니다.
// 'as MailerException'은 PHP 기본 Exception과 이름이 겹치지 않게 별칭을 붙이는 문법입니다.
use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;

// SMTP 설정 누락 또는 메일 서버 오류 시 회원가입 화면에 503 안내를 표시하기 위한 전용 예외입니다.
final class VerificationMailUnavailable extends RuntimeException
{
}

// 회원가입 시 사용자의 이메일($recipient)로 6자리 인증 코드($code)를 SMTP로 발송하는 함수입니다.
function sendVerificationEmail(string $recipient, string $code): void
{
    // dirname(__DIR__)은 현재 파일의 부모(app)의 부모(프로젝트 루트) 경로를 뜻합니다.
    $settingsFile = dirname(__DIR__) . '/config/mail.local.ini';
    // 비공개 메일 설정 파일이 있으면 읽고, 없으면 빈 배열로 둡니다.
    $local = is_file($settingsFile) ? parse_ini_file($settingsFile, false, INI_SCANNER_RAW) : [];
    if ($local === false) {
        throw new VerificationMailUnavailable('Invalid mail settings.');
    }

    // 환경 변수 → mail.local.ini → 기본값 순으로 설정값을 읽는 익명 함수입니다.
    $setting = static function (string $key, string $default = '') use ($local): string {
        $value = getenv($key);
        return $value === false ? ($local[$key] ?? $default) : $value;
    };

    $host = $setting('SMTP_HOST');                                   // SMTP 서버 주소 (예: smtp.gmail.com)
    $from = $setting('SMTP_FROM');                                   // 발신 이메일 주소
    $encryption = $setting('SMTP_ENCRYPTION', 'starttls');           // 암호화 방식 ('starttls' 또는 'smtps')
    // 포트 번호가 1~65535 범위의 올바른 정수인지 filter_var()로 검증합니다.
    $port = filter_var($setting('SMTP_PORT', $encryption === 'smtps' ? '465' : '587'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $username = $setting('SMTP_USERNAME');                           // SMTP 로그인 아이디
    $password = $setting('SMTP_PASSWORD');                           // SMTP 앱 비밀번호
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';           // Composer 패키지 자동 로더 경로

    // 필수 SMTP 설정 중 하나라도 빠져 있거나 composer install이 안 되어 있으면 발송 불가 예외를 던집니다.
    if ($host === '' || !filter_var($from, FILTER_VALIDATE_EMAIL) || !$port
        || !in_array($encryption, ['starttls', 'smtps'], true)
        || ($username === '') !== ($password === '') || !is_file($autoload)) {
        throw new VerificationMailUnavailable('The verification mail transport is not configured.');
    }

    // Composer 자동 로더를 불러와 PHPMailer 클래스를 사용할 수 있게 합니다.
    require_once $autoload;

    try {
        $mail = new PHPMailer(true); // true: 발송 실패 시 false 대신 MailerException 예외를 던지도록 설정
        $mail->isSMTP();             // PHP mail() 대신 외부 SMTP 서버를 사용하도록 지정
        $mail->Host = $host;         // SMTP 호스트 지정
        $mail->Port = $port;         // SMTP 포트 지정
        // 암호화 방식에 따라 SMTPS(465) 또는 STARTTLS(587)를 선택합니다.
        $mail->SMTPSecure = $encryption === 'smtps' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAuth = $username !== ''; // 계정이 입력되어 있으면 SMTP 인증 활성화
        $mail->Username = $username;
        $mail->Password = $password;
        $mail->Timeout = 8;          // 메일 서버 응답을 최대 8초까지만 기다립니다.
        $mail->CharSet = PHPMailer::CHARSET_UTF8; // 한글 제목·본문이 깨지지 않도록 UTF-8 설정
        $mail->setFrom($from, 'Health Planner');  // 보내는 사람 주소 및 표시 이름
        $mail->addAddress($recipient);            // 받는 사람 이메일 주소
        $mail->Subject = 'Health Planner 회원가입 인증 코드';
        // 큰따옴표 문자열 안의 {$code}는 변수 값으로 치환되고, \n은 줄바꿈 문자가 됩니다.
        $mail->Body = "회원가입 인증 코드: {$code}\n\n10분 안에 회원가입 화면에 입력해 주세요.";
        $mail->send(); // 실제 메일 발송 실행
    } catch (MailerException $exception) {
        // PHPMailer 내부 상세 에러(비밀번호·호스트 등)는 사용자 화면에 노출하지 않고 전용 예외로 감쌉니다.
        throw new VerificationMailUnavailable('The mail server did not accept the verification message.');
    }
}
