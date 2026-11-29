<?php

namespace App\Policies;

use App\Enums\TeachingRight;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\User;
use App\Policies\Concerns\DecidesAccess;
use Illuminate\Auth\Access\Response;

class AssignmentPolicy
{
    use DecidesAccess;

    public const OWNER_ONLY_MESSAGE = 'Réservé au prof de la classe.';

    public const TRACKING_OFF_MESSAGE = 'Le suivi en direct n\'est pas activé pour ce devoir.';

    public const EXAM_OFF_MESSAGE = 'Aucun examen n\'est en cours sur ce devoir.';

    public const STUDENT_ONLY_MESSAGE = 'Seul un élève de la classe signale ses événements d\'examen.';

    public function create(User $user, Classroom $classroom): Response
    {
        return $this->teacherRight($classroom, $user, TeachingRight::Assign, fn () => $classroom->hasMember($user), self::OWNER_ONLY_MESSAGE);
    }

    public function view(User $user, Assignment $assignment): Response
    {
        return $this->allowOrHide($this->canView($user, $assignment));
    }

    public function manage(User $user, Assignment $assignment): Response
    {
        return $this->teacherRight($assignment->classroom, $user, TeachingRight::Assign, fn () => $this->canView($user, $assignment), self::OWNER_ONLY_MESSAGE);
    }

    /**
     * Lire en prof (journal d'examen, commentaires des copies) : tout prof
     * de la classe, responsable ou co-prof.
     */
    public function viewAsTeacher(User $user, Assignment $assignment): Response
    {
        return $this->reserve(
            $assignment->classroom->isTaughtBy($user),
            fn () => $this->canView($user, $assignment),
            self::OWNER_ONLY_MESSAGE,
        );
    }

    /**
     * Supprimer le commentaire d'un autre sur une copie : un prof qui a le
     * droit de corriger.
     */
    public function moderate(User $user, Assignment $assignment): Response
    {
        return $this->teacherRight($assignment->classroom, $user, TeachingRight::Grade, fn () => $this->canView($user, $assignment), self::OWNER_ONLY_MESSAGE);
    }

    public function viewSolution(User $user, Assignment $assignment): bool
    {
        if ($assignment->classroom->isTaughtBy($user)) {
            return true;
        }

        return $assignment->isPublished()
            && $assignment->solutionReleased()
            && $assignment->classroom->hasMember($user);
    }

    /**
     * Observer en direct : un prof du devoir qui peut corriger, et seulement
     * si le suivi est ouvert. Le drapeau baissé est un refus explicite, pas
     * un 404 : le prof sait très bien que son devoir existe.
     */
    public function observeLive(User $user, Assignment $assignment): Response
    {
        $classroom = $assignment->classroom;

        if ($classroom->teaches($user, TeachingRight::Grade)) {
            return $this->allowOrDeny($assignment->liveTrackingEnabled(), self::TRACKING_OFF_MESSAGE);
        }

        if ($classroom->isTaughtBy($user)) {
            return Response::deny(self::RIGHT_MISSING_MESSAGE);
        }

        return $this->denyOrHide($this->canView($user, $assignment), self::OWNER_ONLY_MESSAGE);
    }

    /**
     * Signaler un événement de séance : un élève de la classe, pendant que
     * l'examen tourne. Le prof ne signale rien, il lit la trace.
     */
    public function reportExamEvent(User $user, Assignment $assignment): Response
    {
        if ($assignment->classroom->isTaughtBy($user)) {
            return Response::deny(self::STUDENT_ONLY_MESSAGE);
        }

        if (! $this->canView($user, $assignment)) {
            return Response::denyAsNotFound();
        }

        return $this->allowOrDeny($assignment->examModeActive(), self::EXAM_OFF_MESSAGE);
    }

    public function copyBase(User $user, Assignment $assignment): Response
    {
        return $this->view($user, $assignment);
    }

    /**
     * Voir le devoir : son prof toujours, un membre de la classe seulement
     * s'il est publié. Un brouillon n'existe pas, pour un élève.
     */
    private function canView(User $user, Assignment $assignment): bool
    {
        if ($assignment->classroom->isTaughtBy($user)) {
            return true;
        }

        return $assignment->isPublished() && $assignment->classroom->hasMember($user);
    }
}
