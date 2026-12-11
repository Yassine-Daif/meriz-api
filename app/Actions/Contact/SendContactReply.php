<?php

namespace App\Actions\Contact;

use App\Models\ContactMessage;
use App\Models\ContactReply;
use App\Models\User;
use App\Notifications\ContactReplyMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Enregistre une réponse à un message de contact et l'envoie.
 *
 * L'envoi est immédiat : le serveur n'a pas de file de tâches. Un échec
 * est noté sur la réponse, qui reste dans le fil avec « Réessayer ».
 */
class SendContactReply
{
    public function handle(ContactMessage $message, User $admin, string $body, string $locale): ContactReply
    {
        $reply = $message->replies()->create([
            'admin_id' => $admin->id,
            'body' => trim($body),
            'locale' => $locale === 'en' ? 'en' : 'fr',
        ]);
        $this->send($reply);

        return $reply;
    }

    /** Envoie, ou renvoie après un échec. Vrai si l'email est parti. */
    public function send(ContactReply $reply): bool
    {
        $message = $reply->contactMessage;

        try {
            Notification::route('mail', $message->email)
                ->notify((new ContactReplyMail($reply))->locale($reply->locale));
        } catch (Throwable $e) {
            $reply->forceFill(['failed_at' => now(), 'error' => Str::limit($e->getMessage(), 490)])->save();
            Log::error("Réponse au message de contact {$message->id} non envoyée.", ['exception' => $e]);

            return false;
        }

        $reply->forceFill(['sent_at' => now(), 'failed_at' => null, 'error' => null])->save();
        if ($message->status === ContactMessage::NEW) {
            $message->forceFill(['status' => ContactMessage::REPLIED])->save();
        }

        return true;
    }
}
