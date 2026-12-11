<?php

namespace Tests\Feature;

use App\Filament\Resources\AcademicDomains\Pages\ManageAcademicDomains;
use App\Models\AcademicDomain;
use App\Models\User;
use App\Services\AcademicEmailChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AcademicDomainsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_domain_added_in_the_admin_is_recognized_at_once(): void
    {
        $this->assertFalse(app(AcademicEmailChecker::class)->isAcademic('x@lycee-exemple.org'));

        AcademicDomain::query()->create(['pattern' => 'lycee-exemple.org']);

        $this->assertTrue(app(AcademicEmailChecker::class)->isAcademic('x@prof.lycee-exemple.org'));

        AcademicDomain::query()->where('pattern', 'lycee-exemple.org')->firstOrFail()->delete();

        $this->assertFalse(app(AcademicEmailChecker::class)->isAcademic('x@lycee-exemple.org'));
    }

    public function test_a_teacher_with_an_italian_school_address_can_register(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Rossi', 'first_name' => 'Maria', 'email' => 'maria.rossi@scuola.istruzione.it',
            'password' => 'un-mot-de-passe-solide-42', 'usage_category' => 'teacher',
        ])->assertCreated();

        $this->assertTrue(User::query()->where('email', 'maria.rossi@scuola.istruzione.it')->value('is_academic'));
    }

    public function test_webmail_and_broken_patterns_are_refused(): void
    {
        $this->assertNotNull(AcademicDomain::problemWith('gmail.com'));
        $this->assertNotNull(AcademicDomain::problemWith('yahoo.*'));
        $this->assertNotNull(AcademicDomain::problemWith('*.fr'));
        $this->assertNotNull(AcademicDomain::problemWith('fr'));
        $this->assertNotNull(AcademicDomain::problemWith('lycee exemple.fr'));
        $this->assertNull(AcademicDomain::problemWith('edu.it'));
        $this->assertNull(AcademicDomain::problemWith('ac-*.fr'));
    }

    public function test_the_admin_adds_a_domain_and_tests_an_address(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(ManageAcademicDomains::class)
            ->callAction('create', ['pattern' => ' Lycee-Exemple.ORG ', 'country' => 'France'])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('academic_domains', ['pattern' => 'lycee-exemple.org', 'added_by' => $admin->id]);

        Livewire::test(ManageAcademicDomains::class)
            ->callAction('create', ['pattern' => 'gmail.com'])
            ->assertHasActionErrors(['pattern']);

        Livewire::test(ManageAcademicDomains::class)
            ->callAction('test', ['email' => 'x@lycee-exemple.org'])
            ->assertNotified('Adresse reconnue comme scolaire');
    }

    public function test_refresh_only_counts_without_apply_and_never_removes(): void
    {
        $italian = User::factory()->create(['email' => 'eleve@lycee.edu.it']);
        $gmail = User::factory()->create(['email' => 'eleve@gmail.com']);
        $kept = User::factory()->academic()->create(['email' => 'prof@ancien-lycee.org']);

        $this->artisan('academic:refresh')->expectsOutputToContain('1 compte(s) à marquer')->assertSuccessful();
        $this->assertFalse($italian->fresh()->is_academic);

        $this->artisan('academic:refresh --apply')->expectsOutputToContain('1 compte(s) marqué(s)')->assertSuccessful();
        $this->assertTrue($italian->fresh()->is_academic);
        $this->assertFalse($gmail->fresh()->is_academic);
        $this->assertTrue($kept->fresh()->is_academic);
    }
}
