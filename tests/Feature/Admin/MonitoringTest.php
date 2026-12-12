<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\Monitoring;
use App\Filament\Widgets\AlertsWidget;
use App\Filament\Widgets\HealthSummaryWidget;
use App\Models\ContactMessage;
use App\Models\User;
use App\Services\ServerReadings;
use App\Services\StatusMonitors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    private ?string $proc = null;

    protected function tearDown(): void
    {
        if ($this->proc !== null) {
            File::deleteDirectory($this->proc);
        }
        parent::tearDown();
    }

    private function configureStatusPage(): void
    {
        config([
            'services.status_page.url' => 'https://status.example.test',
            'services.status_page.api_url' => 'http://kuma.test',
            'services.status_page.slug' => 'meriz',
        ]);
    }

    /** Kuma répond : API en panne depuis deux contrôles, Site vitrine en ligne après une coupure. */
    private function fakeKuma(): void
    {
        Http::fake([
            'kuma.test/api/status-page/meriz' => Http::response(['publicGroupList' => [
                ['name' => 'Site vitrine', 'monitorList' => [['id' => 1, 'name' => 'Site vitrine']]],
                ['name' => 'Comptes et classes (API)', 'monitorList' => [['id' => 4, 'name' => 'API']]],
            ]]),
            'kuma.test/api/status-page/heartbeat/meriz' => Http::response([
                'heartbeatList' => [
                    '1' => [
                        ['status' => 1, 'time' => '2026-12-12 08:00:00.000', 'msg' => '', 'ping' => 20],
                        ['status' => 0, 'time' => '2026-12-12 08:01:00.000', 'msg' => 'timeout', 'ping' => null],
                        ['status' => 1, 'time' => '2026-12-12 08:03:00.000', 'msg' => '', 'ping' => 40],
                    ],
                    '4' => [
                        ['status' => 1, 'time' => '2026-12-12 08:00:00.000', 'msg' => '', 'ping' => 30],
                        ['status' => 0, 'time' => '2026-12-12 08:02:00.000', 'msg' => 'HTTP 502', 'ping' => null],
                        ['status' => 0, 'time' => '2026-12-12 08:03:00.000', 'msg' => 'HTTP 502', 'ping' => null],
                    ],
                ],
                'uptimeList' => ['1_24' => 0.99, '4_24' => 0.5],
            ]),
            'kuma.test/api/badge/1/uptime/720' => Http::response('<svg><text>Uptime (720h): 99.87%</text><text>99.87%</text></svg>'),
            'kuma.test/api/badge/4/uptime/720' => Http::response('', 404),
        ]);
    }

    public function test_page_is_admin_only_and_says_when_the_status_page_is_not_configured(): void
    {
        $this->get('/admin/monitoring')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create());
        $this->get('/admin/monitoring')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->get('/admin/monitoring')->assertOk()
            ->assertSee('Page de statut non configurée.')
            ->assertSee('Mémoire');
        $this->assertNull(app(StatusMonitors::class)->snapshot());
        $this->assertSame([], app(StatusMonitors::class)->problems());
    }

    public function test_monitors_are_read_from_the_public_status_page(): void
    {
        $this->configureStatusPage();
        $this->fakeKuma();

        $snapshot = app(StatusMonitors::class)->snapshot();

        $this->assertTrue($snapshot['reachable']);
        [$site, $api] = [$snapshot['groups'][0]['monitors'][0], $snapshot['groups'][1]['monitors'][0]];
        $this->assertSame('up', $site['state']);
        $this->assertSame(0.99, $site['uptime24']);
        $this->assertEqualsWithDelta(0.9987, $site['uptime30'], 0.00001);
        $this->assertSame(30, $site['ping']);
        $this->assertSame('down', $api['state']);
        $this->assertNull($api['uptime30']);
        $this->assertSame('HTTP 502', $api['message']);

        // La panne en cours d'abord, puis celle déjà rétablie.
        $this->assertSame('API', $snapshot['incidents'][0]['monitor']);
        $this->assertNull($snapshot['incidents'][0]['end']);
        $this->assertSame('Site vitrine', $snapshot['incidents'][1]['monitor']);
        $this->assertSame('2026-12-12 08:03:00', $snapshot['incidents'][1]['end']->format('Y-m-d H:i:s'));

        $this->assertSame(['Sonde en panne : API.'], app(StatusMonitors::class)->problems());
    }

    public function test_a_reading_is_kept_thirty_seconds(): void
    {
        $this->configureStatusPage();
        $this->fakeKuma();

        app(StatusMonitors::class)->snapshot();
        app(StatusMonitors::class)->snapshot();
        Http::assertSentCount(4);

        $this->travel(StatusMonitors::CACHE_SECONDS + 1)->seconds();
        app(StatusMonitors::class)->snapshot();
        Http::assertSentCount(8);
    }

    public function test_an_unreachable_status_page_is_reported_without_crashing(): void
    {
        $this->configureStatusPage();
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $snapshot = app(StatusMonitors::class)->snapshot();

        $this->assertFalse($snapshot['reachable']);
        $this->assertSame(['La page de statut (Uptime Kuma) ne répond pas.'], app(StatusMonitors::class)->problems());

        $this->actingAs(User::factory()->admin()->create());
        $this->get('/admin/monitoring')->assertOk()->assertSee('La page de statut ne répond pas.');
    }

    public function test_page_shows_monitor_states_in_words(): void
    {
        $this->configureStatusPage();
        $this->fakeKuma();
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin/monitoring')->assertOk()
            ->assertSee('En ligne')
            ->assertSee('En panne')
            ->assertSee('toujours en cours', false)
            ->assertSee('99,87 %')
            ->assertSee('https://status.example.test/status/meriz');
    }

    public function test_dashboard_summary_lists_a_monitor_down(): void
    {
        $this->configureStatusPage();
        $this->fakeKuma();
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(HealthSummaryWidget::class)
            ->assertSee('Sonde en panne : API.')
            ->assertSee('Voir le monitoring');
    }

    public function test_dashboard_alerts_and_menu_badge_say_what_waits(): void
    {
        $this->configureStatusPage();
        $this->fakeKuma();
        ContactMessage::create(['email' => 'camille@exemple.fr', 'topic' => 'bug', 'message' => 'Le bouton ne répond pas.', 'language' => 'fr']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(AlertsWidget::class)
            ->assertSee('À traiter')
            ->assertSee('Nouveau(x), sans réponse')
            ->assertSee('Aucune demande en attente')
            ->assertSee('1 en panne')
            ->assertSee('Aucune sauvegarde complète relevée');
        $this->assertSame('1', Monitoring::getNavigationBadge());
        $this->get('/admin')->assertOk();
    }

    public function test_server_readings_come_from_proc(): void
    {
        $proc = $this->fakeProc();
        $readings = new ServerReadings($proc, sys_get_temp_dir());

        $this->assertSame(['one' => 0.5, 'five' => 3.1, 'fifteen' => 0.2, 'cpus' => 2], $readings->load());
        $this->assertSame(['total' => 4000 * 1024, 'available' => 200 * 1024, 'low' => true], $readings->memory());
        $this->assertSame(3600, $readings->uptime());
        $this->assertSame(
            ['nginx' => true, 'php-fpm' => true, 'mariadb' => true, 'reverb' => true, 'kuma' => false],
            $readings->services(),
        );
        $this->assertNotNull($readings->disk());

        $problems = $readings->problems();
        $this->assertContains('Mémoire disponible sous 10 %.', $problems);
        $this->assertContains('Charge du serveur au-dessus du nombre de processeurs.', $problems);
        $this->assertContains('Service arrêté : Supervision (Uptime Kuma).', $problems);
        $this->assertContains('Le planificateur n’est pas passé depuis plus de 5 minutes.', $problems);

        Cache::forever(ServerReadings::SCHEDULER_KEY, now()->toIso8601String());
        $this->assertNotContains('Le planificateur n’est pas passé depuis plus de 5 minutes.', $readings->problems());
    }

    public function test_missing_readings_give_null_without_alerts(): void
    {
        $readings = new ServerReadings(sys_get_temp_dir().'/meriz-proc-absent-'.uniqid(), sys_get_temp_dir().'/disque-absent-'.uniqid());

        $this->assertNull($readings->load());
        $this->assertNull($readings->memory());
        $this->assertNull($readings->uptime());
        $this->assertNull($readings->services());
        $this->assertNull($readings->disk());
        $this->assertSame([], $readings->problems());
    }

    public function test_the_scheduler_records_a_heartbeat(): void
    {
        $this->assertTrue(app(ServerReadings::class)->schedulerLate());

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertNotNull(app(ServerReadings::class)->schedulerLastRun());
        $this->assertFalse(app(ServerReadings::class)->schedulerLate());
    }

    /** Un faux /proc : 2 processeurs, mémoire basse, Kuma arrêté. */
    private function fakeProc(): string
    {
        $this->proc = sys_get_temp_dir().'/meriz-proc-'.uniqid();
        File::ensureDirectoryExists($this->proc);
        File::put($this->proc.'/loadavg', "0.50 3.10 0.20 1/200 1234\n");
        File::put($this->proc.'/cpuinfo', "processor\t: 0\nmodel name\t: x\n\nprocessor\t: 1\nmodel name\t: x\n");
        File::put($this->proc.'/meminfo', "MemTotal:        4000 kB\nMemFree:          100 kB\nMemAvailable:     200 kB\n");
        File::put($this->proc.'/uptime', "3600.42 7000.00\n");
        $processes = [
            '10' => ['nginx', 'nginx: master process'],
            '11' => ['php-fpm8.5', 'php-fpm: pool www'],
            '12' => ['mariadbd', '/usr/sbin/mariadbd'],
            '13' => ['php', "/usr/bin/php\0artisan\0reverb:start\0"],
        ];
        foreach ($processes as $pid => [$comm, $cmdline]) {
            File::ensureDirectoryExists($this->proc.'/'.$pid);
            File::put($this->proc.'/'.$pid.'/comm', $comm."\n");
            File::put($this->proc.'/'.$pid.'/cmdline', $cmdline);
        }

        return $this->proc;
    }
}
