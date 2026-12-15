<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un message laissé sur le formulaire de contact du site.
 *
 * Il ne naît que par POST /api/contact, et se lit dans l'admin, où l'on
 * peut y répondre (ContactReply). État : new, replied ou handled.
 *
 * Le sujet « annonce » vient de la page « Annoncer sur Meriz » : details
 * porte alors l'entreprise, le site, la formule voulue (PLANS)...
 *
 * @property int $id
 * @property string $email
 * @property string $message
 * @property string $language
 * @property string $status
 * @property array<string, string|null>|null $details
 */
#[Fillable(['name', 'email', 'topic', 'message', 'details', 'language'])]
class ContactMessage extends Model
{
    use Prunable;

    public const TOPICS = ['question', 'bug', 'enseignement', 'autre', 'annonce'];

    public const ADVERTISING = 'annonce';

    /** Formules d'annonce proposées sur la page « Annoncer sur Meriz ». */
    public const PLANS = [
        'month' => '1 mois, 29 €',
        'quarter' => '3 mois, 79 €',
        'launch' => 'Lancement, 19 € par mois pendant 3 mois',
    ];

    public const NEW = 'new';

    public const REPLIED = 'replied';

    public const HANDLED = 'handled';

    public const STATUS_LABELS = [
        self::NEW => 'Nouveau',
        self::REPLIED => 'Répondu',
        self::HANDLED => 'Traité',
    ];

    /** @var array<string, string> */
    protected $attributes = ['status' => self::NEW];

    public const TOPIC_LABELS = [
        'question' => 'Question',
        'bug' => 'Problème dans Meriz',
        'enseignement' => 'Enseignement, établissement',
        'autre' => 'Autre',
        'annonce' => "Demande d'annonce",
    ];

    /** Conservation : 12 mois, puis suppression par model:prune. */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths(12));
    }

    /** @return HasMany<ContactReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(ContactReply::class)->orderBy('id');
    }

    /** Le compte Meriz de cette adresse, s'il existe. */
    public function account(): ?User
    {
        return User::query()->where('email', mb_strtolower($this->email))->whereNull('anonymized_at')->first();
    }

    public function isHandled(): bool
    {
        return $this->status === self::HANDLED;
    }

    public function markHandled(): void
    {
        $this->forceFill(['status' => self::HANDLED, 'handled_at' => now()])->save();
    }

    /** Remet à traiter : « répondu » si une réponse est partie, sinon « nouveau ». */
    public function reopen(): void
    {
        $replied = $this->replies()->whereNotNull('sent_at')->exists();
        $this->forceFill(['status' => $replied ? self::REPLIED : self::NEW, 'handled_at' => null])->save();
    }

    protected function casts(): array
    {
        return [
            'handled_at' => 'datetime',
            'details' => 'array',
        ];
    }
}
