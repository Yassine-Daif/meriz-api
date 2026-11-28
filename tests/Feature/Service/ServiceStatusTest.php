<?php

namespace Tests\Feature\Service;

use App\Models\MaintenanceWindow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_status_is_public(): void
    {
        config(['clients.minimum_version' => '2.0.0', 'clients.legacy_until' => '2026-12-12']);

        $this->getJson('/api/status')
            ->assertOk()
            ->assertExactJson([
                'minimum_version' => '2.0.0',
                'legacy_clients_until' => '2026-12-12',
                'maintenance' => ['active' => false, 'message' => null, 'starts_at' => null, 'ends_at' => null],
            ]);
    }

    public function test_the_next_window_is_announced(): void
    {
        MaintenanceWindow::create(['message' => 'Passée', 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);
        MaintenanceWindow::create(['message' => 'Plus tard', 'starts_at' => now()->addDays(3), 'ends_at' => null]);
        $next = MaintenanceWindow::create(['message' => 'Mise à jour 2.0', 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2)]);

        $this->getJson('/api/status')
            ->assertJsonPath('maintenance.active', false)
            ->assertJsonPath('maintenance.message', 'Mise à jour 2.0')
            ->assertJsonPath('maintenance.starts_at', $next->starts_at->toIso8601String());
    }

    public function test_an_open_window_expires_six_hours_after_its_start(): void
    {
        MaintenanceWindow::create(['message' => 'Oubliée', 'starts_at' => now()->subHours(7)]);

        $this->getJson('/api/status')->assertJsonPath('maintenance.message', null);
    }

    public function test_an_edit_in_the_admin_is_seen_at_once(): void
    {
        $window = MaintenanceWindow::create(['message' => 'Avant', 'starts_at' => now()->addHour()]);
        $this->getJson('/api/status')->assertJsonPath('maintenance.message', 'Avant');

        $window->update(['message' => 'Après']);

        $this->getJson('/api/status')->assertJsonPath('maintenance.message', 'Après');
    }

    public function test_the_status_stays_open_during_maintenance(): void
    {
        $this->artisan('down')->assertSuccessful();

        try {
            $this->getJson('/api/status')->assertOk()->assertJsonPath('maintenance.active', true);
            $this->getJson('/api/health')->assertStatus(503)->assertJsonStructure(['message']);
        } finally {
            $this->artisan('up');
        }
    }

    public function test_an_admin_opens_the_announcements(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin/maintenance-windows')->assertOk();
    }

    public function test_an_ordinary_account_cannot_open_them(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/maintenance-windows')->assertForbidden();
    }
}
