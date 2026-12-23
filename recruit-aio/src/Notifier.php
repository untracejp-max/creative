<?php
declare(strict_types=1);

namespace Aio;

interface Notifier
{
    public function notify(string $subject, string $message): void;
}
