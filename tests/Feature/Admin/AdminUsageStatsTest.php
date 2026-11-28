<?php

namespace Tests\Feature\Admin;

use App\Filament\Widgets\HealthSummaryWidget;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\DailyStat;
use App\Models\Document;
use App\Models\Submission;
use App\Models\User;
use App\Services\DailyStatsBuilder;
use App\Services\TechnicalHealth;
use App\Services\UsageMetrics;
use App\Support\ModelFeatures;
use App\Support\StatsCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class AdminUsageStatsTest extends TestCase
{
    use RefreshDatabase;

    private ?string $directory = null;

    protected function tearDown(): void
    {
        if ($this->directory !== null) {
            File::deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    /** Un dossier de relevés vide, propre à ce test. */
    private function trafficDirectory(): string
    {
        $this->directory = storage_path('framework/testing/usage-'.uniqid());
        File::ensureDirectoryExists($this->directory);
        config(['traffic.directory' => $this->directory]);

        return $this->directory;
    }

    private function activity(User $user, string $day): void
    {
        DB::table('user_activity_days')->insert(['user_id' => $user->id, 'day' => $day, 'platform' => 'web']);
    }

    public function test_an_exercise_opening_is_counted_without_anything_that_identifies(): void
    {
        $body = ['exercise' => '05-college', 'mode' => 'start'];

        $this->postJson('/api/stats/exercise-opened', $body)->assertNoContent();
        $this->postJson('/api/stats/exercise-opened', $body)->assertNoContent();
        $this->postJson('/api/stats/exercise-opened', [...$body, 'mode' => 'solution'])->assertNoContent();

        $this->assertSame(2, (int) DB::table('exercise_opens')->where($body)->value('count'));
        $this->assertSame(3, (int) DB::table('exercise_opens')->sum('count'));
        $this->assertSame(['id', 'day', 'exercise', 'mode', 'count'], Schema::getColumnListing('exercise_opens'));

        $this->postJson('/api/stats/exercise-opened', ['exercise' => '<script>', 'mode' => 'start'])->assertUnprocessable();
        $this->postJson('/api/stats/exercise-opened', ['exercise' => '05-college', 'mode' => 'autre'])->assertUnprocessable();
        $this->assertSame(3, (int) DB::table('exercise_opens')->sum('count'));
    }

    public function test_the_exercise_counter_is_open_after_the_transition_and_limited_per_address(): void
    {
        config(['clients.legacy_until' => '2020-01-01']);
        $body = ['exercise' => '01-club-de-sport', 'mode' => 'start'];

        for ($i = 0; $i < 120; $i++) {
            $this->postJson('/api/stats/exercise-opened', $body)->assertNoContent();
        }

        $this->postJson('/api/stats/exercise-opened', $body)->assertTooManyRequests();
    }

    public function test_model_features_read_the_notions_of_version_2(): void
    {
        $this->assertSame(['inheritance' => false, 'relative' => false, 'cif' => false, 'reviewed' => false], ModelFeatures::of(null));
        $this->assertSame(['inheritance' => false, 'relative' => false, 'cif' => false, 'reviewed' => false], ModelFeatures::of('pas du json'));

        $content = json_encode(['version' => 3, 'mcd' => [
            'properties' => [['id' => 'p1', 'name' => 'nom', 'status' => 'propre']],
            'entities' => [],
            'associations' => [
                ['id' => 'a1', 'legs' => [['entityId' => 'e1', 'relative' => true]], 'cifs' => []],
                ['id' => 'a2', 'legs' => [], 'cifs' => [['id' => 'c1']]],
            ],
            'specializations' => [['id' => 's1']],
        ]]);

        $this->assertSame(['inheritance' => true, 'relative' => true, 'cif' => true, 'reviewed' => true], ModelFeatures::of($content));
    }

    public function test_adoption_is_measured_for_yesterday_and_never_erased_later(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00', StatsCalendar::TIMEZONE));
        $owner = User::factory()->create();
        Document::factory()->for($owner)->create(['content' => '{"version":3,"mcd":{"specializations":[{"id":"s1"}]}}']);
        Document::factory()->for($owner)->create(['content' => '{"version":2,"mcd":{"properties":[]}}']);
        DB::table('exercise_opens')->insert(['day' => '2026-11-19', 'exercise' => '09-hotel', 'mode' => 'start', 'count' => 4]);

        $stat = app(DailyStatsBuilder::class)->build(StatsCalendar::day('2026-11-19'));
        $this->assertSame(1, $stat->docs_inheritance);
        $this->assertSame(0, $stat->docs_cif);
        $this->assertSame(4, $stat->exercises_opened);

        // Rebâti plus tard, le jour garde son relevé.
        $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00', StatsCalendar::TIMEZONE));
        $rebuilt = app(DailyStatsBuilder::class)->build(StatsCalendar::day('2026-11-19'));
        $this->assertSame(1, $rebuilt->docs_inheritance);
        $this->assertNull(app(DailyStatsBuilder::class)->build(StatsCalendar::day('2026-11-18'))->docs_inheritance);
    }

    public function test_cohorts_count_returns_and_keep_them_after_the_purge(): void
    {
        // Mercredi 18 novembre : la semaine du lundi 9 a fini sa semaine S+1.
        $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00', StatsCalendar::TIMEZONE));
        $back = User::factory()->create(['created_at' => CarbonImmutable::parse('2026-11-03 10:00', StatsCalendar::TIMEZONE)->utc()]);
        User::factory()->create(['created_at' => CarbonImmutable::parse('2026-11-04 10:00', StatsCalendar::TIMEZONE)->utc()]);
        $this->activity($back, '2026-11-01');
        $this->activity($back, '2026-11-12');

        $builder = app(DailyStatsBuilder::class);
        $builder->refreshCohorts();

        $week = DB::table('cohort_retention')->where('cohort_week', '2026-11-02')->first();
        $this->assertSame(2, (int) $week->size);
        $this->assertSame(1, (int) $week->week_1);
        $this->assertNull($week->week_4);
        $this->assertNull(DB::table('cohort_retention')->where('cohort_week', '2026-11-09')->value('week_1'));

        DB::table('user_activity_days')->delete();
        $builder->refreshCohorts();
        $this->assertSame(1, (int) DB::table('cohort_retention')->where('cohort_week', '2026-11-02')->value('week_1'));

        $cohorts = app(UsageMetrics::class)->cohorts();
        $this->assertSame('2026-11-09', $cohorts[0]['week']->toDateString());
    }

    public function test_activation_counts_a_first_document_within_seven_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00', StatsCalendar::TIMEZONE));
        $quick = User::factory()->create(['created_at' => now()->subDays(20)]);
        $late = User::factory()->create(['created_at' => now()->subDays(20)]);
        User::factory()->create(['created_at' => now()->subDays(20)]);
        User::factory()->create(['created_at' => now()->subDays(3)]);
        Document::factory()->for($quick)->create(['created_at' => now()->subDays(18)]);
        Document::factory()->for($late)->create(['created_at' => now()->subDays(5)]);

        $this->assertSame(['eligible' => 3, 'activated' => 1], app(UsageMetrics::class)->activation(30));
    }

    public function test_the_teacher_funnel_follows_each_step(): void
    {
        User::factory()->teacher()->create();
        $withClass = User::factory()->teacher()->create();
        $published = User::factory()->teacher()->create();
        Classroom::factory()->create(['teacher_id' => $withClass->id]);
        $classroom = Classroom::factory()->create(['teacher_id' => $published->id]);
        $assignment = Assignment::factory()->for($classroom)->published()->create();
        Submission::factory()->for($assignment)->create();

        $this->assertSame([
            'Comptes prof' => 3,
            'Avec une classe' => 2,
            'Avec un devoir publié' => 1,
            'Avec un rendu reçu' => 1,
        ], app(UsageMetrics::class)->teacherFunnel());
    }

    public function test_versions_use_the_latest_session_of_each_account(): void
    {
        $user = User::factory()->create();
        $old = User::factory()->create();
        $user->createToken('a')->accessToken->forceFill(['last_used_at' => now()->subDays(2), 'client_version' => '2.0.0', 'client_platform' => 'web'])->save();
        $user->createToken('b')->accessToken->forceFill(['last_used_at' => now()->subHour(), 'client_version' => '2.0.1', 'client_platform' => 'desktop'])->save();
        $old->createToken('c')->accessToken->forceFill(['last_used_at' => now()->subDay()])->save();
        User::factory()->create()->createToken('d')->accessToken->forceFill(['last_used_at' => now()->subDays(40)])->save();

        $versions = app(UsageMetrics::class)->versions();

        $this->assertCount(2, $versions);
        $this->assertContains(['version' => '2.0.1', 'platform' => 'Bureau', 'accounts' => 1], $versions);
        $this->assertContains(['version' => 'Avant 2.0', 'platform' => 'Inconnue', 'accounts' => 1], $versions);
    }

    public function test_establishments_under_three_accounts_are_never_named(): void
    {
        foreach (['a', 'b', 'c'] as $name) {
            User::factory()->create(['email' => $name.'@ac-lyon.fr', 'is_academic' => true]);
        }
        User::factory()->create(['email' => 'seul@ac-nice.fr', 'is_academic' => true]);
        User::factory()->create(['email' => 'x@ac-nice.fr', 'is_academic' => true, 'anonymized_at' => now()]);
        User::factory()->create(['email' => 'perso@exemple.fr']);

        $domains = app(UsageMetrics::class)->establishments()['domains'];

        $this->assertSame(['ac-lyon.fr' => 3], $domains['named']);
        $this->assertSame(1, $domains['others']);
    }

    public function test_health_reads_the_backup_and_peak_hours_from_the_reports(): void
    {
        $directory = $this->trafficDirectory();
        $health = app(TechnicalHealth::class);

        $this->assertNull($health->backup());
        $this->assertNull(app(UsageMetrics::class)->peakHours());
        $this->assertContains('Aucune sauvegarde complète relevée.', $health->problems());

        File::put($directory.'/live.json', json_encode([
            'generated_at' => now()->toIso8601String(),
            'backup' => ['at' => now()->subHours(30)->toIso8601String(), 'base' => 1000, 'private' => 200],
        ]));
        $this->assertTrue($health->backup()['late']);

        File::put($directory.'/api-1.json', json_encode(['statuses' => [
            ['label' => '500 - Internal Server Error', 'hits' => 2],
            ['label' => '503 - Service Unavailable', 'hits' => 4],
            ['label' => '404 - Not Found', 'hits' => 9],
        ]]));
        $this->assertSame(6, $health->serverErrors(1));
        $this->assertSame(2, $health->serverErrors(1, withMaintenance: false));
        $this->assertContains('2 erreur(s) serveur (5xx) aujourd’hui, hors maintenance.', $health->problems());
        $this->assertNull($health->serverErrors(7));

        File::put($directory.'/hours.json', json_encode(['grid' => [[1, 2]]]));
        $this->assertNull(app(UsageMetrics::class)->peakHours());
        File::put($directory.'/hours.json', json_encode(['grid' => array_fill(0, 7, array_fill(0, 24, 3))]));
        $this->assertSame(3, app(UsageMetrics::class)->peakHours()[6][23]);
    }

    public function test_usage_and_health_pages_are_admin_only_and_render_on_an_empty_base(): void
    {
        $this->get('/admin/usage')->assertRedirect('/admin/login');
        $this->get('/admin/sante')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create());
        $this->get('/admin/usage')->assertForbidden();
        $this->get('/admin/sante')->assertForbidden();

        $this->trafficDirectory();
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin/usage')->assertOk()
            ->assertSee('Retour des inscrits')
            ->assertSee('Pas encore de vague mesurée')
            ->assertSee('Club de sport');
        $this->get('/admin/sante')->assertOk()
            ->assertSee('Aucune sauvegarde complète relevée.')
            ->assertSee('Ne répond pas');
        $this->get('/admin')->assertOk();

        Livewire::test(HealthSummaryWidget::class)->assertSee('point(s) à voir')->assertSee('Voir la santé technique');
        $this->assertSame(0, DailyStat::count());
    }
}
