<?php

namespace App\Policies;

use App\Enums\TeachingRight;
use App\Models\Classroom;
use App\Models\User;
use App\Policies\Concerns\DecidesAccess;
use Illuminate\Auth\Access\Response;

class ClassroomPolicy
{
    use DecidesAccess;

    public const TEACHER_ONLY_MESSAGE = 'Seul un compte prof peut créer une classe.';

    public const OWNER_ONLY_MESSAGE = 'Réservé au prof de la classe.';

    public const OWNER_CANNOT_LEAVE_MESSAGE = 'Le prof ne peut pas quitter sa propre classe.';

    public const CO_TEACHER_LEAVE_MESSAGE = 'Un co-prof quitte l’équipe enseignante, pas la classe.';

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): Response
    {
        return $this->allowOrDeny($user->isTeacher(), self::TEACHER_ONLY_MESSAGE);
    }

    public function view(User $user, Classroom $classroom): Response
    {
        return $this->allowOrHide($classroom->isTaughtBy($user) || $classroom->hasMember($user));
    }

    /**
     * Renommer, supprimer, régler l'équipe : le prof responsable seul.
     */
    public function manage(User $user, Classroom $classroom): Response
    {
        return $this->reserve(
            $classroom->isOwnedBy($user),
            fn () => $classroom->isTaughtBy($user) || $classroom->hasMember($user),
            self::OWNER_ONLY_MESSAGE,
        );
    }

    /**
     * Régénérer le code, retirer un élève : le responsable, ou un co-prof
     * qui a gardé ce droit.
     */
    public function manageStudents(User $user, Classroom $classroom): Response
    {
        return $this->teacherRight($classroom, $user, TeachingRight::Students, fn () => $classroom->hasMember($user), self::OWNER_ONLY_MESSAGE);
    }

    /**
     * Quitter une classe : un membre peut, le prof non — il la supprime.
     * Un co-prof quitte l'équipe enseignante, pas la classe. Le refus est
     * explicite, il sait que la classe existe.
     */
    public function leave(User $user, Classroom $classroom): Response
    {
        if ($classroom->isOwnedBy($user)) {
            return Response::deny(self::OWNER_CANNOT_LEAVE_MESSAGE);
        }

        if ($classroom->isTaughtBy($user)) {
            return Response::deny(self::CO_TEACHER_LEAVE_MESSAGE);
        }

        return $this->allowOrHide($classroom->hasMember($user));
    }
}
