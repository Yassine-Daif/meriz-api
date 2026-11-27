<?php

namespace Tests\Feature\Exam;

use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Une classe, son prof, deux élèves et un devoir publié : le décor commun
 * des tests du mode examen.
 */
abstract class ExamTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $teacher;

    protected User $alice;

    protected User $bob;

    protected Classroom $classroom;

    protected Assignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = User::factory()->teacher()->create();
        $this->alice = User::factory()->create(['name' => 'Martin', 'first_name' => 'Alice']);
        $this->bob = User::factory()->create(['name' => 'Durand', 'first_name' => 'Bob']);

        $this->classroom = Classroom::factory()->for($this->teacher, 'teacher')->create();
        $this->classroom->members()->attach([$this->alice->id, $this->bob->id]);

        $this->assignment = Assignment::factory()->for($this->classroom)->published()->withBase()->create();
    }

    /**
     * @param  array<string, bool>  $settings
     */
    protected function startExam(array $settings = []): void
    {
        Sanctum::actingAs($this->teacher);
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-mode", ['settings' => $settings])
            ->assertOk()
            ->assertJsonPath('data.exam_mode', true);
    }

    protected function stopExam(): void
    {
        Sanctum::actingAs($this->teacher);
        $this->deleteJson("/api/assignments/{$this->assignment->id}/exam-mode")
            ->assertOk()
            ->assertJsonPath('data.exam_mode', false);
    }

    /** L'élève commence son travail d'examen, et reçoit l'id du document. */
    protected function startWork(User $student): string
    {
        Sanctum::actingAs($student);

        return $this->postJson("/api/assignments/{$this->assignment->id}/start")
            ->assertSuccessful()
            ->json('data.id');
    }
}
