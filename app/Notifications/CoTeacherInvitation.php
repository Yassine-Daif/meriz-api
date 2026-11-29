<?php

namespace App\Notifications;

use App\Models\Classroom;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Prévient un prof qu'un collègue l'invite comme co-prof. Rien à cliquer :
 * l'invitation s'accepte dans l'appli, connecté.
 */
class CoTeacherInvitation extends Notification
{
    public function __construct(private readonly User $inviter, private readonly Classroom $classroom) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $inviter = trim(($this->inviter->first_name ?? '').' '.$this->inviter->name);

        return (new MailMessage)->subject(__('Meriz : invitation comme co-prof'))
            ->greeting(__('Bonjour,'))
            ->line(__(':inviter vous invite comme co-prof dans la classe « :classroom ».', ['inviter' => $inviter, 'classroom' => $this->classroom->name]))
            ->line(__('Ouvrez Meriz, puis « Mes classes », pour accepter ou refuser.'))
            ->line(__('Si vous n’attendiez pas cette invitation, refusez-la ou ignorez ce message.'));
    }
}
