<?php

namespace Tests\Feature\Exam;

use App\Http\Middleware\RestrictDuringExam;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Document;
use App\Models\Group;
use App\Models\User;
use App\Policies\DocumentPolicy;
use App\Policies\SubmissionPolicy;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

class ExamLockTest extends ExamTestCase
{
    public function test_during_the_exam_the_student_only_reaches_the_exam(): void
    {
        $personal = Document::factory()->for($this->alice)->create();
        $group = Group::factory()->create();
        $other = Assignment::factory()->for($this->classroom)->published()->create();

        $this->startExam();
        $documentId = $this->startWork($this->alice);

        Sanctum::actingAs($this->alice);
        foreach ([
            ['GET', '/api/documents'],
            ['GET', "/api/documents/{$personal->id}"],
            ['PATCH', "/api/documents/{$personal->id}"],
            ['POST', '/api/documents'],
            ['GET', '/api/groups'],
            ['GET', "/api/groups/{$group->id}/documents"],
            ['GET', '/api/lessons'],
            ['GET', '/api/classrooms'],
            ['GET', "/api/assignments/{$other->id}"],
            ['POST', "/api/assignments/{$other->id}/start"],
            ['GET', '/api/overview/my-assignments'],
            ['GET', '/api/me/export'],
        ] as [$method, $uri]) {
            $this->json($method, $uri, ['content' => '{}', 'name' => 'x'])
                ->assertStatus(423)
                ->assertJsonPath('message', RestrictDuringExam::MESSAGE)
                ->assertJsonPath('exam.assignment_id', $this->assignment->id);
        }

        // L'épreuve, elle, reste ouverte.
        $this->getJson('/api/me')->assertOk();
        $this->getJson("/api/assignments/{$this->assignment->id}")->assertOk();
        $this->getJson("/api/assignments/{$this->assignment->id}/interface-settings")->assertOk();
        $this->getJson("/api/documents/{$documentId}")->assertOk();
        $this->patchJson("/api/documents/{$documentId}", ['content' => '{"v":1}'])->assertOk();
        $this->getJson("/api/documents/{$documentId}/comments")->assertOk();
        $this->putJson("/api/assignments/{$this->assignment->id}/submission", ['content' => '{"v":1}'])->assertCreated();
        $this->getJson("/api/assignments/{$this->assignment->id}/submission")->assertOk();
    }

    public function test_work_is_frozen_after_submission_until_the_exam_ends(): void
    {
        $this->startExam();
        $documentId = $this->startWork($this->alice);

        $this->putJson("/api/assignments/{$this->assignment->id}/submission", ['content' => '{"v":1}'])->assertCreated();
        $this->patchJson("/api/documents/{$documentId}", ['content' => '{"v":2}'])
            ->assertForbidden()
            ->assertJsonPath('message', DocumentPolicy::EXAM_FROZEN_MESSAGE);
        $this->putJson("/api/assignments/{$this->assignment->id}/submission", ['content' => '{"v":2}'])
            ->assertForbidden()
            ->assertJsonPath('message', SubmissionPolicy::EXAM_SUBMITTED_MESSAGE);

        // Bob n'a pas rendu : il travaille encore.
        $bobDocument = $this->startWork($this->bob);
        $this->patchJson("/api/documents/{$bobDocument}", ['content' => '{"bob":1}'])->assertOk();

        $this->stopExam();
        Sanctum::actingAs($this->alice);
        $this->patchJson("/api/documents/{$documentId}", ['content' => '{"v":3}'])->assertOk();
        $this->getJson('/api/documents')->assertOk();
    }

    public function test_stopping_the_exam_gives_everything_back(): void
    {
        $personal = Document::factory()->for($this->alice)->create();
        $this->startExam();

        Sanctum::actingAs($this->alice);
        $this->getJson("/api/documents/{$personal->id}")->assertStatus(423);

        $this->stopExam();
        Sanctum::actingAs($this->alice);
        $this->getJson("/api/documents/{$personal->id}")->assertOk();
    }

    public function test_other_classrooms_and_the_teacher_are_not_restricted(): void
    {
        $outsider = User::factory()->create();
        Classroom::factory()->create()->members()->attach($outsider->id);
        $outsiderDocument = Document::factory()->for($outsider)->create();
        $teacherDocument = Document::factory()->for($this->teacher)->create();

        $this->startExam();

        Sanctum::actingAs($outsider);
        $this->getJson("/api/documents/{$outsiderDocument->id}")->assertOk();
        Sanctum::actingAs($this->teacher);
        $this->getJson("/api/documents/{$teacherDocument->id}")->assertOk();
        $this->getJson("/api/assignments/{$this->assignment->id}/submissions")->assertOk();
    }

    public function test_the_exam_document_of_another_student_stays_closed(): void
    {
        $this->startExam();
        $bobDocument = $this->startWork($this->bob);
        $this->startWork($this->alice);

        Sanctum::actingAs($this->alice);
        $this->getJson("/api/documents/{$bobDocument}")->assertStatus(423);
    }

    public function test_the_lock_costs_one_query_on_an_ordinary_route(): void
    {
        Sanctum::actingAs($this->teacher);
        $this->getJson('/api/me')->assertOk();

        $count = 0;
        DB::listen(function ($query) use (&$count) {
            if (str_contains($query->sql, 'exam_mode')) {
                $count++;
            }
        });
        $this->getJson('/api/documents')->assertOk();

        $this->assertSame(1, $count);
    }
}
