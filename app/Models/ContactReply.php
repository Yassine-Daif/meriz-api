<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Une réponse à un message de contact, écrite dans l'administration et
 * envoyée par email. sent_at ou failed_at dit comment l'envoi s'est passé.
 *
 * @property int $id
 * @property int $contact_message_id
 * @property int|null $admin_id
 * @property string $body
 * @property string $locale
 * @property Carbon|null $sent_at
 * @property Carbon|null $failed_at
 * @property string|null $error
 * @property Carbon|null $created_at
 */
class ContactReply extends Model
{
    protected $fillable = ['contact_message_id', 'admin_id', 'body', 'locale'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'failed_at' => 'datetime'];
    }

    /** @return BelongsTo<ContactMessage, $this> */
    public function contactMessage(): BelongsTo
    {
        return $this->belongsTo(ContactMessage::class);
    }

    /** @return BelongsTo<User, $this> */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function hasFailed(): bool
    {
        return $this->failed_at !== null && $this->sent_at === null;
    }
}
