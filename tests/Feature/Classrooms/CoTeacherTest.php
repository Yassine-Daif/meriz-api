<?php

namespace Tests\Feature\Classrooms;

use App\Actions\Account\DeleteAccount;
use App\Actions\Account\ExportAccountData;
use App\Enums\TeachingRight;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\ClassroomTeacher;
use App\Models\Submission;
use App\Models\User;
use App\Policies\ClassroomPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Ce qu'un co-prof peut faire dans une classe, droit par droit, face au
 * responsable, à un élève et à un prof étranger.
 */
class CoTeacherTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $coTeacher;

    private User $student;

    private Classroom $classroom;

    private ClassroomTeacher $seat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->teacher()->create();
        $this->coTeacher = User::factory()->teacher()->create();
        $this->student = User::factory()->create();
        $this->classroom = Classroom::factory()->for($this->owner, 'teacher')->create();
        $this->classroom->members()->attach($this->student->id);
        $this->seat = $this->seatFor($this->coTeacher, accepted: true);
    }

    private function seatFor(User $user, bool $accepted, array $rights = []): ClassroomTeacher
    {
        $seat = new ClassroomTeacher;
        $seat->forceFill([
            'classroom_id' => $this->classroom->id,
            'user_id' => $user->id,
            'invited_by' => $this->owner->id,
            'accepted_at' => $accepted ? now() : null,
            ...$rights,
        ])->save();

        return $seat;
    }

    private function withoutRight(string $column): void
    {
        $this->seat->forceFill([$column => false])->save();
    }

    public function test_co_teacher_sees_the_class_as_a_teacher_with_rights(): void
    {
        Sanctum::actingAs($this->coTeacher);

        $this->getJson('/api/classrooms/'.$this->classroom->id)
            ->assertOk()
            ->assertJsonPath('data.my_role', 'teacher')
            ->assertJsonPath('data.my_rights.owner', false)
            ->assertJsonPath('data.my_rights.grade', true)
            ->assertJsonPath('data.co_teachers.0.id', $this->coTeacher->id)
            ->assertJsonPath('data.members.0.id', $this->student->id)
            ->assertJsonMissingPath('data.pending_teachers');

        $this->getJson('/api/classrooms?role=teacher')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_student_sees_the_team_without_rights(): void
    {
        Sanctum::actingAs($this->student);

        $this->getJson('/api/classrooms/'.$this->classroom->id)
            ->assertOk()
            ->assertJsonPath('data.my_role', 'student')
            ->assertJsonMissingPath('data.my_rights')
            ->assertJsonPath('data.co_teachers.0.first_name', $this->coTeacher->first_name)
            ->assertJsonMissingPath('data.co_teachers.0.rights')
            ->assertJsonMissingPath('data.join_code');
    }

    public function test_a_pending_invitation_gives_no_access(): void
    {
        $invited = User::factory()->teacher()->create();
        $this->seatFor($invited, accepted: false);
        Sanctum::actingAs($invited);

        $this->getJson('/api/classrooms/'.$this->classroom->id)->assertNotFound();
        $this->getJson('/api/classrooms?role=teacher')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_co_teacher_sees_drafts_and_submissions(): void
    {
        $draft = Assignment::factory()->for($this->classroom)->create();
        $submission = Submission::factory()->for(Assignment::factory()->published()->for($this->classroom))->for($this->student, 'student')->create();
        Sanctum::actingAs($this->coTeacher);

        $this->getJson('/api/assignments/'.$draft->id)->assertOk();
        $this->getJson('/api/submissions/'.$submission->id)->assertOk();
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function guardedActions(): array
    {
        return [
            'corriger' => ['can_grade', 'post', '/api/submissions/{submission}/grade', 'grade'],
            'devoirs' => ['can_assign', 'post', '/api/classrooms/{classroom}/assignments', 'assign'],
            'code' => ['can_students', 'post', '/api/classrooms/{classroom}/code', 'students'],
            'cours' => ['can_library', 'post', '/api/classrooms/{classroom}/lessons', 'library'],
        ];
    }

    #[DataProvider('guardedActions')]
    public function test_each_right_can_be_withdrawn(string $column, string $method, string $uri, string $key): void
    {
        $submission = Submission::factory()->for(Assignment::factory()->published()->for($this->classroom))->for($this->student, 'student')->create();
        $uri = str_replace(['{submission}', '{classroom}'], [$submission->id, $this->classroom->id], $uri);
        $payload = ['grade' => '15/20', 'title' => 'Devoir', 'type' => 'exercise', 'name' => 'Cours'];

        Sanctum::actingAs($this->coTeacher);
        $allowed = $this->json(strtoupper($method), $uri, $payload);
        $this->assertNotContains($allowed->status(), [403, 404], $key.' devrait être permis');

        $this->withoutRight($column);
        $this->json(strtoupper($method), $uri, $payload)
            ->assertForbidden()
            ->assertJsonPath('message', ClassroomPolicy::RIGHT_MISSING_MESSAGE);
    }

    public function test_only_the_owner_renames_deletes_and_invites(): void
    {
        Sanctum::actingAs($this->coTeacher);

        $this->patchJson('/api/classrooms/'.$this->classroom->id, ['name' => 'Autre'])
            ->assertForbidden()
            ->assertJsonPath('message', ClassroomPolicy::OWNER_ONLY_MESSAGE);
        $this->deleteJson('/api/classrooms/'.$this->classroom->id)->assertForbidden();
        $this->postJson('/api/classrooms/'.$this->classroom->id.'/teachers', ['email' => 'x@example.com'])->assertForbidden();
        $this->patchJson('/api/classrooms/'.$this->classroom->id.'/teachers/'.$this->seat->id, ['grade' => false])->assertForbidden();

        $this->assertDatabaseHas('classrooms', ['id' => $this->classroom->id]);
    }

    public function test_co_teacher_cannot_join_as_student_nor_submit(): void
    {
        $assignment = Assignment::factory()->published()->for($this->classroom)->create();
        Sanctum::actingAs($this->coTeacher);

        $this->postJson('/api/classrooms/join', ['code' => $this->classroom->join_code])->assertUnprocessable();
        $this->putJson('/api/assignments/'.$assignment->id.'/submission', ['content' => '{}'])->assertForbidden();
    }

    public function test_a_foreign_teacher_sees_nothing(): void
    {
        Sanctum::actingAs(User::factory()->teacher()->create());

        $this->getJson('/api/classrooms/'.$this->classroom->id)->assertNotFound();
        $this->patchJson('/api/classrooms/'.$this->classroom->id.'/teachers/'.$this->seat->id, ['grade' => false])->assertNotFound();
    }

    public function test_grade_records_who_graded_and_old_grades_show_the_owner(): void
    {
        $submission = Submission::factory()->for(Assignment::factory()->published()->for($this->classroom))->for($this->student, 'student')->create();
        $old = Submission::factory()->graded()->for(Assignment::factory()->published()->for($this->classroom))->for($this->student, 'student')->create();

        Sanctum::actingAs($this->coTeacher);
        $this->postJson('/api/submissions/'.$submission->id.'/grade', ['grade' => '14/20'])
            ->assertOk()
            ->assertJsonPath('data.graded_by.id', $this->coTeacher->id);
        $this->assertDatabaseHas('submissions', ['id' => $submission->id, 'graded_by' => $this->coTeacher->id]);

        Sanctum::actingAs($this->student);
        $this->getJson('/api/submissions/'.$old->id)->assertOk()->assertJsonPath('data.graded_by.id', $this->owner->id);
    }

    public function test_removed_co_teacher_keeps_their_name_on_grades(): void
    {
        $submission = Submission::factory()->for(Assignment::factory()->published()->for($this->classroom))->for($this->student, 'student')->create();
        Sanctum::actingAs($this->coTeacher);
        $this->postJson('/api/submissions/'.$submission->id.'/grade', ['grade' => '12/20'])->assertOk();

        Sanctum::actingAs($this->owner);
        $this->deleteJson('/api/classrooms/'.$this->classroom->id.'/teachers/'.$this->seat->id)->assertNoContent();

        Sanctum::actingAs($this->student);
        $this->getJson('/api/submissions/'.$submission->id)->assertOk()->assertJsonPath('data.graded_by.id', $this->coTeacher->id);
        Sanctum::actingAs($this->coTeacher);
        $this->getJson('/api/classrooms/'.$this->classroom->id)->assertNotFound();
    }

    public function test_co_teacher_leaves_the_team(): void
    {
        Sanctum::actingAs($this->coTeacher);

        $this->deleteJson('/api/classrooms/'.$this->classroom->id.'/membership')
            ->assertForbidden()
            ->assertJsonPath('message', ClassroomPolicy::CO_TEACHER_LEAVE_MESSAGE);
        $this->deleteJson('/api/classrooms/'.$this->classroom->id.'/teachers/'.$this->seat->id)->assertNoContent();

        $this->assertDatabaseMissing('classroom_teacher', ['id' => $this->seat->id]);
    }

    public function test_owner_sets_rights(): void
    {
        Sanctum::actingAs($this->owner);

        $this->patchJson('/api/classrooms/'.$this->classroom->id.'/teachers/'.$this->seat->id, ['grade' => false, 'library' => false])
            ->assertOk()
            ->assertJsonPath('data.co_teachers.0.rights.grade', false)
            ->assertJsonPath('data.co_teachers.0.rights.library', false)
            ->assertJsonPath('data.co_teachers.0.rights.assign', true);
    }

    public function test_deleting_the_owner_hands_the_class_to_the_oldest_co_teacher(): void
    {
        $later = User::factory()->teacher()->create();
        $this->seatFor($later, accepted: true)->forceFill(['accepted_at' => now()->addMinute()])->save();
        $this->withoutRight('can_grade');

        app(DeleteAccount::class)->handle($this->owner);

        $classroom = $this->classroom->fresh();
        $this->assertSame($this->coTeacher->id, $classroom->teacher_id);
        $this->assertTrue($classroom->teaches($this->coTeacher->fresh(), TeachingRight::Grade));
        $this->assertDatabaseMissing('classroom_teacher', ['id' => $this->seat->id]);
        $this->assertTrue($classroom->teaches($later));
        $this->assertTrue($classroom->hasMember($this->student));
    }

    public function test_deleting_the_owner_without_co_teacher_deletes_the_class(): void
    {
        $this->seat->delete();

        app(DeleteAccount::class)->handle($this->owner);

        $this->assertDatabaseMissing('classrooms', ['id' => $this->classroom->id]);
    }

    public function test_export_lists_co_taught_classes(): void
    {
        $export = app(ExportAccountData::class)->handle($this->coTeacher);

        $this->assertSame($this->classroom->id, $export['classrooms']['co_taught'][0]['id']);
        $this->assertTrue($export['classrooms']['co_taught'][0]['rights']['grade']);
    }
}
