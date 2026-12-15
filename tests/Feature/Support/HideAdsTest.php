<?php

namespace Tests\Feature\Support;

use App\Models\SupporterPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HideAdsTest extends TestCase
{
    use RefreshDatabase;

    private function pay(User $user, string $amount, string $paidAt): void
    {
        SupporterPayment::query()->create([
            'kofi_transaction_id' => uniqid('tx-', true), 'user_id' => $user->id, 'amount' => $amount,
            'currency' => 'EUR', 'type' => 'Donation', 'paid_at' => $paidAt,
        ]);
    }

    public function test_hiding_ads_needs_a_recent_donation_of_three(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->pay($user, '2.99', now()->toIso8601String());

        $this->patchJson('/api/me/support', ['hide_ads' => true])
            ->assertUnprocessable()->assertJsonPath('errors.hide_ads.0', 'not_supporter');

        $this->pay($user, '3.00', now()->subDays(2)->toIso8601String());

        $this->patchJson('/api/me/support', ['hide_ads' => true])
            ->assertOk()->assertJsonPath('support.hide_ads', true);
        $this->getJson('/api/me')->assertJsonPath('data.support.hide_ads', true)
            ->assertJsonPath('data.support.code', $user->fresh()?->supporter_code);
    }

    public function test_the_right_expires_after_thirty_days(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->pay($user, '5.00', now()->subDays(31)->toIso8601String());
        $user->forceFill(['hide_ads' => true])->save();

        $this->getJson('/api/me')
            ->assertJsonPath('data.support.hide_ads', false)
            ->assertJsonPath('data.support.ads_free_until', null);
        $this->patchJson('/api/me/support', ['hide_ads' => true])->assertUnprocessable();
    }

    public function test_turning_it_off_is_always_allowed(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->patchJson('/api/me/support', ['hide_ads' => false])
            ->assertOk()->assertJsonPath('support.hide_ads', false);
        $this->assertNotNull($user->fresh()?->supporter_code);
    }
}
