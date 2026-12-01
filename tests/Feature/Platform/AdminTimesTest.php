<?php

namespace Tests\Feature\Platform;

use App\Models\Banner;
use App\Models\Contest;
use App\Models\Coupon;
use App\Models\FlashSale;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The admin app sends times the way browsers do: in UTC with a "Z"
 * (10:00 in Addis Ababa = "07:00:00.000Z"). The shop keeps times in its
 * own time zone, so they must be turned into Addis time before saving,
 * or every sale, coupon and contest starts 3 hours early.
 */
class AdminTimesTest extends TestCase
{
    use RefreshDatabase;

    private function local(mixed $value): string
    {
        return Carbon::parse($value)->timezone(config('app.timezone'))->format('Y-m-d H:i');
    }

    public function test_flash_sale_times_from_the_browser_keep_the_local_hour(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10 08:00', 'Africa/Addis_Ababa'));
        $this->actingAsAdmin();
        $p = Product::factory()->create(['price' => 200_000]);
        $id = $this->postJson('/api/v1/admin/flash-sales', ['product_id' => $p->id, 'price' => 150_000,
            'starts_at' => '2027-03-10T07:00:00.000Z', 'ends_at' => '2027-03-10T19:00:00.000Z'])->assertCreated()->json('data.id');

        $sale = FlashSale::query()->findOrFail($id);
        $this->assertSame('2027-03-10 10:00', $this->local($sale->starts_at), 'starts at 10:00 Addis time');
        $this->assertSame('2027-03-10 22:00', $this->local($sale->ends_at));
        $this->assertSame('2027-03-10 10:00:00', (string) \DB::table('flash_sales')->where('id', $id)->value('starts_at'));

        // It is 08:00 in Addis Ababa: the sale must not be live yet (it starts at 10:00).
        $this->getJson('/api/v1/admin/flash-sales?status=live')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/flash-sales?status=scheduled')->assertOk()->assertJsonCount(1, 'data');

        // A second sale 10:30–11:00 Addis time overlaps; 22:30–23:00 does not.
        $this->postJson('/api/v1/admin/flash-sales', ['product_id' => $p->id, 'price' => 140_000,
            'starts_at' => '2027-03-10T07:30:00.000Z', 'ends_at' => '2027-03-10T08:00:00.000Z'])->assertJsonValidationErrors('starts_at');
        $this->postJson('/api/v1/admin/flash-sales', ['product_id' => $p->id, 'price' => 140_000,
            'starts_at' => '2027-03-10T19:30:00.000Z', 'ends_at' => '2027-03-10T20:00:00.000Z'])->assertCreated();
    }

    public function test_coupon_and_contest_times_from_the_browser_keep_the_local_hour(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10 08:00', 'Africa/Addis_Ababa'));
        $this->actingAsAdmin();
        $id = $this->postJson('/api/v1/admin/coupons', ['code' => 'BUNA', 'type' => 'percent', 'value' => 1_000,
            'starts_at' => '2027-03-11T21:00:00.000Z', 'ends_at' => '2027-03-12T20:59:00.000Z'])->assertCreated()->json('data.id');
        $c = Coupon::query()->findOrFail($id);
        $this->assertSame('2027-03-12 00:00', $this->local($c->starts_at), 'whole day of 12 March, Addis time');
        $this->assertSame('2027-03-12 23:59', $this->local($c->ends_at));

        $id = $this->postJson('/api/v1/admin/contests', ['name' => 'March', 'rule' => 'new_paying_members',
            'starts_at' => '2027-03-11T21:00:00Z', 'ends_at' => '2027-03-31T20:59:59+00:00', 'prizes' => [100_000]])->assertCreated()->json('data.id');
        $k = Contest::query()->findOrFail($id);
        $this->assertSame('2027-03-12 00:00', $this->local($k->starts_at));
        $this->assertSame('2027-03-31 23:59', $this->local($k->ends_at));
    }

    public function test_times_without_a_zone_are_shop_time_and_an_end_date_lasts_the_whole_day(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10 08:00', 'Africa/Addis_Ababa'));
        $this->actingAsAdmin();
        $id = $this->postJson('/api/v1/admin/coupons', ['code' => 'LOCAL', 'type' => 'percent', 'value' => 1_000,
            'starts_at' => '2027-03-12 09:00', 'ends_at' => '2027-03-13'])->assertCreated()->json('data.id');
        $c = Coupon::query()->findOrFail($id);
        $this->assertSame('2027-03-12 09:00', $this->local($c->starts_at));
        // "Ends on 13 March" in the admin: the code still works all of 13 March.
        $this->assertSame('2027-03-13 23:59:59', $c->ends_at->timezone(config('app.timezone'))->format('Y-m-d H:i:s'));

        $id = $this->postJson('/api/v1/admin/banners', ['placement' => 'home', 'title' => 'Timket sale',
            'starts_at' => '2027-03-12', 'ends_at' => '2027-03-13'])->assertCreated()->json('data.id');
        $b = Banner::query()->findOrFail($id);
        $this->assertSame('2027-03-12 00:00:00', $b->starts_at->timezone(config('app.timezone'))->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-13 23:59:59', $b->ends_at->timezone(config('app.timezone'))->format('Y-m-d H:i:s'), '"Until 13 March" includes 13 March');

        // An exact end time is kept as it is.
        $id = $this->postJson('/api/v1/admin/coupons', ['code' => 'EXACT', 'type' => 'percent', 'value' => 1_000,
            'ends_at' => '2027-03-13 18:00'])->assertCreated()->json('data.id');
        $this->assertSame('2027-03-13 18:00', $this->local(Coupon::query()->findOrFail($id)->ends_at));
    }
}
