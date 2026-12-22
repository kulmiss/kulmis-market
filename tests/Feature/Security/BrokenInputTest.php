<?php

namespace Tests\Feature\Security;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Broken input (a list or a huge number where text belongs) gets a clear "422",
 * never a server error. Found by sending ~2,000 broken requests to every API
 * write route (a fuzz run): 35 server errors on 15 routes before this fix.
 */
class BrokenInputTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_instead_of_text_on_customer_routes(): void
    {
        $this->postJson('/api/v1/auth/register', ['first_name' => 'A', 'phone' => ['x'], 'email' => ['y'], 'password' => 'buna-time-2026x'])
            ->assertUnprocessable()->assertJsonValidationErrors(['phone', 'email']);
        $this->postJson('/api/v1/checkout', ['phone' => ['x'], 'checkout_key' => str_repeat('a', 20)])->assertStatus(422);
        $this->postJson('/api/v1/signals/payment-proof', ['phone' => ['x'], 'first_name' => 'A'])->assertStatus(422);
        $this->postJson('/api/v1/orders/KM123456/payment-options', ['phone' => ['x']])->assertNotFound();

        $p = Product::factory()->create();
        $token = $this->postJson('/api/v1/cart/items', ['product_id' => $p->id])->assertCreated()->json('token');
        $this->withHeaders(['X-Cart-Token' => $token])->postJson('/api/v1/cart/items', ['product_id' => $p->id, 'city' => ['x']])->assertSuccessful();

        $this->actingAs(User::factory()->create(), 'sanctum');
        $this->putJson('/api/v1/me', ['first_name' => 'A', 'email' => ['a' => ['b']]])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_lists_instead_of_text_on_web_forms(): void
    {
        $this->post('/register', ['first_name' => 'A', 'phone' => ['x'], 'email' => ['y'], 'password' => 'buna-time-2026x'])->assertSessionHasErrors(['phone']);
        $this->actingAs(User::factory()->create(), 'web');
        $this->post('/account/addresses', ['phone' => ['x'], 'city' => 'Adama'])->assertSessionHasErrors('phone');
    }

    public function test_numbers_and_lists_in_admin_dates_and_codes(): void
    {
        $this->actingAsAdmin();
        $p = Product::factory()->create(['price' => 200_000]);
        foreach ([1e308, -1, 12345, ['x']] as $bad) {
            $this->postJson('/api/v1/admin/flash-sales', ['product_id' => $p->id, 'price' => 150_000, 'starts_at' => $bad, 'ends_at' => $bad])->assertUnprocessable();
            $this->postJson('/api/v1/admin/flash-sales', ['product_id' => $p->id, 'price' => 150_000, 'starts_at' => '2027-03-10 10:00', 'ends_at' => $bad])->assertUnprocessable();
            $this->postJson('/api/v1/admin/contests', ['name' => 'X', 'rule' => 'new_paying_members', 'starts_at' => $bad, 'ends_at' => $bad, 'prizes' => [100]])->assertUnprocessable();
            $this->postJson('/api/v1/admin/bundles', ['name' => 'X', 'price' => 100, 'starts_at' => $bad, 'ends_at' => $bad, 'items' => []])->assertUnprocessable();
            $this->postJson('/api/v1/admin/coupons', ['code' => 'OK1', 'type' => 'percent', 'value' => 100, 'starts_at' => $bad, 'ends_at' => $bad])->assertUnprocessable();
        }
        $this->postJson('/api/v1/admin/coupons', ['code' => ['x'], 'type' => 'percent', 'value' => 100])->assertUnprocessable()->assertJsonValidationErrors('code');

        // Taking the referrer away: leaving the field out is the same as sending null.
        $member = User::factory()->create(['referrer_id' => User::factory()->create()->id]);
        $this->postJson("/api/v1/admin/referrals/members/{$member->id}/referrer", ['reason' => 'Asked by the member'])->assertOk();
        $this->assertNull($member->fresh()->referrer_id);
    }
}
