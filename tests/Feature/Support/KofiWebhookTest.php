<?php

namespace Tests\Feature\Support;

use App\Models\SupporterPayment;
use App\Models\User;
use App\Support\AdFree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class KofiWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.kofi.token' => 'jeton-de-test']);
    }

    /** @param  array<string, mixed>  $overrides */
    private function send(array $overrides = []): TestResponse
    {
        $data = [
            'verification_token' => 'jeton-de-test',
            'message_id' => 'm-1',
            'timestamp' => now()->toIso8601String(),
            'type' => 'Donation',
            'from_name' => 'Camille',
            'message' => 'Merci pour Meriz',
            'amount' => '3.00',
            'email' => 'camille@exemple.fr',
            'currency' => 'EUR',
            'is_subscription_payment' => false,
            'kofi_transaction_id' => 'tx-1',
            ...$overrides,
        ];

        return $this->post('/api/kofi/webhook', ['data' => json_encode($data)]);
    }

    public function test_a_wrong_token_is_refused(): void
    {
        $this->send(['verification_token' => 'faux'])->assertForbidden();
        config(['services.kofi.token' => '']);
        $this->send()->assertForbidden();

        $this->assertDatabaseCount('supporter_payments', 0);
    }

    public function test_ko_fi_needs_no_client_version(): void
    {
        config(['clients.minimum_version' => '2.0.0', 'clients.legacy_until' => '2020-01-01']);

        $this->send()->assertOk();
        $this->assertDatabaseCount('supporter_payments', 1);
    }

    public function test_a_payment_is_kept_once_and_matched_by_email(): void
    {
        $user = User::factory()->create(['email' => 'camille@exemple.fr']);

        $this->send()->assertOk();
        $this->send()->assertOk();

        $this->assertDatabaseCount('supporter_payments', 1);
        $this->assertSame($user->id, SupporterPayment::query()->first()?->user_id);
    }

    public function test_the_supporter_code_wins_over_the_email(): void
    {
        User::factory()->create(['email' => 'camille@exemple.fr']);
        $owner = User::factory()->create();
        $code = AdFree::codeFor($owner);

        $this->send(['message' => "Pour mon compte : {$code}"])->assertOk();

        $this->assertSame($owner->id, SupporterPayment::query()->first()?->user_id);
    }

    public function test_a_ko_fi_test_never_hides_ads(): void
    {
        $user = User::factory()->create(['email' => 'camille@exemple.fr']);

        $this->send(['kofi_transaction_id' => SupporterPayment::KOFI_TEST_TRANSACTION])->assertOk();

        $this->assertTrue(SupporterPayment::query()->first()?->is_test);
        $this->assertNull(AdFree::until($user));
    }

    public function test_a_private_donation_waits_with_the_anonymous_ones(): void
    {
        $this->send(['is_public' => false, 'email' => 'inconnu@exemple.fr'])->assertOk();

        $payment = SupporterPayment::query()->firstOrFail();
        $this->assertFalse($payment->is_public);
        $this->assertSame(0, SupporterPayment::query()->toMatch()->count());
        $this->assertSame(1, SupporterPayment::query()->unseen()->count());
    }

    public function test_an_unknown_donor_waits_in_the_admin(): void
    {
        $this->send(['email' => 'inconnu@exemple.fr'])->assertOk();

        $this->assertNull(SupporterPayment::query()->first()?->user_id);
    }
}
