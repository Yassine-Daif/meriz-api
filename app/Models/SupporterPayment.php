<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un soutien reçu par Ko-fi, écrit par le webhook (KofiWebhookController).
 *
 * Rattaché à un compte par le code de soutien du message ou par l'email,
 * sinon à la main dans l'admin. Gardé quand le compte est supprimé
 * (user_id remis à null) : c'est une recette.
 *
 * Un essai (is_test) n'ouvre aucun droit et sort des listes ordinaires.
 * Un don privé (is_public faux) s'affiche « Anonyme » ; sans compte
 * retrouvé, il va dans l'onglet des dons anonymes, pas « À rattacher ».
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $email
 * @property string $amount
 * @property string $currency
 * @property Carbon $paid_at
 * @property bool $is_public
 * @property bool $is_test
 * @property Carbon|null $seen_at
 */
#[Fillable(['kofi_transaction_id', 'user_id', 'email', 'from_name', 'amount', 'currency', 'type', 'is_subscription', 'is_public', 'is_test', 'message', 'paid_at'])]
class SupporterPayment extends Model
{
    /** Identifiant des envois d'essai du bouton « Send test » de Ko-fi. */
    public const KOFI_TEST_TRANSACTION = '00000000-1111-2222-3333-444444444444';

    /** @param  Builder<self>  $query */
    public function scopeReal(Builder $query): void
    {
        $query->where('is_test', false);
    }

    /** Vrais soutiens pas encore vus dans l'admin. @param  Builder<self>  $query */
    public function scopeUnseen(Builder $query): void
    {
        $query->real()->whereNull('seen_at');
    }

    /** Vrais soutiens publics sans compte : à rattacher à la main. @param  Builder<self>  $query */
    public function scopeToMatch(Builder $query): void
    {
        $query->real()->whereNull('user_id')->where('is_public', true);
    }

    public function markSeen(): void
    {
        if ($this->seen_at === null) {
            $this->forceFill(['seen_at' => now()])->save();
        }
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'is_subscription' => 'boolean',
            'is_public' => 'boolean',
            'is_test' => 'boolean',
            'seen_at' => 'datetime',
            'amount' => 'decimal:2',
        ];
    }
}
