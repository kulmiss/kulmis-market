<?php

namespace Tests;

use App\Models\User;
use App\Support\Features;
use App\Support\Settings;
use App\Support\Totp;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // TEST_NOW=2028-02-29T23:30:00 runs the whole suite as if "today" were that
        // moment (local time), so month ends, leap days and midnight are tested on purpose.
        $fixedNow = getenv('TEST_NOW');
        if (is_string($fixedNow) && $fixedNow !== '') {
            $this->travelTo(Carbon::parse($fixedNow, config('app.timezone')));
        }
        // Like the real cache (file/redis): values are serialized and objects are
        // refused (serializable_classes = false), so caching a model fails here too.
        config(['cache.stores.array.serialize' => true]);
        app('cache')->forgetDriver('array');
        Features::flush();
        Settings::flush();
    }

    protected function tearDown(): void
    {
        // Trusted hosts are static on the request class: a test that switches to
        // production must not leave them set for the next test.
        Request::setTrustedHosts([]);
        parent::tearDown();
    }

    /** A Super Admin (or other role) with 2FA confirmed, signed in. */
    protected function actingAsAdmin(string $role = 'super_admin'): User
    {
        $user = User::factory()->role($role)->create();
        $user->forceFill(['two_factor_secret' => Totp::generateSecret(), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($user, 'web');

        return $user;
    }
}
