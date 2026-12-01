<?php

namespace Tests\Feature\Member;

use App\Member\MemberDashboard;
use App\Models\Commission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The member's daily (30 days) and monthly (12 months) earnings charts, by shop day and month. */
class EarningsChartsTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    private function earn(User $u, string $at, int $amount, int $reversed = 0, string $status = Commission::AVAILABLE): void
    {
        $this->n++;
        DB::table('commissions')->insert(['source_type' => 'order', 'source_id' => $this->n, 'recipient_id' => $u->id, 'level' => 1, 'type' => 'products',
            'base_amount' => $amount * 10, 'rate_bps' => 1_000, 'amount' => $amount, 'reversed_amount' => $reversed, 'status' => $status,
            'created_at' => Carbon::parse($at, 'Africa/Addis_Ababa')->format('Y-m-d H:i:s'), 'updated_at' => now()]);
    }

    public function test_charts_count_each_earning_on_its_shop_day_and_month(): void
    {
        $this->travelTo(Carbon::parse('2027-03-15 12:00', 'Africa/Addis_Ababa'));
        $u = User::factory()->create();
        $this->earn($u, '2027-03-14 23:59:59', 10_000);
        $this->earn($u, '2027-03-15 00:00:00', 20_000, 5_000);   // 150 after the part taken back
        $this->earn($u, '2027-03-15 09:00:00', 30_000, 0, Commission::SKIPPED); // never counts
        $this->earn($u, '2027-02-28 23:30:00', 40_000);
        $this->earn($u, '2027-02-14 10:00:00', 1_000, 1_000, Commission::REVERSED);
        $this->earn($u, '2026-04-01 00:00:00', 7_000);          // first day of the 12-month window
        $this->earn($u, '2026-03-31 23:59:59', 9_000);          // just outside it
        $other = User::factory()->create();
        $this->earn($other, '2027-03-15 10:00:00', 99_000);

        $d = app(MemberDashboard::class);
        $daily = collect($d->daily($u))->pluck('value', 'label');
        $this->assertSame(10_000, $daily['14 Mar']);
        $this->assertSame(15_000, $daily['15 Mar']);
        $this->assertSame(40_000, $daily['28 Feb']);
        $this->assertCount(30, $daily);

        $monthly = $d->monthly($u);
        $this->assertCount(12, $monthly);
        $this->assertSame(['Apr', 7_000], [$monthly[0]['label'], $monthly[0]['value']]);
        $this->assertSame(['Feb', 40_000], [$monthly[10]['label'], $monthly[10]['value']]);
        $this->assertSame(['Mar', 25_000], [$monthly[11]['label'], $monthly[11]['value']]);

        // Sums are made by the database: a few rows come back, not every earning.
        DB::enableQueryLog();
        $d->monthly($u);
        $d->daily($u);
        $this->assertSame(2, count(DB::getQueryLog()));
    }
}
