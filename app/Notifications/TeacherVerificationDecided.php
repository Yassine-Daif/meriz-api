<?php

namespace App\Notifications;

use App\Models\TeacherVerificationRequest;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** La réponse à une demande de vérification prof, validée ou refusée. */
class TeacherVerificationDecided extends Notification
{
    public function __construct(private readonly TeacherVerificationRequest $request) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->request->status === TeacherVerificationRequest::APPROVED) {
            return (new MailMessage)->subject(__('Meriz : votre compte prof est activé'))
                ->greeting(__('Bonjour,'))
                ->line(__('Votre demande de vérification est validée : votre compte Meriz a maintenant le rôle prof.'))
                ->line(__('Ouvrez Meriz, puis « Mes classes », pour créer une classe et inviter vos élèves.'))
                ->action(__('Ouvrir Meriz'), (string) config('frontend.url'));
        }

        $message = (new MailMessage)->subject(__('Meriz : votre demande de vérification prof'))
            ->greeting(__('Bonjour,'))
            ->line(__('Nous n’avons pas pu valider votre demande de vérification prof.'));

        if ($this->request->decision_note !== null) {
            $message->line(__('Motif : :reason', ['reason' => $this->request->decision_note]));
        }

        return $message->line(__('Vous pouvez répondre via le formulaire de contact de meriz.fr pour en parler.'));
    }
}
