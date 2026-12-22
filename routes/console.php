<?php

use App\Home\HomePublisher;
use App\Notify\Inbox;
use App\Notify\WebPush;
use App\Rewards\Challenges;
use App\Rewards\Contests;
use App\Shop\CartReminders;
use App\Shop\FlashSales;
use App\Shop\Winback;
use App\Storefront\PageCache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduler
|--------------------------------------------------------------------------
| One cron line runs everything:
|   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
| Feature PRs add their jobs here (renewal reminders, pending → available
| earnings, Telegram removals, payout reminders, loyalty rewards...).
*/

if (config('shop.queue_via_scheduler')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
        ->everyMinute()
        ->withoutOverlapping(5)
        ->name('queue-drain');
}

Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('orders:cancel-unpaid')->hourly()->withoutOverlapping();
Schedule::command('memberships:sweep')->hourly()->withoutOverlapping();
Schedule::command('signals:sweep')->hourly()->withoutOverlapping();
Schedule::command('referrals:release')->hourly()->withoutOverlapping();
Schedule::command('payouts:remind')->dailyAt('08:41');
Schedule::command('badges:check')->dailyAt('04:17')->withoutOverlapping();
// Monthly money jobs: on the 1st, and again each day of the first week in case the server
// was down or being updated at that minute. A second run sees "already done" and does nothing.
$firstWeek = fn () => now()->timezone((string) config('app.timezone'))->day <= 7;
Schedule::command('badges:check --top-referrer')->dailyAt('05:13')->when($firstWeek)->withoutOverlapping();
Schedule::command('badges:bonus')->dailyAt('06:23')->when($firstWeek)->withoutOverlapping();
Schedule::command('km:prune-logs')->weeklyOn(1, '03:23');
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('03:41');

// Heartbeat for the admin status page (shows if cron is really running).
Schedule::call(fn () => Cache::put('scheduler.heartbeat', now()->toIso8601String(), now()->addDay()))
    ->everyMinute()->name('heartbeat');
Schedule::call(fn () => PageCache::clear())->everyFifteenMinutes()->name('page-cache-refresh');

// After an update the CSS/JS file names change: cached pages must go (also runs with `php artisan optimize`).
Artisan::command('km:clear-page-cache', function () {
    PageCache::clear();
    $this->info('Page cache cleared.');
})->purpose('Delete the static page cache (public/page-cache)');

// Encrypted nightly backup (needs BACKUP_KEY). Copy backups off the server too.
if (config('shop.backup_key')) {
    Schedule::command('km:backup')->dailyAt('02:17')->withoutOverlapping();
}
Schedule::call(fn () => app(HomePublisher::class)->publishDue())->everyMinute()->name('home:publish-due')->withoutOverlapping();
// tick() says whether anything changed; a scheduled function returning false counts as failed.
Schedule::call(function () {
    app(FlashSales::class)->tick();
})->everyMinute()->name('flash-sales:tick')->withoutOverlapping();
Schedule::call(fn () => app(CartReminders::class)->run())->hourly()->name('carts:remind')->withoutOverlapping();
Schedule::call(fn () => Inbox::prune())->dailyAt('03:37')->name('notifications:prune');

Artisan::command('km:push-keys', function () {
    $k = WebPush::newKeys();
    $this->info('Add these two lines to .env (keep the second one secret), then restart:');
    $this->line('WEBPUSH_PUBLIC_KEY='.$k['public']);
    $this->line('WEBPUSH_PRIVATE_KEY='.$k['private']);
})->purpose('Make the keys for phone notifications (Web Push)');
Schedule::call(function () {
    app(Contests::class)->settleDue();
    app(Challenges::class)->settleDue();
})->dailyAt('05:23')->name('contests:settle')->withoutOverlapping();
Schedule::call(fn () => app(Winback::class)->run())->dailyAt('10:13')->name('shop:winback')->withoutOverlapping();
