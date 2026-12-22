<?php

namespace Tests\Feature\Platform;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** What the scheduler runs, and when (shop time, Africa/Addis_Ababa). */
class ScheduleTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> */
    private function dueAt(string $when): array
    {
        $this->travelTo(Carbon::parse($when, 'Africa/Addis_Ababa'));

        return collect(app(Schedule::class)->events())
            ->filter(fn (Event $e) => $e->isDue($this->app) && $e->filtersPass($this->app))
            ->map(fn (Event $e) => (string) ($e->command ?? $e->description))->values()->all();
    }

    private function runs(array $due, string $needle): bool
    {
        return collect($due)->contains(fn ($c) => str_contains($c, $needle));
    }

    public function test_monthly_money_jobs_try_again_in_the_first_week_if_the_1st_was_missed(): void
    {
        // A server that was down (or being updated) on the 1st still pays last month.
        foreach (['2027-03-01', '2027-03-02', '2027-03-07'] as $day) {
            $this->assertTrue($this->runs($this->dueAt("$day 06:23"), 'badges:bonus'), "badge bonus runs on $day");
            $this->assertTrue($this->runs($this->dueAt("$day 05:13"), 'badges:check --top-referrer'), "top referrers on $day");
        }
        $this->assertFalse($this->runs($this->dueAt('2027-03-08 06:23'), 'badges:bonus'), 'not every day of the month');
        $this->assertFalse($this->runs($this->dueAt('2027-03-01 07:23'), 'badges:bonus'));
    }

    public function test_daily_jobs_run_at_shop_time(): void
    {
        $this->assertTrue($this->runs($this->dueAt('2027-03-05 02:17'), 'km:backup') || ! config('shop.backup_key'), 'backup at 02:17 Addis time');
        $this->assertTrue($this->runs($this->dueAt('2027-03-05 05:23'), 'contests:settle'));
        $this->assertTrue($this->runs($this->dueAt('2027-03-05 10:00'), 'memberships:sweep'), 'hourly');
    }

    public function test_every_minute_jobs_do_not_report_a_failure_when_there_is_nothing_to_do(): void
    {
        // A scheduled function that returns false counts as "failed" (logged as an error
        // every minute). Nothing to do is not a failure.
        foreach (app(Schedule::class)->events() as $e) {
            if ($e->command === null && in_array($e->description, ['flash-sales:tick', 'home:publish-due', 'heartbeat', 'page-cache-refresh', 'carts:remind', 'notifications:prune', 'contests:settle', 'shop:winback'], true)) {
                $e->run($this->app);
                $this->assertSame(0, $e->exitCode, $e->description.' reported a failure');
            }
        }
    }
}
