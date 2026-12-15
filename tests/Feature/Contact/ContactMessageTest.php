<?php

namespace Tests\Feature\Contact;

use App\Filament\Resources\ContactMessages\Pages\ManageContactMessages;
use App\Models\ContactMessage;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ContactMessageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Camille',
            'email' => 'camille@exemple.fr',
            'topic' => 'question',
            'message' => 'Bonjour, comment importer un fichier Looping dans Meriz ?',
            'language' => 'fr',
            'website' => '',
            'elapsed' => 12000,
            ...$overrides,
        ];
    }

    public function test_a_message_is_kept_for_the_admin(): void
    {
        $this->postJson('/api/contact', $this->payload())
            ->assertStatus(202)
            ->assertExactJson(['message' => 'Message reçu.']);

        $this->assertDatabaseHas('contact_messages', [
            'email' => 'camille@exemple.fr',
            'topic' => 'question',
            'handled_at' => null,
        ]);
    }

    public function test_invalid_fields_are_refused(): void
    {
        $this->postJson('/api/contact', $this->payload([
            'email' => 'pas-une-adresse',
            'topic' => 'pub',
            'message' => 'Trop court',
            'language' => 'de',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['email', 'topic', 'message', 'language']);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_an_advertising_request_keeps_its_details(): void
    {
        $details = [
            'company' => 'Hébergeur Exemple', 'website' => 'https://hebergeur.example', 'siret' => '',
            'plan' => 'quarter', 'start' => '2027-02-01', 'visual' => '', 'charter' => '1',
        ];

        $this->postJson('/api/contact', $this->payload(['topic' => 'annonce', 'message' => 'Un hébergement MySQL pour les étudiants et les développeurs.', 'details' => $details]))
            ->assertStatus(202);

        $message = ContactMessage::query()->firstOrFail();
        $this->assertSame('annonce', $message->topic);
        $this->assertSame('quarter', $message->details['plan'] ?? null);
        $this->assertArrayNotHasKey('charter', $message->details ?? []);
    }

    public function test_an_advertising_request_needs_its_details_and_the_charter(): void
    {
        $this->postJson('/api/contact', $this->payload(['topic' => 'annonce', 'details' => ['company' => 'X', 'website' => 'pas une adresse', 'plan' => 'year']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['details.website', 'details.plan', 'details.charter']);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_an_ordinary_message_ignores_details(): void
    {
        $this->postJson('/api/contact', $this->payload(['details' => ['company' => 'X']]))->assertStatus(202);

        $this->assertNull(ContactMessage::query()->firstOrFail()->details);
    }

    public function test_a_filled_trap_answers_the_same_and_keeps_nothing(): void
    {
        $this->postJson('/api/contact', $this->payload(['website' => 'https://spam.example']))
            ->assertStatus(202)
            ->assertExactJson(['message' => 'Message reçu.']);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_a_form_filled_in_under_three_seconds_keeps_nothing(): void
    {
        $this->postJson('/api/contact', $this->payload(['elapsed' => 800]))->assertStatus(202);
        $this->postJson('/api/contact', $this->payload(['elapsed' => null]))->assertStatus(202);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_the_fourth_message_in_an_hour_is_refused(): void
    {
        foreach (range(1, 3) as $attempt) {
            $this->postJson('/api/contact', $this->payload())->assertStatus(202);
        }

        $this->postJson('/api/contact', $this->payload())->assertTooManyRequests();
        $this->assertDatabaseCount('contact_messages', 3);
    }

    public function test_the_admin_reads_and_handles_a_message(): void
    {
        $message = ContactMessage::create([
            'email' => 'camille@exemple.fr',
            'topic' => 'bug',
            'message' => '<script>alert(1)</script> Le bouton Générer ne répond pas.',
            'language' => 'fr',
        ]);
        $this->actingAs(User::factory()->admin()->create());

        $page = $this->get('/admin/contact-messages')->assertOk();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $page->getContent());

        Livewire::test(ManageContactMessages::class)
            ->callAction(TestAction::make('handle')->table($message));

        $this->assertNotNull($message->fresh()->handled_at);
    }

    public function test_an_ordinary_account_cannot_read_them(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/contact-messages')->assertForbidden();
    }

    public function test_messages_older_than_a_year_are_pruned(): void
    {
        $old = ContactMessage::create($this->payload());
        $old->forceFill(['created_at' => now()->subMonths(13)])->save();
        $recent = ContactMessage::create($this->payload());

        $this->artisan('model:prune', ['--model' => [ContactMessage::class]])->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }
}
