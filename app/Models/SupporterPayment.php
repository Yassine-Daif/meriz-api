<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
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
 * @property int $id
 * @property int|null $user_id
 * @property string|null $email
 * @property string $amount
 * @property string $currency
 * @property Carbon $paid_at
 */
#[Fillable(['kofi_transaction_id', 'user_id', 'email', 'from_name', 'amount', 'currency', 'type', 'is_subscription', 'message', 'paid_at'])]
class SupporterPayment extends Model
{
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
            'amount' => 'decimal:2',
        ];
    }
}
