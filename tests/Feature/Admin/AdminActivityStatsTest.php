<?php

namespace Tests\Feature\Admin;

use App\Filament\Widgets\Growth\SignupStatsWidget;
use App\Filament\Widgets\LiveActivityWidget;
use App\Models\Assignment;
use App\Models\DailyStat;
use App\Models\User;
use App\Services\DailyStatsBuilder;
use App\Services\GrowthMetrics;
use App\Services\LiveActivity;
use App\Support\StatsCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class AdminActivityStatsTest extends TestCase
{
    use RefreshDatabase;

    private function activity(User $user, string $day, string $platform = 'web'): void
    {
        DB::table('user_activity_days')->insert(['user_id' => $user->id, 'day' => $day, 'platform' => $platform]);
    }

    public function test_an_authenticated_call_records_one_activity_day_and_the_client(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('appli');
        $headers = ['X-Meriz-Platform' => 'desktop', 'X-Meriz-Version' => '2.0.0'];

        $this->withToken($token->plainTextToken)->withHeaders($headers)->getJson('/api/me')->assertOk();
        $this->withToken($token->plainTextToken)->withHeaders($headers)->getJson('/api/me')->assertOk();

        $this->assertSame(1, DB::table('user_activity_days')->count());
        $this->assertDatabaseHas('user_activity_days', [
            'user_id' => $user->id,
            'day' => StatsCalendar::today()->toDateString(),
            'platform' => 'desktop',
        ]);
        $token->accessToken->refresh();
        $this->assertSame('desktop', $token->accessToken->client_platform);
        $this->assertSame('2.0.0', $token->accessToken->client_version);
    }

    public function test_an_old_client_is_recorded_as_unknown_and_a_guest_is_not_recorded(): void
    {
        $this->getJson('/api/status')->assertOk();
        $this->assertSame(0, DB::table('user_activity_days')->count());

        $user = User::factory()->create();
        $this->withToken($user->createToken('ancienne')->plainTextToken)
            ->withHeaders(['X-Meriz-Platform' => '<script>'])
            ->getJson('/api/me')->assertOk();

        $this->assertDatabaseHas('user_activity_days', ['user_id' => $user->id, 'platform' => 'unknown']);
    }

    public function test_daily_stats_count_distinct_actives_and_signups_in_paris_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00', StatsCalendar::TIMEZONE));
        $day = StatsCalendar::day('2026-11-19');

        // 23:30 à Paris le 19 = 22:30 UTC : compte le 19, pas le 20.
        User::factory()->create(['created_at' => CarbonImmutable::parse('2026-11-19 23:30', StatsCalendar::TIMEZONE)->utc()]);
        User::factory()->teacher()->unverified()->create(['created_at' => CarbonImmutable::parse('2026-11-19 08:00', StatsCalendar::TIMEZONE)->utc()]);
        User::factory()->create(['created_at' => CarbonImmutable::parse('2026-11-20 00:30', StatsCalendar::TIMEZONE)->utc()]);

        $alice = User::factory()->create(['created_at' => now()->subMonth()]);
        $bob = User::factory()->create(['created_at' => now()->subMonth()]);
        $carol = User::factory()->create(['created_at' => now()->subMonth()]);
        $this->activity($alice, '2026-10-10');
        $this->activity($alice, '2026-11-19');
        $this->activity($alice, '2026-11-19', 'desktop');
        $this->activity($bob, '2026-11-15');
        $this->activity($carol, '2026-10-25');

        $stat = app(DailyStatsBuilder::class)->build($day);
        app(DailyStatsBuilder::class)->build($day);

        $this->assertSame(1, DailyStat::count());
        $this->assertSame(2, $stat->signups);
        $this->assertSame(1, $stat->signups_teacher);
        $this->assertSame(1, $stat->verified_signups);
        $this->assertSame(1, $stat->active_day);
        $this->assertSame(1, $stat->active_web);
        $this->assertSame(1, $stat->active_desktop);
        $this->assertSame(2, $stat->active_week);
        $this->assertSame(3, $stat->active_month);
    }

    public function test_windows_that_start_before_the_measure_stay_empty(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00', StatsCalendar::TIMEZONE));
        $this->activity(User::factory()->create(), '2026-11-17');

        $before = app(DailyStatsBuilder::class)->build(StatsCalendar::day('2026-11-16'));
        $after = app(DailyStatsBuilder::class)->build(StatsCalendar::day('2026-11-19'));

        $this->assertNull($before->active_day);
        $this->assertSame(0, $after->active_day);
        $this->assertNull($after->active_week);
        $this->assertNull($after->active_month);
    }

    public function test_the_command_backfills_and_purges_old_activity_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00', StatsCalendar::TIMEZONE));
        $user = User::factory()->create();
        $this->activity($user, '2026-10-10');
        $this->activity($user, '2026-11-01');

        $this->artisan('meriz:daily-stats', ['--backfill' => 2])->assertSuccessful();

        $this->assertSame(['2026-11-17', '2026-11-18', '2026-11-19'], DailyStat::orderBy('day')->get()->map(fn ($stat) => $stat->day->toDateString())->all());
        $this->assertSame(['2026-11-01'], DB::table('user_activity_days')->pluck('day')->map(fn ($day) => substr((string) $day, 0, 10))->all());

        $this->artisan('meriz:daily-stats', ['--day' => '19/11/2026'])->assertFailed();
        $this->artisan('meriz:daily-stats', ['--backfill' => 'abc'])->assertFailed();
    }

    public function test_change_never_divides_by_zero_and_says_the_trend_in_words(): void
    {
        $this->assertSame('flat', GrowthMetrics::change(0, 0)['trend']);
        $this->assertSame('up', GrowthMetrics::change(3, 0)['trend']);
        $this->assertStringContainsString('hausse de 50 %', GrowthMetrics::change(3, 2)['text']);
        $this->assertStringContainsString('baisse de 50 %', GrowthMetrics::change(1, 2)['text']);
    }

    public function test_categories_and_verified_rate_leave_deleted_accounts_out(): void
    {
        User::factory()->create(['usage_category' => 'teacher']);
        User::factory()->unverified()->create(['usage_category' => 'professional']);
        User::factory()->create(['usage_category' => null]);
        User::factory()->create(['usage_category' => 'teacher', 'anonymized_at' => now()]);

        $metrics = app(GrowthMetrics::class);

        $this->assertSame(1, $metrics->categories()['Enseignants']);
        $this->assertSame(1, $metrics->categories()['Professionnels']);
        $this->assertSame(1, $metrics->categories()['Non renseignée']);
        $this->assertSame(67, $metrics->verifiedRate());
    }

    public function test_live_activity_counts_each_recent_account_once(): void
    {
        $student = User::factory()->create();
        $teacher = User::factory()->teacher()->create();
        $idle = User::factory()->create();

        foreach ([[$student, 'web'], [$student, 'desktop'], [$teacher, 'desktop']] as [$user, $platform]) {
            $user->createToken('t')->accessToken->forceFill(['last_used_at' => now()->subMinute(), 'client_platform' => $platform])->save();
        }
        $idle->createToken('t')->accessToken->forceFill(['last_used_at' => now()->subHour()])->save();
        Assignment::factory()->published()->create(['exam_mode' => true]);

        $live = app(LiveActivity::class);
        $accounts = $live->activeAccounts();

        $this->assertSame(2, $accounts['total']);
        $this->assertSame(['student' => 1, 'teacher' => 1], $accounts['roles']);
        $this->assertSame(2, $accounts['platforms']['desktop'] + $accounts['platforms']['web']);
        $this->assertSame(1, $live->examsRunning());
        $this->assertNull($live->coEditions());
    }

    public function test_visitors_are_read_only_when_fresh(): void
    {
        $directory = storage_path('framework/testing/live-'.uniqid());
        File::ensureDirectoryExists($directory);
        config(['traffic.directory' => $directory]);

        try {
            $live = app(LiveActivity::class);
            $this->assertNull($live->visitors());

            File::put($directory.'/live.json', json_encode(['generated_at' => now()->toIso8601String(), 'site' => 4, 'app' => 2]));
            $this->assertSame(4, $live->visitors()['site']);

            File::put($directory.'/live.json', json_encode(['generated_at' => now()->subHour()->toIso8601String(), 'site' => 4, 'app' => 2]));
            $this->assertNull($live->visitors());

            File::put($directory.'/live.json', 'pas du json');
            $this->assertNull($live->visitors());
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_growth_page_is_admin_only_and_widgets_render_on_an_empty_base(): void
    {
        $this->get('/admin/croissance')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create())->get('/admin/croissance')->assertForbidden();

        config(['traffic.directory' => storage_path('framework/testing/no-traffic')]);
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin/croissance')->assertOk()->assertSee('Croissance')->assertSee('Comment ces chiffres sont faits');
        $this->get('/admin')->assertOk();

        Livewire::test(LiveActivityWidget::class)
            ->assertSee('Comptes actifs, 5 dernières minutes')
            ->assertSee('Indisponible : le serveur temps réel ne répond pas.')
            ->assertSee('Pas de mesure récente');
        Livewire::test(SignupStatsWidget::class)
            ->assertSee('7 derniers jours')
            ->assertSee('Non renseignée');
    }
}
