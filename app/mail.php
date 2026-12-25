<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;

// SMTP 설정 누락 또는 발송 실패 시 사용자에게 503 안내를 표시하기 위한 전용 예외
final class VerificationMailUnavailable extends RuntimeException
{
}

/**
 * PHPMailer를 통해 회원가입 6자리 인증 코드 이메일을 발송한다.
 * 접속 정보는 환경 변수 또는 비공개 config/mail.local.ini에서 읽는다.
 */
function sendVerificationEmail(string $recipient, string $code): void
{
    $settingsFile = dirname(__DIR__) . '/config/mail.local.ini';
    $local = is_file($settingsFile) ? parse_ini_file($settingsFile, false, INI_SCANNER_RAW) : [];
    if ($local === false) {
        throw new VerificationMailUnavailable('Invalid mail settings.');
    }

    $setting = static function (string $key, string $default = '') use ($local): string {
        $value = getenv($key);
        return $value === false ? ($local[$key] ?? $default) : $value;
    };

    $host = $setting('SMTP_HOST');
    $from = $setting('SMTP_FROM');
    $encryption = $setting('SMTP_ENCRYPTION', 'starttls');
    $port = filter_var($setting('SMTP_PORT', $encryption === 'smtps' ? '465' : '587'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $username = $setting('SMTP_USERNAME');
    $password = $setting('SMTP_PASSWORD');
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';

    if ($host === '' || !filter_var($from, FILTER_VALIDATE_EMAIL) || !$port
        || !in_array($encryption, ['starttls', 'smtps'], true)
        || ($username === '') !== ($password === '') || !is_file($autoload)) {
        throw new VerificationMailUnavailable('The verification mail transport is not configured.');
    }

    require_once $autoload;

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->Port = $port;
        $mail->SMTPSecure = $encryption === 'smtps' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAuth = $username !== '';
        $mail->Username = $username;
        $mail->Password = $password;
        $mail->Timeout = 8;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom($from, 'Health Planner');
        $mail->addAddress($recipient);
        $mail->Subject = 'Health Planner 회원가입 인증 코드';
        $mail->Body = "회원가입 인증 코드: {$code}\n\n10분 안에 회원가입 화면에 입력해 주세요.";
        $mail->send();
    } catch (MailerException $exception) {
        throw new VerificationMailUnavailable('The mail server did not accept the verification message.');
    }
}
