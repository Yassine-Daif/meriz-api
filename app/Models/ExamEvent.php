<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un événement de la trace d'une séance d'examen.
 *
 * Rien n'est assignable en masse : seul ExamSession::record écrit ici.
 */
class ExamEvent extends Model
{
    use HasUlids;

    public const SERVER = 'server';

    public const CLIENT = 'client';

    public const EXAM_STARTED = 'exam_started';

    public const EXAM_UPDATED = 'exam_updated';

    public const EXAM_STOPPED = 'exam_stopped';

    public const WORK_OPENED = 'work_opened';

    public const WORK_SAVED = 'work_saved';

    public const SUBMITTED = 'submitted';

    public const BLOCKED = 'blocked';

    public const FOCUS_LOST = 'focus_lost';

    public const FOCUS_BACK = 'focus_back';

    /** Types que le navigateur a le droit de signaler. */
    public const CLIENT_TYPES = [self::FOCUS_LOST, self::FOCUS_BACK];

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'details' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Assignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
