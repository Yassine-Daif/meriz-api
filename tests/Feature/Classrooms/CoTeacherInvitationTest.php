<?php

namespace Tests\Feature\Classrooms;

use App\Actions\Classrooms\InviteCoTeacher;
use App\Http\Controllers\CoTeacherInvitationController;
use App\Models\Classroom;
use App\Models\ClassroomTeacher;
use App\Models\User;
use App\Notifications\CoTeacherInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CoTeacherInvitationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Classroom $classroom;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->owner = User::factory()->teacher()->create();
        $this->classroom = Classroom::factory()->for($this->owner, 'teacher')->create(['name' => 'BUT 2']);
        Sanctum::actingAs($this->owner);
    }

    private function invite(string $email): TestResponse
    {
        return $this->postJson('/api/classrooms/'.$this->classroom->id.'/teachers', ['email' => $email]);
    }

    public function test_owner_invites_a_teacher_who_is_notified_and_accepts(): void
    {
        $colleague = User::factory()->teacher()->create(['email' => 'collegue@example.com']);

        $this->invite(' Collegue@Example.com ')
            ->assertCreated()
            ->assertJsonPath('data.pending_teachers.0.email', 'collegue@example.com')
            ->assertJsonPath('data.co_teachers', []);
        Notification::assertSentTo($colleague, CoTeacherInvitation::class);

        Sanctum::actingAs($colleague);
        $id = $this->getJson('/api/me/classroom-invitations')
            ->assertOk()
            ->assertJsonPath('data.0.classroom.name', 'BUT 2')
            ->assertJsonPath('data.0.teacher.id', $this->owner->id)
            ->json('data.0.id');

        $this->postJson('/api/classroom-invitations/'.$id.'/accept')
            ->assertOk()
            ->assertJsonPath('data.my_role', 'teacher')
            ->assertJsonPath('data.co_teachers.0.id', $colleague->id);
        $this->getJson('/api/me/classroom-invitations')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_unknown_address_or_student_account_is_refused_clearly(): void
    {
        User::factory()->create(['email' => 'eleve@example.com']);

        $this->invite('personne@example.com')
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', InviteCoTeacher::NO_TEACHER_MESSAGE);
        $this->invite('eleve@example.com')
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', InviteCoTeacher::NO_TEACHER_MESSAGE);

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('classroom_teacher', 0);
        Notification::assertNothingSent();
    }

    public function test_self_duplicate_and_member_are_refused(): void
    {
        $colleague = User::factory()->teacher()->create();
        $memberTeacher = User::factory()->teacher()->create();
        $this->classroom->members()->attach($memberTeacher->id);

        $this->invite($this->owner->email)->assertJsonPath('errors.email.0', InviteCoTeacher::SELF_MESSAGE);
        $this->invite($memberTeacher->email)->assertJsonPath('errors.email.0', InviteCoTeacher::STUDENT_MESSAGE);
        $this->invite($colleague->email)->assertCreated();
        $this->invite($colleague->email)->assertJsonPath('errors.email.0', InviteCoTeacher::DUPLICATE_MESSAGE);
    }

    public function test_team_size_is_bounded(): void
    {
        config(['classrooms.max_teachers' => 2]);

        $this->invite(User::factory()->teacher()->create()->email)->assertCreated();
        $this->invite(User::factory()->teacher()->create()->email)->assertCreated();
        $this->invite(User::factory()->teacher()->create()->email)
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', InviteCoTeacher::FULL_MESSAGE);
    }

    public function test_decline_and_cancel(): void
    {
        $colleague = User::factory()->teacher()->create();
        $other = User::factory()->teacher()->create();
        $this->invite($colleague->email)->assertCreated();
        $this->invite($other->email)->assertCreated();
        $declined = ClassroomTeacher::where('user_id', $colleague->id)->firstOrFail();
        $cancelled = ClassroomTeacher::where('user_id', $other->id)->firstOrFail();

        $this->deleteJson('/api/classrooms/'.$this->classroom->id.'/teachers/'.$cancelled->id)->assertNoContent();

        Sanctum::actingAs($colleague);
        $this->deleteJson('/api/classroom-invitations/'.$declined->id)->assertNoContent();

        $this->assertDatabaseCount('classroom_teacher', 0);
    }

    public function test_someone_else_cannot_accept_an_invitation(): void
    {
        $colleague = User::factory()->teacher()->create();
        $this->invite($colleague->email)->assertCreated();
        $seat = ClassroomTeacher::firstOrFail();

        Sanctum::actingAs(User::factory()->teacher()->create());
        $this->postJson('/api/classroom-invitations/'.$seat->id.'/accept')->assertNotFound();
        $this->deleteJson('/api/classroom-invitations/'.$seat->id)->assertNotFound();

        $this->assertNull($seat->fresh()->accepted_at);
    }

    public function test_a_member_cannot_accept_until_they_leave(): void
    {
        $colleague = User::factory()->teacher()->create();
        $this->invite($colleague->email)->assertCreated();
        $this->classroom->members()->attach($colleague->id);

        Sanctum::actingAs($colleague);
        $this->postJson('/api/classroom-invitations/'.ClassroomTeacher::firstOrFail()->id.'/accept')
            ->assertUnprocessable()
            ->assertJsonPath('errors.invitation.0', CoTeacherInvitationController::MEMBER_MESSAGE);
    }

    public function test_a_failing_mail_keeps_the_invitation(): void
    {
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('smtp'));
        $colleague = User::factory()->teacher()->create();

        $this->invite($colleague->email)->assertCreated();

        $this->assertDatabaseHas('classroom_teacher', ['user_id' => $colleague->id, 'accepted_at' => null]);
    }
}
