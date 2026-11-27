<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Models\Assignment;
use App\Models\Document;
use App\Models\ExamEvent;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;

/**
 * L'examen en cours pour un utilisateur, et la trace de la séance.
 *
 * Un utilisateur est en examen quand il est membre d'une classe dont un
 * devoir publié porte le mode examen. Le prof n'est jamais membre de sa
 * propre classe : il n'est donc jamais restreint.
 *
 * Les réponses sont gardées sur la requête en cours : la question n'est
 * posée qu'une fois par appel, quel que soit le nombre de règles qui la
 * reposent, et jamais reprise d'un appel à l'autre.
 */
class ExamSession
{
    public function activeFor(User $user): ?Assignment
    {
        return $this->remember('exam.active.'.$user->id, fn () => Assignment::query()
            ->where('exam_mode', true)
            ->where('status', AssignmentStatus::Published)
            ->whereIn('classroom_id', fn ($query) => $query->select('classroom_id')
                ->from('classroom_user')
                ->where('user_id', $user->id))
            ->orderBy('exam_mode_started_at')
            ->first());
    }

    /**
     * Le document de travail de l'élève pour cet examen, s'il l'a commencé.
     */
    public function documentId(Assignment $exam, User $user): ?string
    {
        return $this->remember('exam.document.'.$exam->id.'.'.$user->id, fn () => Document::query()
            ->where('assignment_id', $exam->id)
            ->where('user_id', $user->id)
            ->value('id'));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $resolve
     * @return T
     */
    private function remember(string $key, Closure $resolve): mixed
    {
        $attributes = app(Request::class)->attributes;

        if (! $attributes->has($key)) {
            $attributes->set($key, $resolve());
        }

        return $attributes->get($key);
    }

    /**
     * Le travail de cet élève est-il figé ? Pendant l'examen, un rendu ferme
     * le document jusqu'à la fin de l'épreuve.
     */
    public function frozen(Document $document): bool
    {
        if ($document->assignment_id === null) {
            return false;
        }

        $assignment = $document->assignment;

        return $assignment !== null
            && $assignment->examModeActive()
            && $assignment->submissions()->where('user_id', $document->user_id)->exists();
    }

    /**
     * Écrit un événement. Avec $coalesceSeconds, un événement du même type
     * pour le même élève dans cette fenêtre suffit : la trace reste lisible
     * même quand l'enregistrement automatique tourne toutes les secondes.
     *
     * @param  array<string, mixed>|null  $details
     */
    public function record(
        Assignment $assignment,
        User $user,
        string $type,
        string $source = ExamEvent::SERVER,
        ?array $details = null,
        ?int $coalesceSeconds = null,
    ): void {
        if ($coalesceSeconds !== null && ExamEvent::query()
            ->where('assignment_id', $assignment->id)
            ->where('user_id', $user->id)
            ->where('type', $type)
            ->where('occurred_at', '>=', now()->subSeconds($coalesceSeconds))
            ->exists()) {
            return;
        }

        $event = new ExamEvent;
        $event->forceFill([
            'assignment_id' => $assignment->id,
            'user_id' => $user->id,
            'type' => $type,
            'source' => $source,
            'details' => $details,
            'occurred_at' => now(),
        ])->save();
    }

    /**
     * Trace un geste de l'élève sur son travail, seulement pendant l'examen
     * de ce devoir. Le prof qui ouvre la base ou le travail n'entre pas dans
     * la trace.
     */
    public function recordWork(Assignment $assignment, User $user, string $type, ?int $coalesceSeconds = null): void
    {
        if (! $assignment->examModeActive() || $assignment->classroom->isTaughtBy($user)) {
            return;
        }

        $this->record($assignment, $user, $type, coalesceSeconds: $coalesceSeconds);
    }

    /**
     * Le document est-il hors d'atteinte pour cet utilisateur, pour cause
     * d'examen ? Sert au canal de co-édition, qui n'est pas une route /api.
     */
    public function blocks(User $user, Document $document): bool
    {
        $exam = $this->activeFor($user);

        return $exam !== null && $document->id !== $this->documentId($exam, $user);
    }
}
