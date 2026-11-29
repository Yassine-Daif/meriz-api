<?php

namespace App\Models;

use App\Enums\TeachingRight;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Place d'un co-prof dans une classe. Sans accepted_at, c'est une
 * invitation en attente : elle ne donne aucun accès.
 *
 * La classe, le co-prof et l'auteur de l'invitation ne s'écrivent que par
 * les actions dédiées.
 */
#[Fillable(['can_grade', 'can_assign', 'can_students', 'can_library'])]
class ClassroomTeacher extends Model
{
    use HasUlids;

    protected $table = 'classroom_teacher';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'can_grade' => true,
        'can_assign' => true,
        'can_students' => true,
        'can_library' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'can_grade' => 'boolean',
            'can_assign' => 'boolean',
            'can_students' => 'boolean',
            'can_library' => 'boolean',
            'accepted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function allows(TeachingRight $right): bool
    {
        return (bool) $this->getAttribute($right->column());
    }

    /**
     * @return array<string, bool>
     */
    public function rights(): array
    {
        $rights = [];
        foreach (TeachingRight::cases() as $right) {
            $rights[$right->value] = $this->allows($right);
        }

        return $rights;
    }
}
