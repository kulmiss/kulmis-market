<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Shop\FlashSales;
use App\Storefront\PageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Saved guest pages are refreshed at the minute something timed happens, not up to 15 minutes later. */
class TimedPageRefreshTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PageCache::clear();
        parent::tearDown();
    }

    public function test_a_product_launch_refreshes_the_saved_shop_page_at_launch_time(): void
    {
        config(['shop.page_cache_in_tests' => true]);
        $this->travelTo(now()->setTime(8, 59, 0));
        Product::factory()->create(['name' => 'Launch basket', 'release_at' => now()->setTime(9, 0, 0), 'status' => 'active']);
        PageCache::clear();
        $ticks = app(FlashSales::class);
        $ticks->tick(); // first run only remembers the time
        $this->get('/shop')->assertOk()->assertDontSee('Launch basket')->assertHeader('X-Page-Cache', 'stored');

        $this->travelTo(now()->setTime(9, 0, 30));
        $this->assertTrue($ticks->tick(), 'the launch counts as a change');
        $this->assertFileDoesNotExist(public_path('page-cache/shop.html'));
        $this->get('/shop')->assertSee('Launch basket');
        Cache::forget('flash_sales.tick');
    }
}
