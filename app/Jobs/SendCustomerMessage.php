<?php

namespace App\Jobs;

use App\Demo\Demo;
use App\Mail\PlainMessage;
use App\Models\OrderStatusChange;
use App\Notify\Message;
use App\Notify\Sms\SmsGateway;
use App\Support\Features;
use App\Telegram\TelegramClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends one message by SMS, email and Telegram (each switchable). */
class SendCustomerMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /** Rounds in all: a channel that failed (provider down for a moment) is tried again, a minute later each time. */
    public const ROUNDS = 3;

    /**
     * $security: account-safety notices ignore the marketing/notification switches.
     * $only: on a retry, just the channels that failed before (never sends twice).
     *
     * @param  list<string>|null  $only
     */
    public function __construct(public Message $message, public ?int $statusChangeId = null, public bool $security = false,
        public ?array $only = null, public int $round = 1) {}

    private function wants(string $channel): bool
    {
        return $this->only === null || in_array($channel, $this->only, true);
    }

    public function handle(SmsGateway $sms, TelegramClient $telegram): void
    {
        $sent = [];
        $m = $this->message;
        if (Demo::isDemoContact($m->phone, $m->email)) {
            Log::info('Message to demo contact not sent: '.$m->subject); // demo phones (+251900…) and *.test emails

            return;
        }
        $security = $this->security || Message::isAccountSafety($m->type); // account safety: always, every channel
        if (! $m->featureOn() || (! $security && ! $m->allowed())) {
            Log::info('Message type switched off, not sent: '.$m->type);
            if ($this->statusChangeId) {
                OrderStatusChange::query()->whereKey($this->statusChangeId)->update(['notified' => json_encode(['all' => 'off'])]);
            }

            return;
        }
        if ($this->wants('sms') && $m->phone && ($security || Features::enabled('notifications.sms'))) {
            $this->attempt('sms', fn () => $sms->send($m->phone, $m->body), $sent);
        }
        if ($this->wants('email') && $m->email && ($security || Features::enabled('notifications.email'))) {
            $this->attempt('email', fn () => Mail::to($m->email)->send(new PlainMessage($m->subject, $m->body)), $sent);
        }
        if ($this->wants('telegram') && $m->telegramChatId && ($security || Features::enabled('notifications.telegram')) && $telegram->configured()) {
            $this->attempt('telegram', fn () => $telegram->sendMessage($m->telegramChatId, e($m->body)), $sent);
        }
        if ($this->statusChangeId) {
            // A retry adds to what the first round recorded.
            $before = $this->round > 1 ? (array) (OrderStatusChange::query()->find($this->statusChangeId)->notified ?? []) : [];
            OrderStatusChange::query()->whereKey($this->statusChangeId)->update(['notified' => json_encode(array_merge($before, $sent))]);
        }
        $failed = array_keys(array_filter($sent, fn ($state) => $state === 'failed'));
        if ($failed !== [] && $this->round < self::ROUNDS) {
            self::dispatch($this->message, $this->statusChangeId, $this->security, $failed, $this->round + 1)->delay(now()->addMinute());
        }
    }

    /** @param array<string, string> $sent */
    private function attempt(string $channel, callable $send, array &$sent): void
    {
        try {
            $send();
            $sent[$channel] = 'sent';
        } catch (Throwable $e) {
            // One failing channel must not block the others.
            Log::warning("Customer message via $channel failed: ".$e->getMessage());
            $sent[$channel] = 'failed';
        }
    }
}
