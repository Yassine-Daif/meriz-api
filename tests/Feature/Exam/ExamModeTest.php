<?php

namespace Tests\Feature\Exam;

use App\Models\Assignment;
use App\Models\User;
use App\Policies\AssignmentPolicy;
use Laravel\Sanctum\Sanctum;

class ExamModeTest extends ExamTestCase
{
    public function test_teacher_starts_updates_and_stops_the_exam(): void
    {
        $this->startExam(['learn' => true]);
        $fresh = $this->assignment->fresh();
        $this->assertTrue($fresh->examModeActive());
        $this->assertNotNull($fresh->exam_mode_started_at);
        $this->assertSame(['learn' => true, 'copy' => false, 'export_image' => false, 'export_model' => false], $fresh->examSettings());

        // Changer les outils garde l'heure de début.
        $startedAt = $fresh->exam_mode_started_at->toIso8601String();
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-mode", ['settings' => ['copy' => true]])
            ->assertOk()
            ->assertJsonPath('data.exam_mode_started_at', $startedAt)
            ->assertJsonPath('data.exam_settings.copy', true)
            ->assertJsonPath('data.exam_settings.learn', false);

        $this->stopExam();
        $this->assertFalse($this->assignment->fresh()->examModeActive());
    }

    public function test_student_sees_the_flag_but_cannot_change_it(): void
    {
        $this->startExam();

        Sanctum::actingAs($this->alice);
        $this->getJson("/api/assignments/{$this->assignment->id}")
            ->assertOk()
            ->assertJsonPath('data.exam_mode', true)
            ->assertJsonPath('data.exam_settings.learn', false);
        $this->deleteJson("/api/assignments/{$this->assignment->id}/exam-mode")
            ->assertStatus(423);
    }

    public function test_only_the_teacher_manages_the_exam(): void
    {
        Sanctum::actingAs($this->alice);
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-mode")
            ->assertForbidden()
            ->assertJsonPath('message', AssignmentPolicy::OWNER_ONLY_MESSAGE);

        Sanctum::actingAs(User::factory()->teacher()->create());
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-mode")->assertNotFound();
        $this->getJson("/api/assignments/{$this->assignment->id}/exam-events")->assertNotFound();

        $this->assertFalse($this->assignment->fresh()->examModeActive());
    }

    public function test_a_draft_cannot_be_put_in_exam_mode(): void
    {
        $draft = Assignment::factory()->for($this->classroom)->create();

        Sanctum::actingAs($this->teacher);
        $this->postJson("/api/assignments/{$draft->id}/exam-mode")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('exam_mode');
    }

    public function test_settings_are_validated(): void
    {
        Sanctum::actingAs($this->teacher);
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-mode", ['settings' => ['learn' => 'oui']])
            ->assertJsonValidationErrors('settings.learn');
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-mode", ['settings' => ['shell' => true]])
            ->assertJsonValidationErrors('settings');
    }

    public function test_unpublishing_ends_the_exam(): void
    {
        $this->startExam();

        Sanctum::actingAs($this->teacher);
        $this->deleteJson("/api/assignments/{$this->assignment->id}/publication")->assertOk();

        $this->assertFalse($this->assignment->fresh()->examModeActive());
        Sanctum::actingAs($this->alice);
        $this->getJson('/api/documents')->assertOk();
    }

    public function test_my_exam_tells_the_student_what_is_running(): void
    {
        Sanctum::actingAs($this->alice);
        $this->getJson('/api/me/exam')->assertOk()->assertExactJson(['data' => null]);

        $this->startExam(['export_image' => true]);
        $documentId = $this->startWork($this->alice);

        $this->getJson('/api/me/exam')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.assignment_id', $this->assignment->id)
            ->assertJsonPath('data.classroom_id', $this->classroom->id)
            ->assertJsonPath('data.document_id', $documentId)
            ->assertJsonPath('data.submitted', false)
            ->assertJsonPath('data.settings.export_image', true);

        // Le prof n'est pas membre de sa classe : jamais en examen.
        Sanctum::actingAs($this->teacher);
        $this->getJson('/api/me/exam')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_interface_settings_carry_the_exam_state(): void
    {
        $this->startExam(['copy' => true]);

        Sanctum::actingAs($this->alice);
        $this->getJson("/api/assignments/{$this->assignment->id}/interface-settings")
            ->assertOk()
            ->assertJsonPath('data.exam.active', true)
            ->assertJsonPath('data.exam.settings.copy', true);
    }
}
