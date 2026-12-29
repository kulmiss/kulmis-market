<?php

namespace Tests\Feature\Notify;

use App\Jobs\SendCustomerMessage;
use App\Mail\PlainMessage;
use App\Notify\Message;
use App\Notify\Sms\SmsGateway;
use App\Telegram\TelegramClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class MessageRetryTest extends TestCase
{
    use RefreshDatabase;

    private function sms(int $failTimes): SmsGateway
    {
        return new class($failTimes) implements SmsGateway
        {
            public int $tries = 0;

            public function __construct(private int $failTimes) {}

            public function send(string $to, string $message): void
            {
                if (++$this->tries <= $this->failTimes) {
                    throw new RuntimeException('Gateway down');
                }
            }
        };
    }

    public function test_a_channel_that_fails_for_a_moment_is_sent_again_later_and_only_that_channel(): void
    {
        Mail::fake();
        Bus::fake([SendCustomerMessage::class]);
        $message = new Message('Order KM1: paid', 'Hi Abebe, we received your payment.', '+251911223344', 'abebe@example.com', null, 'order_paid');
        $sms = $this->sms(1);

        (new SendCustomerMessage($message))->handle($sms, app(TelegramClient::class));
        Mail::assertSent(PlainMessage::class, 1);
        Bus::assertDispatched(SendCustomerMessage::class, fn (SendCustomerMessage $job) => $job->only === ['sms'] && $job->round === 2 && $job->delay !== null);

        // The retry sends the SMS only: no second email.
        $retry = new SendCustomerMessage($message, null, false, ['sms'], 2);
        $retry->handle($sms, app(TelegramClient::class));
        $this->assertSame(2, $sms->tries);
        Mail::assertSent(PlainMessage::class, 1);
    }

    public function test_it_gives_up_after_three_rounds(): void
    {
        Mail::fake();
        Bus::fake([SendCustomerMessage::class]);
        $message = new Message('Hi', 'Body', '+251911223344', null, null, 'order_paid');
        (new SendCustomerMessage($message, null, false, ['sms'], 3))->handle($this->sms(5), app(TelegramClient::class));
        Bus::assertNotDispatched(SendCustomerMessage::class);
    }
}
