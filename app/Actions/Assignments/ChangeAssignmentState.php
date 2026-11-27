<?php

namespace App\Actions\Assignments;

use App\Enums\AssignmentStatus;
use App\Models\Assignment;
use App\Models\ExamEvent;
use App\Models\User;
use App\Services\ExamSession;
use Illuminate\Validation\ValidationException;

/**
 * Publication et libération du corrigé. Ces champs ne s'écrivent qu'ici.
 */
class ChangeAssignmentState
{
    public const NO_SOLUTION_MESSAGE = 'Ce devoir n\'a pas de corrigé à libérer.';

    public const EXAM_DRAFT_MESSAGE = 'Publiez le devoir avant de lancer l\'examen.';

    public function __construct(private ExamSession $exams) {}

    public function publish(Assignment $assignment): Assignment
    {
        if (! $assignment->isPublished()) {
            $assignment->forceFill([
                'status' => AssignmentStatus::Published,
                'published_at' => now(),
            ])->save();
        }

        return $assignment;
    }

    public function unpublish(Assignment $assignment): Assignment
    {
        // Un devoir caché ne peut pas tenir des élèves en examen.
        $assignment->forceFill([
            'status' => AssignmentStatus::Draft,
            'published_at' => null,
            'exam_mode' => false,
        ])->save();

        return $assignment;
    }

    /**
     * @throws ValidationException
     */
    public function releaseSolution(Assignment $assignment): Assignment
    {
        if (! $assignment->hasSolution()) {
            throw ValidationException::withMessages(['solution_content' => self::NO_SOLUTION_MESSAGE]);
        }

        if (! $assignment->solutionReleased()) {
            $assignment->forceFill(['solution_released_at' => now()])->save();
        }

        return $assignment;
    }

    /**
     * Ouvre le suivi en direct. L'élève le voit aussitôt dans le devoir.
     */
    public function enableLiveTracking(Assignment $assignment): Assignment
    {
        if (! $assignment->liveTrackingEnabled()) {
            $assignment->forceFill([
                'live_tracking' => true,
                'live_tracking_enabled_at' => now(),
            ])->save();
        }

        return $assignment;
    }

    public function disableLiveTracking(Assignment $assignment): Assignment
    {
        $assignment->forceFill([
            'live_tracking' => false,
            'live_tracking_enabled_at' => null,
        ])->save();

        return $assignment;
    }

    /**
     * Lance l'examen, ou change les outils rendus s'il tourne déjà. Les deux
     * gestes entrent dans la trace.
     *
     * @param  array{learn: bool, copy: bool, export_image: bool, export_model: bool}  $settings
     *
     * @throws ValidationException
     */
    public function startExam(Assignment $assignment, User $teacher, array $settings): Assignment
    {
        if (! $assignment->isPublished()) {
            throw ValidationException::withMessages(['exam_mode' => self::EXAM_DRAFT_MESSAGE]);
        }

        $running = $assignment->examModeActive();

        $assignment->forceFill([
            'exam_mode' => true,
            'exam_mode_started_at' => $running ? $assignment->exam_mode_started_at : now(),
            'exam_settings' => $settings,
        ])->save();

        $this->exams->record(
            $assignment,
            $teacher,
            $running ? ExamEvent::EXAM_UPDATED : ExamEvent::EXAM_STARTED,
            details: ['settings' => $settings],
        );

        return $assignment;
    }

    /**
     * Arrête l'examen. La date de début reste : elle situe la séance dans la
     * trace, que le prof relit après coup.
     */
    public function stopExam(Assignment $assignment, User $teacher): Assignment
    {
        if ($assignment->examModeActive()) {
            $assignment->forceFill(['exam_mode' => false])->save();
            $this->exams->record($assignment, $teacher, ExamEvent::EXAM_STOPPED);
        }

        return $assignment;
    }

    public function withholdSolution(Assignment $assignment): Assignment
    {
        $assignment->forceFill(['solution_released_at' => null])->save();

        return $assignment;
    }
}
