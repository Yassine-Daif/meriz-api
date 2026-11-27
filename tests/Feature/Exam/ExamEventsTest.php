<?php

namespace Tests\Feature\Exam;

use App\Models\ExamEvent;
use App\Policies\AssignmentPolicy;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

class ExamEventsTest extends ExamTestCase
{
    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function trace(): array
    {
        Sanctum::actingAs($this->teacher);

        return collect($this->getJson("/api/assignments/{$this->assignment->id}/exam-events")->assertOk()->json('data'))
            ->map(fn (array $event) => [$event['type'], $event['source'], $event['user']['first_name']])
            ->all();
    }

    public function test_the_server_traces_the_session(): void
    {
        $this->startExam();
        $documentId = $this->startWork($this->alice);

        // Trois enregistrements rapprochés : une seule ligne.
        foreach (range(1, 3) as $version) {
            $this->patchJson("/api/documents/{$documentId}", ['content' => "{\"v\":{$version}}"])->assertOk();
        }
        $this->getJson('/api/groups')->assertStatus(423);
        $this->getJson('/api/lessons')->assertStatus(423);
        $this->putJson("/api/assignments/{$this->assignment->id}/submission", ['content' => '{"v":3}'])->assertCreated();
        $this->stopExam();

        $this->assertSame([
            [ExamEvent::EXAM_STARTED, ExamEvent::SERVER, $this->teacher->first_name],
            [ExamEvent::WORK_OPENED, ExamEvent::SERVER, 'Alice'],
            [ExamEvent::WORK_SAVED, ExamEvent::SERVER, 'Alice'],
            [ExamEvent::BLOCKED, ExamEvent::SERVER, 'Alice'],
            [ExamEvent::SUBMITTED, ExamEvent::SERVER, 'Alice'],
            [ExamEvent::EXAM_STOPPED, ExamEvent::SERVER, $this->teacher->first_name],
        ], $this->trace());
    }

    public function test_the_trace_names_the_refused_route_without_email(): void
    {
        $this->startExam();
        Sanctum::actingAs($this->alice);
        $this->getJson('/api/groups')->assertStatus(423);

        Sanctum::actingAs($this->teacher);
        $event = $this->getJson("/api/assignments/{$this->assignment->id}/exam-events")->json('data.1');
        $this->assertSame('GET api/groups', $event['details']['route']);
        $this->assertArrayNotHasKey('email', $event['user']);
    }

    public function test_nothing_is_traced_outside_an_exam(): void
    {
        $documentId = $this->startWork($this->alice);
        $this->patchJson("/api/documents/{$documentId}", ['content' => '{"v":1}'])->assertOk();

        $this->assertSame(0, ExamEvent::count());
    }

    public function test_the_browser_reports_focus_changes_as_client_events(): void
    {
        $this->startExam();

        Sanctum::actingAs($this->alice);
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-events", ['type' => ExamEvent::FOCUS_LOST])->assertNoContent();
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-events", ['type' => ExamEvent::FOCUS_BACK])->assertNoContent();
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-events", ['type' => ExamEvent::SUBMITTED])
            ->assertJsonValidationErrors('type');

        $this->assertSame([
            [ExamEvent::EXAM_STARTED, ExamEvent::SERVER, $this->teacher->first_name],
            [ExamEvent::FOCUS_LOST, ExamEvent::CLIENT, 'Alice'],
            [ExamEvent::FOCUS_BACK, ExamEvent::CLIENT, 'Alice'],
        ], $this->trace());
    }

    public function test_reporting_needs_a_running_exam_and_a_student(): void
    {
        Sanctum::actingAs($this->alice);
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-events", ['type' => ExamEvent::FOCUS_LOST])
            ->assertForbidden()
            ->assertJsonPath('message', AssignmentPolicy::EXAM_OFF_MESSAGE);

        $this->startExam();
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-events", ['type' => ExamEvent::FOCUS_LOST])
            ->assertForbidden()
            ->assertJsonPath('message', AssignmentPolicy::STUDENT_ONLY_MESSAGE);
    }

    public function test_reporting_is_rate_limited(): void
    {
        $this->startExam();
        RateLimiter::clear('exam-events:minute:'.$this->alice->id);

        Sanctum::actingAs($this->alice);
        foreach (range(1, 30) as $i) {
            $this->postJson("/api/assignments/{$this->assignment->id}/exam-events", ['type' => ExamEvent::FOCUS_LOST])->assertNoContent();
        }
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-events", ['type' => ExamEvent::FOCUS_LOST])
            ->assertTooManyRequests();
    }

    public function test_the_journal_reads_only_what_is_new(): void
    {
        $this->startExam();
        $this->travel(2)->minutes();
        Sanctum::actingAs($this->alice);
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-events", ['type' => ExamEvent::FOCUS_LOST])->assertNoContent();

        Sanctum::actingAs($this->teacher);
        $after = now()->subMinute()->toIso8601String();
        $this->getJson("/api/assignments/{$this->assignment->id}/exam-events?after=".urlencode($after))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', ExamEvent::FOCUS_LOST);
    }

    public function test_the_student_takes_their_trace_with_the_account_export(): void
    {
        $this->startExam();
        Sanctum::actingAs($this->alice);
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-events", ['type' => ExamEvent::FOCUS_LOST])->assertNoContent();
        $this->stopExam();

        Sanctum::actingAs($this->alice);
        $export = json_decode($this->get('/api/me/export')->streamedContent(), true);
        $this->assertSame([ExamEvent::FOCUS_LOST], array_column($export['exam_events'], 'type'));
    }

    public function test_deleting_the_account_deletes_the_trace(): void
    {
        $this->startExam();
        Sanctum::actingAs($this->alice);
        $this->postJson("/api/assignments/{$this->assignment->id}/exam-events", ['type' => ExamEvent::FOCUS_LOST])->assertNoContent();

        $this->alice->delete();

        $this->assertSame(0, ExamEvent::where('user_id', $this->alice->id)->count());
    }
}
