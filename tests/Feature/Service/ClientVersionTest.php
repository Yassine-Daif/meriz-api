<?php

namespace Tests\Feature\Service;

use App\Http\Middleware\CheckClientVersion;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Document;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Une application trop ancienne ne doit plus écrire, et un client d'avant
 * la 2.0 ne doit pas effacer des données qu'il ne connaît pas.
 */
class ClientVersionTest extends TestCase
{
    use RefreshDatabase;

    private const V2 = '{"version":2,"mcd":{"properties":[{"id":"p1","name":"nom"}],"entities":[],"associations":[]}}';

    private const V3 = '{"version":3,"mcd":{"properties":[],"entities":[],"associations":[],"specializations":[]}}';

    private const REVIEWED = '{"version":2,"mcd":{"properties":[{"id":"p1","name":"nom","status":"propre"}],"entities":[],"associations":[]}}';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    private function document(string $content): Document
    {
        return Document::factory()->for($this->user)->create(['content' => $content]);
    }

    public function test_a_current_client_writes(): void
    {
        config(['clients.minimum_version' => '2.0.0', 'clients.legacy_until' => '2020-01-01']);
        $document = $this->document(self::V3);

        $this->withHeader('X-Meriz-Version', '2.0.0')
            ->patchJson("/api/documents/{$document->id}", ['content' => self::V3])
            ->assertOk();
    }

    public function test_a_client_under_the_minimum_is_refused_with_426(): void
    {
        config(['clients.minimum_version' => '2.1.0']);
        $document = $this->document(self::V2);

        $this->withHeader('X-Meriz-Version', '2.0.9')
            ->patchJson("/api/documents/{$document->id}", ['content' => self::V2])
            ->assertStatus(426)
            ->assertJsonPath('message', CheckClientVersion::MESSAGE)
            ->assertJsonPath('minimum_version', '2.1.0');

        $this->assertSame(self::V2, $document->fresh()->content);
    }

    private const NAMED = '{"version":2,"mcd":{"properties":[],"entities":[],"associations":[],"conventions":{"sharedAttributeNames":true,"revision":2,"foreignKeyFormat":"entity_key"}}}';

    private const FIRST_CONVENTIONS = '{"version":2,"mcd":{"properties":[],"entities":[],"associations":[],"conventions":{"sharedAttributeNames":true,"pluralTables":"en"}}}';

    public function test_a_client_older_than_the_naming_rules_cannot_overwrite_them(): void
    {
        config(['clients.feature_versions' => ['naming' => '2.0.15', 'sql' => '2.1.0']]);
        $document = $this->document(self::NAMED);

        $this->withHeader('X-Meriz-Version', '2.0.14')
            ->patchJson("/api/documents/{$document->id}", ['content' => self::V2])
            ->assertStatus(426)
            ->assertJsonPath('minimum_version', '2.0.15');
        $this->patchJson("/api/documents/{$document->id}", ['content' => self::V2])->assertStatus(426);
        $this->assertSame(self::NAMED, $document->fresh()->content);

        $this->withHeader('X-Meriz-Version', '2.0.15')
            ->patchJson("/api/documents/{$document->id}", ['content' => self::NAMED])
            ->assertOk();
    }

    public function test_the_conventions_history_is_protected_too(): void
    {
        config(['clients.feature_versions' => ['naming' => '2.0.15', 'sql' => '2.1.0']]);
        $logged = '{"version":2,"mcd":{"properties":[],"entities":[],"associations":[]},"conventionsLog":[{"id":"e1","at":"2026-12-16T10:00:00Z","by":{"id":1,"name":"Camille"},"changes":[{"rule":"tableCase","before":null,"after":"snake"}]}]}';
        $document = $this->document($logged);

        $this->withHeader('X-Meriz-Version', '2.0.14')
            ->patchJson("/api/documents/{$document->id}", ['content' => self::V2])
            ->assertStatus(426);
    }

    public function test_sqlite_and_sql_options_need_the_2_1_client(): void
    {
        config(['clients.feature_versions' => ['naming' => '2.0.15', 'sql' => '2.1.0']]);
        $sqlite = '{"version":2,"mcd":{"properties":[],"entities":[],"associations":[]},"mpd":{"dialect":"sqlite","overrides":{}}}';
        $actions = '{"version":2,"mcd":{"properties":[],"entities":[],"associations":[]},"mpd":{"dialect":"mysql","overrides":{},"foreignKeyActions":{"g":{"onDelete":"cascade"}}}}';

        foreach ([$sqlite, $actions] as $content) {
            $document = $this->document($content);
            $this->withHeader('X-Meriz-Version', '2.0.15')
                ->patchJson("/api/documents/{$document->id}", ['content' => self::V2])
                ->assertStatus(426)
                ->assertJsonPath('minimum_version', '2.1.0');
            $this->withHeader('X-Meriz-Version', '2.1.0')
                ->patchJson("/api/documents/{$document->id}", ['content' => $content])
                ->assertOk();
        }
    }

