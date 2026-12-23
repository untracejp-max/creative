<?php
declare(strict_types=1);

namespace Aio;

final class MailNotifier implements Notifier
{
    public function __construct(private readonly string $to)
    {
    }

    public function notify(string $subject, string $message): void
    {
        $subject = str_replace(["\r", "\n"], ' ', $subject);   // ヘッダ注入対策
        mb_language('Japanese');
        mb_internal_encoding('UTF-8');
        @mb_send_mail($this->to, '[AIO] ' . $subject, $message);
    }
}
