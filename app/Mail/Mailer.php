<?php

declare(strict_types=1);

namespace Bangubank\Mail;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

/**
 * Simple mail abstraction for BanguBank.
 *
 * In development (APP_ENV !== 'production'), the verification link is returned
 * directly so it can be displayed on-screen — no SMTP server needed.
 *
 * In production, uses PHPMailer with SMTP credentials from .env:
 *   SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_FROM, SMTP_FROM_NAME
 */
class Mailer
{
    /**
     * Send (or queue) an email verification message.
     *
     * @return array{sent: bool, link: string|null, error: string|null}
     */
    public static function sendVerification(string $email, string $token, string $name): array
    {
        // Build the verification link
        $scheme = $_SERVER['REQUEST_SCHEME'] ?? 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base   = rtrim(dirname($_SERVER['PHP_SELF'] ?? ''), '/');
        $link   = "{$scheme}://{$host}{$base}/verify_email.php?token=" . urlencode($token);

        // In development, just return the link — no email sent
        if (self::isDev()) {
            return ['sent' => false, 'link' => $link, 'error' => null];
        }

        // Production: send via PHPMailer / SMTP
        try {
            $mail = new PHPMailer(true);

            $mail->isSMTP();
            $mail->Host       = $_ENV['SMTP_HOST'] ?? 'smtp.mailtrap.io';
            $mail->SMTPAuth   = true;
            $mail->Username   = $_ENV['SMTP_USER'] ?? '';
            $mail->Password   = $_ENV['SMTP_PASS'] ?? '';
            $mail->SMTPSecure = $_ENV['SMTP_ENCRYPTION'] ?? 'tls';
            $mail->Port       = (int) ($_ENV['SMTP_PORT'] ?? 587);

            $mail->setFrom(
                $_ENV['SMTP_FROM'] ?? 'noreply@bangubank.com',
                $_ENV['SMTP_FROM_NAME'] ?? 'BanguBank'
            );
            $mail->addAddress($email, $name);

            $mail->isHTML(true);
            $mail->Subject = 'Verify your BanguBank email address';
            $mail->Body    = self::buildVerificationBody($name, $link);
            $mail->AltBody = "Hi {$name},\n\nPlease verify your email by visiting:\n{$link}\n\nThis link expires in 24 hours.";

            $mail->send();
            return ['sent' => true, 'link' => null, 'error' => null];
        } catch (MailerException $e) {
            error_log("Email verification send failed: " . $e->getMessage());
            return ['sent' => false, 'link' => $link, 'error' => $e->getMessage()];
        }
    }

    /**
     * Send a password reset email (or return the link in dev).
     *
     * @return array{sent: bool, link: string|null, error: string|null}
     */
    public static function sendPasswordReset(string $email, string $token, string $name): array
    {
        $scheme = $_SERVER['REQUEST_SCHEME'] ?? 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base   = rtrim(dirname($_SERVER['PHP_SELF'] ?? ''), '/');
        $link   = "{$scheme}://{$host}{$base}/reset_password.php?token=" . urlencode($token);

        if (self::isDev()) {
            return ['sent' => false, 'link' => $link, 'error' => null];
        }

        try {
            $mail = new PHPMailer(true);

            $mail->isSMTP();
            $mail->Host       = $_ENV['SMTP_HOST'] ?? 'smtp.mailtrap.io';
            $mail->SMTPAuth   = true;
            $mail->Username   = $_ENV['SMTP_USER'] ?? '';
            $mail->Password   = $_ENV['SMTP_PASS'] ?? '';
            $mail->SMTPSecure = $_ENV['SMTP_ENCRYPTION'] ?? 'tls';
            $mail->Port       = (int) ($_ENV['SMTP_PORT'] ?? 587);

            $mail->setFrom(
                $_ENV['SMTP_FROM'] ?? 'noreply@bangubank.com',
                $_ENV['SMTP_FROM_NAME'] ?? 'BanguBank'
            );
            $mail->addAddress($email, $name);

            $mail->isHTML(true);
            $mail->Subject = 'Reset your BanguBank password';
            $mail->Body    = self::buildResetBody($name, $link);
            $mail->AltBody = "Hi {$name},\n\nReset your password by visiting:\n{$link}\n\nThis link expires in 1 hour.";

            $mail->send();
            return ['sent' => true, 'link' => null, 'error' => null];
        } catch (MailerException $e) {
            error_log("Password reset email send failed: " . $e->getMessage());
            return ['sent' => false, 'link' => $link, 'error' => $e->getMessage()];
        }
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    private static function isDev(): bool
    {
        return ($_ENV['APP_ENV'] ?? 'development') !== 'production';
    }

    private static function buildVerificationBody(string $name, string $link): string
    {
        return <<<HTML
        <!DOCTYPE html>
        <html>
        <head><meta charset="UTF-8"></head>
        <body style="font-family: 'Inter', Arial, sans-serif; background: #f8fafc; padding: 32px;">
            <div style="max-width: 480px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 32px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                <h2 style="color: #065f46; margin-bottom: 16px;">Welcome to BanguBank, {$name}!</h2>
                <p style="color: #374151; line-height: 1.6;">Please verify your email address to activate your account.</p>
                <p style="text-align: center; margin: 24px 0;">
                    <a href="{$link}" style="display: inline-block; background: #059669; color: #fff; text-decoration: none; padding: 12px 32px; border-radius: 8px; font-weight: 600;">Verify Email Address</a>
                </p>
                <p style="color: #9ca3af; font-size: 13px;">This link expires in 24 hours. If you didn't create an account, you can ignore this email.</p>
            </div>
        </body>
        </html>
        HTML;
    }

    private static function buildResetBody(string $name, string $link): string
    {
        return <<<HTML
        <!DOCTYPE html>
        <html>
        <head><meta charset="UTF-8"></head>
        <body style="font-family: 'Inter', Arial, sans-serif; background: #f8fafc; padding: 32px;">
            <div style="max-width: 480px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 32px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                <h2 style="color: #065f46; margin-bottom: 16px;">Password Reset Request</h2>
                <p style="color: #374151; line-height: 1.6;">Hi {$name}, we received a request to reset your BanguBank password.</p>
                <p style="text-align: center; margin: 24px 0;">
                    <a href="{$link}" style="display: inline-block; background: #059669; color: #fff; text-decoration: none; padding: 12px 32px; border-radius: 8px; font-weight: 600;">Reset Password</a>
                </p>
                <p style="color: #9ca3af; font-size: 13px;">This link expires in 1 hour. If you didn't request a reset, you can ignore this email.</p>
            </div>
        </body>
        </html>
        HTML;
    }
}
