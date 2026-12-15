<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\SupporterPayments\Pages\ManageSupporterPayments;
use App\Filament\Widgets\AlertsWidget;
use App\Models\ContactMessage;
use App\Models\Sponsor;
use App\Models\SupporterPayment;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Annonces, demandes d'annonce et soutiens Ko-fi dans l'admin : les écrans
 * s'affichent, et un soutien se rattache à la main.
 */
class AdvertisingAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_screens_render_with_data(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Sponsor::query()->create([
            'advertiser' => 'Hébergeur', 'title' => 'Titre', 'text' => 'Texte', 'url' => 'https://h.example',
            'starts_on' => now()->toDateString(), 'ends_on' => now()->addDays(3)->toDateString(),
        ]);
        ContactMessage::query()->create([
            'email' => 'a@exemple.fr', 'topic' => 'annonce', 'message' => 'Une annonce pour les développeurs web.', 'language' => 'fr',
            'details' => ['company' => 'Hébergeur', 'website' => 'https://h.example', 'siret' => null, 'plan' => 'launch', 'start' => null, 'visual' => null],
        ]);
        SupporterPayment::query()->create([
            'kofi_transaction_id' => 'tx-1', 'amount' => '3.00', 'currency' => 'EUR', 'type' => 'Donation', 'paid_at' => now(),
        ]);

        $this->get('/admin')->assertOk();
        Livewire::test(AlertsWidget::class)->assertSee('Demandes d’annonce')->assertSee('Soutiens à rattacher');
        $this->get('/admin/sponsors')->assertOk()->assertSee('Hébergeur');
        $this->get('/admin/supporter-payments?activeTab=a-rattacher')->assertOk();
        $this->get('/admin/supporter-payments?activeTab=anonymes')->assertOk();
        $this->get('/admin/supporter-payments?activeTab=tests')->assertOk();
        $this->get('/admin/contact-messages?activeTab=annonces')->assertOk()->assertSee('Demande d');
        $this->get('/admin/contact-messages/'.ContactMessage::query()->value('id'))->assertOk()->assertSee('Lancement');
    }

    public function test_a_payment_is_attached_by_hand(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $donor = User::factory()->create(['email' => 'donateur@exemple.fr']);
        $payment = SupporterPayment::query()->create([
            'kofi_transaction_id' => 'tx-2', 'amount' => '3.00', 'currency' => 'EUR', 'type' => 'Donation', 'paid_at' => now(),
        ]);

        Livewire::test(ManageSupporterPayments::class)
            ->callAction(TestAction::make('attach')->table($payment), ['user_id' => $donor->id])
            ->assertHasNoActionErrors();

        $this->assertSame($donor->id, $payment->fresh()?->user_id);
    }

    public function test_details_mark_seen_and_a_test_leaves_the_list(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $payment = SupporterPayment::query()->create([
            'kofi_transaction_id' => 'tx-3', 'amount' => '5.00', 'currency' => 'EUR', 'type' => 'Donation',
            'message' => 'Bravo pour Meriz', 'paid_at' => now(),
        ]);
        $other = SupporterPayment::query()->create([
            'kofi_transaction_id' => 'tx-4', 'amount' => '3.00', 'currency' => 'EUR', 'type' => 'Donation', 'paid_at' => now(),
        ]);

        Livewire::test(ManageSupporterPayments::class)
            ->mountAction(TestAction::make('view')->table($payment))
            ->assertSee('Bravo pour Meriz');
        $this->assertNotNull($payment->fresh()?->seen_at);

        Livewire::test(ManageSupporterPayments::class)
            ->callAction(TestAction::make('test')->table($other))
            ->assertHasNoActionErrors()
            ->assertCanNotSeeTableRecords([$other]);
        $this->assertTrue($other->fresh()?->is_test);
        $this->assertSame(0, SupporterPayment::query()->unseen()->count());
    }
}
