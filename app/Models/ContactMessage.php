<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * Un message laissé sur le formulaire de contact du site.
 *
 * Il ne naît que par POST /api/contact, et se lit dans l'admin.
 */
#[Fillable(['name', 'email', 'topic', 'message', 'language'])]
class ContactMessage extends Model
{
    use Prunable;

    public const TOPICS = ['question', 'bug', 'enseignement', 'autre'];

    public const TOPIC_LABELS = [
        'question' => 'Question',
        'bug' => 'Problème dans Meriz',
        'enseignement' => 'Enseignement, établissement',
        'autre' => 'Autre',
    ];

    /** Conservation : 12 mois, puis suppression par model:prune. */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths(12));
    }

    public function isHandled(): bool
    {
        return $this->handled_at !== null;
    }

    protected function casts(): array
    {
        return [
            'handled_at' => 'datetime',
        ];
    }
}
