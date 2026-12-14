<?php

namespace App\Support\Messaging;

use Illuminate\Support\Facades\Log;

/**
 * Writes each message to the application log instead of sending it — the
 * default until an SMS provider is set up. In production the log keeps no
 * one's number or message: only the number's last three digits and the
 * message's length.
 */
class LogSmsGateway implements SmsGateway
{
    public function send(string $phone, string $body): void
    {
        Log::info('SMS (not sent: no SMS gateway set up)', app()->isProduction()
            ? ['phone' => '…'.substr($phone, -3), 'length' => mb_strlen($body)]
            : ['phone' => $phone, 'body' => $body]);
    }

    public function deliversMessages(): bool
    {
        return false;
    }
}
