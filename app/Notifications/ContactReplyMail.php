<?php

namespace App\Notifications;

use App\Models\ContactReply;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * La réponse de l'administration à un message de contact. Le Reply-To
 * mène à une vraie boîte : la personne peut répondre à l'email.
 */
class ContactReplyMail extends Notification
{
    public function __construct(private readonly ContactReply $reply) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $original = $this->reply->contactMessage;
        $paragraphs = array_map(
            fn (string $paragraph) => preg_split('/\R/', $paragraph) ?: [],
            preg_split('/\R{2,}/', trim($this->reply->body)) ?: [],
        );

        $mail = (new MailMessage)->subject(__('Re : votre message à Meriz'))
            ->markdown('mail.contact-reply', [
                'paragraphs' => $paragraphs,
                'quoteIntro' => __('Votre message du :date :', ['date' => $original->created_at?->format('d/m/Y')]),
                'quoted' => preg_split('/\R/', trim($original->message)) ?: [],
            ]);

        $replyTo = config('mail.contact_reply_to');

        return is_string($replyTo) && $replyTo !== '' ? $mail->replyTo($replyTo) : $mail;
    }
}
