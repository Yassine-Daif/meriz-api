<?php

namespace Tests\Feature\Sponsors;

use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Models\Sponsor;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SponsorTest extends TestCase
{
    use RefreshDatabase;

    /** @param  array<string, mixed>  $overrides */
    private function sponsor(array $overrides = []): Sponsor
    {
        return Sponsor::query()->create([
            'advertiser' => 'Hébergeur Exemple',
            'title' => 'Votre base MySQL en ligne',
            'text' => 'Un hébergement simple pour vos projets.',
            'url' => 'https://hebergeur.example/meriz',
            'starts_on' => now()->subDay()->toDateString(),
            'ends_on' => now()->addDays(10)->toDateString(),
            ...$overrides,
        ]);
    }

    public function test_without_sponsor_the_answer_is_null(): void
    {
        $this->sponsor(['starts_on' => now()->subDays(20)->toDateString(), 'ends_on' => now()->subDays(5)->toDateString()]);

        $this->getJson('/api/sponsor')->assertOk()->assertExactJson(['sponsor' => null]);
    }

    public function test_the_current_sponsor_is_returned_and_its_views_counted(): void
    {
        $sponsor = $this->sponsor();

        $this->getJson('/api/sponsor')->assertOk()
            ->assertJsonPath('sponsor.title', 'Votre base MySQL en ligne')
            ->assertJsonPath('sponsor.image_url', null)
            ->assertJsonPath('sponsor.click_url', url("/api/sponsor/{$sponsor->id}/go"));
        $this->getJson('/api/sponsor')->assertOk();

        $this->assertSame(2, $sponsor->total('views'));
        $this->assertSame(0, $sponsor->total('clicks'));
        $this->assertSame(1, DB::table('sponsor_stats')->count());
    }

    public function test_a_click_is_counted_then_redirected(): void
    {
        $sponsor = $this->sponsor();

        $this->get("/api/sponsor/{$sponsor->id}/go")->assertRedirect('https://hebergeur.example/meriz');

        $this->assertSame(1, $sponsor->total('clicks'));
    }

    public function test_the_image_is_served_by_meriz(): void
    {
        Storage::fake(Sponsor::IMAGE_DISK);
        Storage::disk(Sponsor::IMAGE_DISK)->put('sponsors/logo.png', 'png');
        $sponsor = $this->sponsor(['image_path' => 'sponsors/logo.png']);

        $this->get("/api/sponsor/{$sponsor->id}/image")->assertOk()->assertHeader('Cache-Control', 'max-age=86400, public');
        $this->get('/api/sponsor/'.$this->sponsor(['starts_on' => now()->addMonths(2)->toDateString(), 'ends_on' => now()->addMonths(3)->toDateString()])->id.'/image')->assertNotFound();
    }

    public function test_two_periods_cannot_overlap(): void
    {
        $this->sponsor(['starts_on' => '2027-01-01', 'ends_on' => '2027-01-31']);

        $this->assertTrue(Sponsor::overlaps('2027-01-31', '2027-02-28'));
        $this->assertFalse(Sponsor::overlaps('2027-02-01', '2027-02-28'));

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        Livewire::test(ManageSponsors::class)
            ->callAction(TestAction::make('create'), [
                'advertiser' => 'Autre', 'title' => 'Titre', 'text' => 'Texte', 'url' => 'https://autre.example',
                'starts_on' => '2027-01-15', 'ends_on' => '2027-02-15',
            ])
            ->assertHasActionErrors(['ends_on']);
        $this->assertSame(1, Sponsor::query()->count());
    }
}
