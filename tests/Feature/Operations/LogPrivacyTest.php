<?php

namespace Tests\Feature\Operations;

use App\Support\Messaging\LogSmsGateway;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * The server log holds no subscriber's number or message in production.
 */
class LogPrivacyTest extends TestCase
{
    public function test_an_unsent_sms_is_logged_without_the_number_or_the_text_in_production(): void
    {
        $this->app['env'] = 'production';
        Log::spy();

        (new LogSmsGateway)->send('07701234567', 'رصيدك 25,000 دينار');

        Log::shouldHaveReceived('info')->with('SMS (not sent: no SMS gateway set up)', ['phone' => '…567', 'length' => 18]);
    }
}
