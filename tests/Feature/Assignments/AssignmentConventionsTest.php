<?php

namespace Tests\Feature\Assignments;

use App\Models\Assignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Conventions d'un devoir et « mon réglage » : le serveur les garde et
 * les valide, sans jamais lire le contenu des travaux.
 */
class AssignmentConventionsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function settings(): array
    {
        return ['conventions' => ['sharedAttributeNames' => true, 'pluralTables' => 'en', 'foreignKeyFormat' => 'entity_key', 'mldNotation' => 'pk-fk', 'revision' => 2], 'imposed' => true];
    }

    public function test_the_teacher_sets_them_and_the_student_reads_them(): void
    {
        $assignment = Assignment::factory()->published()->create();
        Sanctum::actingAs($assignment->classroom->teacher);
        $this->patchJson('/api/assignments/'.$assignment->id, ['conventions_settings' => $this->settings()])
            ->assertOk()->assertJsonPath('data.conventions_settings', $this->settings());

        $student = User::factory()->create();
        $assignment->classroom->members()->attach($student);
        Sanctum::actingAs($student);
        $this->getJson('/api/assignments/'.$assignment->id.'/interface-settings')
            ->assertOk()->assertJsonPath('data.conventions_settings', $this->settings());
        $this->patchJson('/api/assignments/'.$assignment->id, ['conventions_settings' => null])->assertForbidden();
    }

    public function test_unknown_keys_and_values_are_refused(): void
    {
        $assignment = Assignment::factory()->create();
        Sanctum::actingAs($assignment->classroom->teacher);
        foreach ([
            ['conventions' => ['tableNames' => ['a' => 'b']], 'imposed' => true],
            ['conventions' => ['foreignKeyFormat' => 'shouting'], 'imposed' => true],
            ['conventions' => ['tablePrefix' => 'drop table;'], 'imposed' => true],
            ['imposed' => true],
            ['conventions' => []],
        ] as $settings) {
            $this->patchJson('/api/assignments/'.$assignment->id, ['conventions_settings' => $settings])->assertUnprocessable();
        }
        $this->assertNull($assignment->fresh()->conventions_settings);
    }

    public function test_a_user_keeps_a_preset_and_can_clear_it(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $preset = ['sharedAttributeNames' => true, 'tableCase' => 'snake', 'tablePrefix' => 'tbl_'];

        $this->patchJson('/api/me', ['conventions_preset' => $preset])->assertOk()->assertJsonPath('data.conventions_preset', $preset);
        $this->patchJson('/api/me', ['name' => 'Roy'])->assertOk()->assertJsonPath('data.conventions_preset', $preset);
        $this->patchJson('/api/me', ['conventions_preset' => ['keyNames' => ['a' => 'b']]])->assertUnprocessable();
        $this->patchJson('/api/me', ['conventions_preset' => null])->assertOk()->assertJsonPath('data.conventions_preset', null);
    }
}
