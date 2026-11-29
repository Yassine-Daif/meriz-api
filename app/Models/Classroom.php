<?php

namespace App\Models;

use App\Enums\TeachingRight;
use Database\Factories\ClassroomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Classe d'un prof responsable, avec ses co-profs éventuels.
 *
 * teacher_id et join_code sont absents de Fillable : le prof vient du jeton
 * et le code est généré par le serveur.
 */
#[Fillable(['name'])]
#[Hidden(['join_code'])]
class Classroom extends Model
{
    /** @use HasFactory<ClassroomFactory> */
    use HasFactory, HasUlids;

    /**
     * Places de co-prof déjà lues pendant la requête, par utilisateur.
     *
     * @var array<int, ClassroomTeacher|null>
     */
    private array $seats = [];

    protected static function booted(): void
    {
        // Les devoirs partent en cascade dans la base, sans événement :
        // on efface ici le dossier de leurs images.
        static::deleting(function (Classroom $classroom) {
            Storage::disk(config('assignments.image_disk'))->deleteDirectory('assignments/'.$classroom->id);
            Storage::disk(config('lessons.disk'))->deleteDirectory('lessons/'.$classroom->id);
        });
    }

    /**
     * @return HasMany<Lesson, $this>
     */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    /**
     * @return HasMany<Assignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /**
     * Co-profs qui ont accepté l'invitation.
     *
     * @return HasMany<ClassroomTeacher, $this>
     */
    public function coTeachers(): HasMany
    {
        return $this->hasMany(ClassroomTeacher::class)->whereNotNull('accepted_at')->oldest('accepted_at');
    }

    /**
     * Invitations de co-prof en attente.
     *
     * @return HasMany<ClassroomTeacher, $this>
     */
    public function teacherInvitations(): HasMany
    {
        return $this->hasMany(ClassroomTeacher::class)->whereNull('accepted_at')->oldest();
    }

    /**
     * Co-profs et invitations, pour les quotas et les doublons.
     *
     * @return HasMany<ClassroomTeacher, $this>
     */
    public function teacherSeats(): HasMany
    {
        return $this->hasMany(ClassroomTeacher::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->as('membership')
            ->withTimestamps();
    }

    /**
     * Classes que l'utilisateur peut voir : celles qu'il enseigne, comme
     * responsable ou comme co-prof, et celles dont il est membre.
     *
     * @param  Builder<Classroom>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(function (Builder $query) use ($user) {
            $query->taughtBy($user)
                ->orWhereHas('members', fn (Builder $members) => $members->whereKey($user->id));
        });
    }

    /**
     * Classes que l'utilisateur enseigne : responsable, ou co-prof qui a
     * accepté. Avec un droit, seuls les co-profs qui l'ont gardé comptent.
     *
     * @param  Builder<Classroom>  $query
     */
    public function scopeTaughtBy(Builder $query, User $user, ?TeachingRight $right = null): void
    {
        $query->where(function (Builder $query) use ($user, $right) {
            $query->where('classrooms.teacher_id', $user->id)
                ->orWhereHas('coTeachers', function (Builder $seat) use ($user, $right) {
                    $seat->where('user_id', $user->id);
                    if ($right !== null) {
                        $seat->where($right->column(), true);
                    }
                });
        });
    }

    /**
     * Le prof responsable : il a tous les droits, et lui seul supprime la
     * classe ou règle l'équipe.
     */
    public function isOwnedBy(User $user): bool
    {
        return $this->teacher_id === $user->id;
    }

    /**
     * Enseigne cette classe. Sans droit demandé, c'est la lecture : un
     * co-prof voit tout. Avec un droit, le co-prof doit l'avoir gardé.
     */
    public function teaches(User $user, ?TeachingRight $right = null): bool
    {
        if ($this->isOwnedBy($user)) {
            return true;
        }

        $seat = $this->seatOf($user);

        return $seat !== null && ($right === null || $seat->allows($right));
    }

    /**
     * Lecture en prof : responsable ou co-prof.
     */
    public function isTaughtBy(User $user): bool
    {
        return $this->teaches($user);
    }

    /**
     * Place acceptée de co-prof. Un compte élève n'en a jamais : on évite
     * la requête, que des tests comptent.
     */
    public function seatOf(User $user): ?ClassroomTeacher
    {
        if (! $user->isTeacher()) {
            return null;
        }

        if ($this->relationLoaded('coTeachers')) {
            return $this->coTeachers->firstWhere('user_id', $user->id);
        }

        if (! array_key_exists($user->id, $this->seats)) {
            $this->seats[$user->id] = $this->coTeachers()->where('user_id', $user->id)->first();
        }

        return $this->seats[$user->id];
    }

    public function hasMember(User $user): bool
    {
        return $this->members()->whereKey($user->id)->exists();
    }
}
