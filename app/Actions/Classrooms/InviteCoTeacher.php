<?php

namespace App\Actions\Classrooms;

use App\Models\Classroom;
use App\Models\ClassroomTeacher;
use App\Models\User;
use App\Notifications\CoTeacherInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Invite un co-prof par l'adresse de son compte prof. Pas de compte prof à
 * cette adresse : refus clair, et aucun compte créé en douce.
 *
 * L'invitation vit dans l'appli. L'email ne fait que prévenir : s'il ne
 * part pas, l'invitation reste visible dans « Mes classes ».
 */
class InviteCoTeacher
{
    public const NO_TEACHER_MESSAGE = 'Aucun compte prof à cette adresse. Demandez à votre collègue de créer son compte prof sur Meriz.';

    public const SELF_MESSAGE = 'Vous êtes déjà le prof responsable de cette classe.';

    public const STUDENT_MESSAGE = 'Cette personne est élève de la classe. Retirez-la des élèves avant de l’inviter comme co-prof.';

    public const DUPLICATE_MESSAGE = 'Cette personne fait déjà partie de l’équipe, ou son invitation est en attente.';

    public const FULL_MESSAGE = 'L’équipe de cette classe est complète, invitations en attente comprises. Retirez un co-prof ou annulez une invitation.';

    public function handle(Classroom $classroom, User $inviter, string $email): ClassroomTeacher
    {
        $seat = DB::transaction(function () use ($classroom, $inviter, $email) {
            // Verrou sur la classe : deux invitations simultanées ne
            // dépassent pas le plafond.
            $classroom = Classroom::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
            $invitee = User::where('email', Str::lower(trim($email)))->first();

            $this->ensure($invitee !== null && $invitee->isTeacher(), self::NO_TEACHER_MESSAGE);
            $this->ensure($invitee->id !== $classroom->teacher_id, self::SELF_MESSAGE);
            $this->ensure(! $classroom->hasMember($invitee), self::STUDENT_MESSAGE);
            $this->ensure(! $classroom->teacherSeats()->where('user_id', $invitee->id)->exists(), self::DUPLICATE_MESSAGE);

            $this->ensure($classroom->teacherSeats()->count() < (int) config('classrooms.max_teachers'), self::FULL_MESSAGE);

            $seat = new ClassroomTeacher;
            $seat->forceFill([
                'classroom_id' => $classroom->id,
                'user_id' => $invitee->id,
                'invited_by' => $inviter->id,
            ])->save();

            return $seat->setRelation('user', $invitee)->setRelation('classroom', $classroom);
        });

        try {
            $seat->user->notify(new CoTeacherInvitation($inviter, $seat->classroom));
        } catch (Throwable $exception) {
            report($exception);
        }

        return $seat;
    }

    /**
     * @phpstan-assert true $condition
     */
    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['email' => $message]);
        }
    }
}
