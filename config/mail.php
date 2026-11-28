<?php
declare(strict_types=1);

/** Send a first-password activation link using PHP's configured mail transport. */
function send_student_activation_email(string $email, string $activationUrl): bool
{
    $from = trim((string) (getenv('MAIL_FROM') ?: ''));
    if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        error_log('Ruang Ekskul mail: set MAIL_FROM to a valid sender address.');
        return false;
    }

    $subject = 'Aktivasi akun Ruang Ekskul';
    $body = "Halo,\n\nGunakan tautan berikut untuk membuat kata sandi akun siswa Anda. Tautan berlaku selama 30 menit dan hanya dapat digunakan sekali.\n\n{$activationUrl}\n\nJika Anda tidak meminta aktivasi ini, abaikan email ini.\n";
    $headers = [
        'From: Ruang Ekskul <' . $from . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'X-Content-Type-Options: nosniff',
    ];

    return mail($email, $subject, $body, implode("\r\n", $headers));
}

function student_activation_url(string $token): string
{
    $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
    if ($baseUrl === '' || !filter_var($baseUrl, FILTER_VALIDATE_URL)) {
        throw new RuntimeException('APP_BASE_URL harus diatur ke URL aplikasi yang benar.');
    }

    $scheme = (string) parse_url($baseUrl, PHP_URL_SCHEME);
    if (!in_array($scheme, ['http', 'https'], true)) {
        throw new RuntimeException('APP_BASE_URL harus menggunakan HTTP atau HTTPS.');
    }

    return $baseUrl . '/auth/register.php?token=' . rawurlencode($token);
}
