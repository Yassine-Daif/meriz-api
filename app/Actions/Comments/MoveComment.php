<?php

namespace App\Actions\Comments;

use App\Models\Comment;
use Illuminate\Validation\ValidationException;

/**
 * Tient à jour la position absolue d'une bulle.
 *
 * Une bulle accrochée à un objet suit cet objet chez les clients récents.
 * La position absolue sert aux anciens clients, et de repli quand l'objet
 * disparaît : le client qui a déplacé l'objet la renvoie ici.
 */
class MoveComment
{
    /**
     * @param  array{position_x: float|int|string, position_y: float|int|string}  $data
     *
     * @throws ValidationException
     */
    public function handle(Comment $comment, array $data): Comment
    {
        if (! $comment->hasPosition() || $comment->parent_id !== null || $comment->drawing !== null) {
            throw ValidationException::withMessages(['position_x' => 'Ce commentaire n\'a pas de bulle sur le schéma.']);
        }

        $comment->forceFill([
            'position_x' => (float) $data['position_x'],
            'position_y' => (float) $data['position_y'],
        ])->save();

        return $comment;
    }
}
