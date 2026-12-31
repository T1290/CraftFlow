<?php

declare(strict_types=1);

namespace App\Services;

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * SMTP Email Service powered by PHPMailer.
 *
 * Reads all credentials exclusively from environment variables.
 * Never hardcodes secrets or logs credentials/tokens.
 */
class MailService implements MailTransportInterface
{
    /**
     * Verify that required SMTP environment variables are present and valid.
     */
    public function isConfigured(): bool
    {
        $host = trim((string) ($_ENV['MAIL_HOST'] ?? ''));
        $port = filter_var($_ENV['MAIL_PORT'] ?? null, FILTER_VALIDATE_INT);
        $username = trim((string) ($_ENV['MAIL_USERNAME'] ?? ''));
        $password = (string) ($_ENV['MAIL_PASSWORD'] ?? '');
        $fromAddress = trim((string) ($_ENV['MAIL_FROM_ADDRESS'] ?? ''));
        $encryption = strtolower(trim((string) ($_ENV['MAIL_ENCRYPTION'] ?? 'tls')));

        if ($host === '' || $port === false || $port < 1 || $port > 65535) {
            return false;
        }

        if ($username === '' || $password === '') {
            return false;
        }

        if ($fromAddress === '' || !filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        return in_array($encryption, ['tls', 'ssl', 'smtps', 'starttls'], true);
    }

    /**
     * Send an HTML + plain-text email via authenticated, encrypted SMTP.
     */
    public function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Email service is not configured.');
        }

        $host = trim((string) $_ENV['MAIL_HOST']);
        $port = (int) $_ENV['MAIL_PORT'];
        $username = trim((string) $_ENV['MAIL_USERNAME']);
        $password = (string) $_ENV['MAIL_PASSWORD'];
        $encryption = strtolower(trim((string) ($_ENV['MAIL_ENCRYPTION'] ?? 'tls')));
        $fromAddress = trim((string) $_ENV['MAIL_FROM_ADDRESS']);
        $fromName = trim((string) ($_ENV['MAIL_FROM_NAME'] ?? 'CraftFlow'));

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = $password;
            $mail->Port = $port;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->Timeout = 15;

