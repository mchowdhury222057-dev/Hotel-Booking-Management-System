<?php
declare(strict_types=1);

/**
 * Outgoing mail. Local development has no SMTP server, so messages are written to
 * storage/logs/mail.log. Replace send() with a real transport (SMTP/API) in production.
 */
final class Mailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        $entry = sprintf(
            "==== %s ====\nTo: %s\nSubject: %s\n\n%s\n\n",
            date('Y-m-d H:i:s'),
            $to,
            $subject,
            $body
        );
        return file_put_contents((string) app_config('app', 'mail_log'), $entry, FILE_APPEND | LOCK_EX) !== false;
    }
}
