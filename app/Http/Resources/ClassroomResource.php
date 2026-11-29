<?php

namespace App\Http\Resources;

use App\Enums\TeachingRight;
use App\Models\Classroom;
use App\Models\ClassroomTeacher;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une classe, vue par un de ses profs ou par un membre.
 *
 * Les profs (responsable et co-profs) voient la date d'arrivée des membres
 * et les droits de l'équipe. Le code de la classe va au responsable et aux
 * co-profs qui gèrent les élèves. Les invitations en attente, au
 * responsable seul. Les personnes sont rendues en profil public : jamais
 * d'email de connexion, sauf celui que le responsable a lui-même tapé pour
 * inviter.
 *
 * Champs ajoutés pour les co-profs : my_rights, co_teachers et
 * pending_teachers. Un ancien client les ignore. my_role reste « teacher »
 * ou « student ».
 *
 * @mixin Classroom
 */
class ClassroomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isOwner = $this->isOwnedBy($user);
        $isTeacher = $isOwner || $this->isTaughtBy($user);
        $rights = $isTeacher ? $this->rightsOf($user, $isOwner) : [];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'my_role' => $isTeacher ? 'teacher' : 'student',
            'my_rights' => $this->when($isTeacher, fn () => ['owner' => $isOwner, ...$rights]),
            'join_code' => $this->when($isOwner || ($rights[TeachingRight::Students->value] ?? false), fn () => $this->join_code),
            'members_count' => $this->whenCounted('members'),
            'teacher' => new PublicProfileResource($this->whenLoaded('teacher')),
            'co_teachers' => $this->whenLoaded('coTeachers', fn () => $this->coTeachers->map(
                fn (ClassroomTeacher $seat) => [
                    ...(new PublicProfileResource($seat->user))->toArray($request),
                    ...($isTeacher ? ['seat_id' => $seat->id, 'rights' => $seat->rights(), 'accepted_at' => $seat->accepted_at?->toIso8601String()] : []),
                ],
            )->values()),
            'pending_teachers' => $this->when($isOwner && $this->relationLoaded('teacherInvitations'), fn () => $this->teacherInvitations->map(
                fn (ClassroomTeacher $seat) => [
                    'id' => $seat->id,
                    'email' => $seat->user->email,
                    'name' => $seat->user->name,
                    'first_name' => $seat->user->first_name,
                    'invited_at' => $seat->created_at?->toIso8601String(),
                ],
            )->values()),
            'members' => $this->whenLoaded('members', fn () => $this->members->map(
                fn (User $member) => [
                    ...(new PublicProfileResource($member))->toArray($request),
                    ...($isTeacher ? ['joined_at' => $member->membership->created_at?->toIso8601String()] : []),
                ],
            )->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Une classe en détail, avec ce que son lecteur a le droit de voir :
     * l'équipe pour tous, les invitations en attente pour le responsable.
     */
    public static function detailed(Classroom $classroom, User $viewer): self
    {
        $classroom->load([
            'teacher',
            'coTeachers.user',
            'members' => fn ($query) => $query->orderBy('name')->orderBy('first_name'),
        ])->loadCount('members');

        if ($classroom->isOwnedBy($viewer)) {
            $classroom->load('teacherInvitations.user');
        }

        return new self($classroom);
    }

    /**
     * @return array<string, bool>
     */
    private function rightsOf(User $user, bool $isOwner): array
    {
        if ($isOwner) {
            return array_fill_keys(array_map(fn (TeachingRight $right) => $right->value, TeachingRight::cases()), true);
        }

        return $this->seatOf($user)?->rights() ?? [];
    }
}
