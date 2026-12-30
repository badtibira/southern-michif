<?php
declare(strict_types=1);

// Sends plain-text email through the hosting account. No mailbox or password is needed.

function mailFrom(): string
{
    return config('mail_from') ?: 'noreply@' . preg_replace('/^www\./', '', (string)parse_url(siteAddress(), PHP_URL_HOST));
}

function sendMail(string $to, string $subject, string $text): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $subject)) {
        return false;
    }
    $from = mailFrom();
    $headers = ['From' => 'Native languages <' . $from . '>', 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => 'base64', 'Auto-Submitted' => 'auto-generated'];
    $send = [$to, mb_encode_mimeheader($subject, 'UTF-8'), chunk_split(base64_encode($text)), $headers];
    // Some hosts do not allow the sender to be set this way, so it is tried without too.
    return (filter_var($from, FILTER_VALIDATE_EMAIL) && @mail(...[...$send, '-f' . $from])) || @mail(...$send);
}
