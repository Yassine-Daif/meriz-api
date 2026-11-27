<?php

namespace App\Http\Controllers;

use App\Actions\Assignments\ChangeAssignmentState;
use App\Http\Requests\Exams\IndexExamEventsRequest;
use App\Http\Requests\Exams\StartExamRequest;
use App\Http\Requests\Exams\StoreExamEventRequest;
use App\Http\Resources\AssignmentResource;
use App\Http\Resources\ExamEventResource;
use App\Models\Assignment;
use App\Models\ExamEvent;
use App\Services\ExamSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * Mode examen : le prof le pose et le lève, le serveur restreint l'élève
 * (voir RestrictDuringExam) et tient la trace de la séance.
 */
class ExamModeController extends Controller
{
    /** Plafond d'une lecture du journal. */
    private const EVENTS_LIMIT = 500;

    public function start(StartExamRequest $request, Assignment $assignment, ChangeAssignmentState $state): AssignmentResource
    {
        return $this->assignment($state->startExam($assignment, $request->user(), $request->settings()));
    }

    public function stop(Request $request, Assignment $assignment, ChangeAssignmentState $state): AssignmentResource
    {
        Gate::authorize('manage', $assignment);

        return $this->assignment($state->stopExam($assignment, $request->user()));
    }

    /**
     * Le journal de la séance, du plus ancien au plus récent. Avec after,
     * seulement ce qui est arrivé depuis : le tableau du prof se complète
     * sans tout relire.
     */
    public function events(IndexExamEventsRequest $request, Assignment $assignment): AnonymousResourceCollection
    {
        $after = $request->validated('after');

        $events = $assignment->examEvents()
            ->with('user')
            ->when($after !== null, fn ($query) => $query->where('occurred_at', '>', Carbon::parse($after)))
            ->latest('occurred_at')
            ->latest('id')
            ->limit(self::EVENTS_LIMIT)
            ->get()
            ->reverse()
            ->values();

        return ExamEventResource::collection($events);
    }

    /**
     * Ce que le navigateur de l'élève signale. Rangé comme signalé par le
     * client : indicatif, jamais une preuve.
     */
    public function report(StoreExamEventRequest $request, Assignment $assignment, ExamSession $exams): Response
    {
        $exams->record($assignment, $request->user(), $request->validated('type'), ExamEvent::CLIENT);

        return response()->noContent();
    }

    /**
     * L'examen en cours pour l'utilisateur connecté, ou null. C'est ce que
     * l'application lit pour se réduire : elle ne décide pas seule.
     */
    public function mine(Request $request, ExamSession $exams): JsonResponse
    {
        $user = $request->user();
        $exam = $exams->activeFor($user);

        $data = $exam === null ? null : [
            'assignment_id' => $exam->id,
            'classroom_id' => $exam->classroom_id,
            'title' => $exam->title,
            'started_at' => $exam->exam_mode_started_at?->toIso8601String(),
            'settings' => $exam->examSettings(),
            'document_id' => $exams->documentId($exam, $user),
            'submitted' => $exam->submissions()->where('user_id', $user->id)->exists(),
        ];

        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }

    private function assignment(Assignment $assignment): AssignmentResource
    {
        $assignment->loadMissing('classroom');

        return (new AssignmentResource($assignment))->detailed();
    }
}
