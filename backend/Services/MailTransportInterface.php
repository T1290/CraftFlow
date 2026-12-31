<?php

declare(strict_types=1);

namespace App\Services;

interface MailTransportInterface
{
    /**
     * Check whether the mail transport has the required configuration.
     */
    public function isConfigured(): bool;

    /**
     * Send an email with both HTML and plain-text bodies.
     *
     * @throws \RuntimeException when the transport is misconfigured.
     */
    public function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool;
}