    public function test_the_first_conventions_stay_open_to_older_clients(): void
    {
        config(['clients.feature_versions' => ['naming' => '2.0.15', 'sql' => '2.1.0']]);
        $document = $this->document(self::FIRST_CONVENTIONS);

        $this->withHeader('X-Meriz-Version', '2.0.14')
            ->patchJson("/api/documents/{$document->id}", ['content' => self::FIRST_CONVENTIONS])
            ->assertOk();
    }

    public function test_reading_is_never_refused(): void
    {
        config(['clients.minimum_version' => '9.0.0', 'clients.legacy_until' => '2020-01-01']);
        $document = $this->document(self::V3);

        $this->getJson("/api/documents/{$document->id}")->assertOk();
        $this->withHeader('X-Meriz-Version', '1.0.0')->getJson('/api/me')->assertOk();
    }

    public function test_logging_out_stays_open_to_an_old_client(): void
    {
        config(['clients.legacy_until' => '2020-01-01']);

        $this->postJson('/api/auth/logout')->assertSuccessful();
    }

    public function test_the_site_contact_form_stays_open_after_the_transition(): void
    {
        config(['clients.legacy_until' => '2020-01-01']);

        $this->postJson('/api/contact', [
            'email' => 'visiteur@exemple.fr',
            'topic' => 'question',
            'message' => 'Une question envoyée depuis le site, sans version.',
            'language' => 'fr',
            'elapsed' => 5000,
        ])->assertStatus(202);
    }

    public function test_an_old_client_writes_during_the_transition(): void
    {
        config(['clients.legacy_until' => now()->addDays(14)->toDateString()]);
        $document = $this->document(self::V2);

        $this->patchJson("/api/documents/{$document->id}", ['content' => self::V2])->assertOk();
        $this->postJson('/api/documents', ['name' => 'Neuf', 'content' => self::V2])->assertCreated();
    }

    public function test_an_old_client_still_writes_on_the_last_day(): void
    {
        config(['clients.legacy_until' => now()->toDateString()]);
        $document = $this->document(self::V2);

        $this->patchJson("/api/documents/{$document->id}", ['content' => self::V2])->assertOk();
    }

    public function test_an_old_client_is_refused_after_the_transition(): void
    {
        config(['clients.legacy_until' => now()->subDay()->toDateString()]);
        $document = $this->document(self::V2);

        $this->patchJson("/api/documents/{$document->id}", ['content' => self::V2])->assertStatus(426);
        $this->postJson('/api/documents', ['name' => 'Neuf', 'content' => self::V2])->assertStatus(426);
    }

    public function test_an_old_client_cannot_overwrite_a_version_3_document(): void
    {
        $document = $this->document(self::V3);

        $this->putJson("/api/documents/{$document->id}", ['name' => 'x', 'content' => self::V2])->assertStatus(426);

        $this->assertSame(self::V3, $document->fresh()->content);
    }

    public function test_an_old_client_cannot_overwrite_review_statuses(): void
    {
        $document = $this->document(self::REVIEWED);

        $this->patchJson("/api/documents/{$document->id}", ['content' => self::V2])->assertStatus(426);

        $this->assertSame(self::REVIEWED, $document->fresh()->content);
    }

    public function test_an_old_client_cannot_overwrite_a_rich_submission(): void
    {
        $classroom = Classroom::factory()->create();
        $classroom->members()->attach($this->user->id);
        $assignment = Assignment::factory()->for($classroom)->published()->create(['due_at' => now()->addWeek()]);
        Submission::factory()->for($assignment)->for($this->user, 'student')->create(['content' => self::V3]);
        $url = "/api/assignments/{$assignment->id}/submission";

        $this->putJson($url, ['content' => self::V2])->assertStatus(426);
        $this->withHeader('X-Meriz-Version', '2.0.0')->putJson($url, ['content' => self::V2])->assertOk();
    }

    public function test_a_malformed_version_counts_as_an_old_client(): void
    {
        $document = $this->document(self::V3);

        $this->withHeader('X-Meriz-Version', 'abc')
            ->patchJson("/api/documents/{$document->id}", ['content' => self::V2])
            ->assertStatus(426);
    }

    public function test_an_unknown_document_keeps_its_404(): void
    {
        $this->patchJson('/api/documents/01JZZZZZZZZZZZZZZZZZZZZZZZ', ['content' => self::V2])->assertNotFound();
    }
}
