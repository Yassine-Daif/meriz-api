<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Prévient un administrateur qu'une demande de vérification prof attend.
 * Aucun détail personnel dans l'email : tout se lit dans l'administration.
 */
class NewTeacherVerificationRequest extends Notification
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Meriz : nouvelle demande de vérification prof')
            ->greeting('Bonjour,')
            ->line('Une personne demande à être reconnue comme professeur.')
            ->action('Voir les demandes', url('/admin/teacher-verification-requests'));
    }
}