            if (in_array($encryption, ['ssl', 'smtps'], true)) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }

            // Never enable SMTPDebug output in HTTP responses or logs.
            $mail->SMTPDebug = 0;

            $mail->setFrom($fromAddress, $fromName !== '' ? $fromName : 'CraftFlow');
            $mail->addAddress($toEmail, $toName);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $textBody;

            return $mail->send();
        } catch (PHPMailerException $e) {
            error_log('CraftFlow SMTP delivery failed.');
            return false;
        } catch (\Throwable $e) {
            error_log('CraftFlow SMTP delivery error.');
            return false;
        }
    }

    /**
     * Build CraftFlow-branded HTML and plain-text password reset email content.
     *
     * @return array{subject: string, html: string, text: string}
     */
    public static function buildPasswordResetEmail(
        string $recipientName,
        string $resetUrl,
        int $expiresMinutes = 15
    ): array {
        $safeName = htmlspecialchars($recipientName !== '' ? $recipientName : 'CraftFlow User', ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
        $plainName = $recipientName !== '' ? $recipientName : 'CraftFlow User';

        $subject = 'CraftFlow — Reset Your Password';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reset Your CraftFlow Password</title>
</head>
<body style="margin:0;padding:24px;background-color:#f0f2f2;font-family:Arial,Helvetica,sans-serif;color:#0b4f55;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #cfd8d9;border-radius:12px;overflow:hidden;">
        <tr>
            <td style="background:#0b4f55;padding:24px 28px;color:#ffffff;">
                <h1 style="margin:0;font-size:22px;letter-spacing:0.6px;">CraftFlow</h1>
                <p style="margin:6px 0 0;font-size:13px;color:#dce6e7;">Workshop Operations &amp; Custom Orders</p>
            </td>
        </tr>
        <tr>
            <td style="padding:28px;">
                <h2 style="margin:0 0 12px;font-size:20px;color:#07383c;">Password Reset Request</h2>
                <p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#2c3f42;">
                    Hello {$safeName},
                </p>
                <p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#2c3f42;">
                    We received a request to reset the password for your CraftFlow account. Click the button below to choose a new password.
                </p>
                <p style="margin:0 0 22px;text-align:center;">
                    <a href="{$safeUrl}" style="display:inline-block;padding:12px 24px;background:#ff6a4d;color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;border-radius:8px;">
                        Reset Password
                    </a>
                </p>
                <p style="margin:0 0 14px;font-size:13px;line-height:1.6;color:#4b5d60;">
                    This link will expire in <strong>{$expiresMinutes} minutes</strong> and can only be used once.
                </p>
                <p style="margin:0 0 18px;font-size:12px;line-height:1.5;color:#4b5d60;word-break:break-all;">
                    If the button does not work, copy and paste this link into your browser:<br>
                    <a href="{$safeUrl}" style="color:#0b4f55;">{$safeUrl}</a>
                </p>
                <div style="border-top:1px solid #cfd8d9;padding-top:14px;font-size:12px;line-height:1.6;color:#4b5d60;">
                    If you did not request a password reset, you can safely ignore this email. Your password will remain unchanged.
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;

        $text = "CraftFlow — Password Reset Request\n"
            . "===================================\n\n"
            . "Hello {$plainName},\n\n"
            . "We received a request to reset the password for your CraftFlow account.\n"
            . "Open the link below to set a new password:\n\n"
            . "{$resetUrl}\n\n"
            . "This link expires in {$expiresMinutes} minutes and can only be used once.\n\n"
            . "If you did not request a password reset, you can safely ignore this email. "
            . "Your password will remain unchanged.\n";

        return [
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
        ];
    }

    /**
     * Build CraftFlow-branded HTML and plain-text email verification content.
     *
     * @return array{subject: string, html: string, text: string}
     */
    public static function buildVerificationEmail(
        string $recipientName,
        string $verificationUrl,
        int $expiresHours = 24
    ): array {
        $safeName = htmlspecialchars($recipientName !== '' ? $recipientName : 'CraftFlow User', ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($verificationUrl, ENT_QUOTES, 'UTF-8');
        $plainName = $recipientName !== '' ? $recipientName : 'CraftFlow User';

        $subject = 'CraftFlow — Verify Your Email Address';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Verify Your CraftFlow Email</title>
</head>
<body style="margin:0;padding:24px;background-color:#f0f2f2;font-family:Arial,Helvetica,sans-serif;color:#0b4f55;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #cfd8d9;border-radius:12px;overflow:hidden;">
        <tr>
            <td style="background:#0b4f55;padding:24px 28px;color:#ffffff;">
                <h1 style="margin:0;font-size:22px;letter-spacing:0.6px;">CraftFlow</h1>
                <p style="margin:6px 0 0;font-size:13px;color:#dce6e7;">Workshop Operations &amp; Custom Orders</p>
            </td>
        </tr>
        <tr>
            <td style="padding:28px;">
                <h2 style="margin:0 0 12px;font-size:20px;color:#07383c;">Verify Your Email</h2>
                <p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#2c3f42;">
                    Hello {$safeName},
                </p>
                <p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#2c3f42;">
                    Thank you for registering with CraftFlow. Please confirm your email address by clicking the button below.
                </p>
                <p style="margin:0 0 22px;text-align:center;">
                    <a href="{$safeUrl}" style="display:inline-block;padding:12px 24px;background:#ff6a4d;color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;border-radius:8px;">
                        Verify Email Address
                    </a>
                </p>
                <p style="margin:0 0 14px;font-size:13px;line-height:1.6;color:#4b5d60;">
                    This link will expire in <strong>{$expiresHours} hours</strong> and can only be used once.
                </p>
                <p style="margin:0 0 18px;font-size:12px;line-height:1.5;color:#4b5d60;word-break:break-all;">
                    If the button does not work, copy and paste this link into your browser:<br>
                    <a href="{$safeUrl}" style="color:#0b4f55;">{$safeUrl}</a>
                </p>
                <div style="border-top:1px solid #cfd8d9;padding-top:14px;font-size:12px;line-height:1.6;color:#4b5d60;">
                    If you did not create a CraftFlow account, you can safely ignore this email.
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;

        $text = "CraftFlow — Verify Your Email\n"
            . "==============================\n\n"
            . "Hello {$plainName},\n\n"
            . "Thank you for registering with CraftFlow. Confirm your email address by opening this link:\n\n"
            . "{$verificationUrl}\n\n"
            . "This link expires in {$expiresHours} hours and can only be used once.\n\n"
            . "If you did not create a CraftFlow account, you can safely ignore this email.\n";

        return [
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
        ];
    }
}
