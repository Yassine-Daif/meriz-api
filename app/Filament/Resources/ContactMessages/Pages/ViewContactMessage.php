<?php

namespace App\Filament\Resources\ContactMessages\Pages;

use App\Actions\Contact\SendContactReply;
use App\Actions\Teacher\DecideTeacherVerification;
use App\Filament\Actions\AddAcademicDomainAction;
use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\ContactMessage;
use App\Models\TeacherVerificationRequest;
use App\Models\User;
use App\Services\AcademicEmailChecker;
use App\Support\ContactReplyTemplates;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;

/**
 * La fiche d'un message de contact : le fil et les actions. La réponse part
 * par email, avec le Reply-To de la config (mail.contact_reply_to).
 */
class ViewContactMessage extends ViewRecord
{
    protected static string $resource = ContactMessageResource::class;

    protected static ?string $breadcrumb = 'Message';

    public function getTitle(): string
    {
        $message = $this->message();

        return 'Message de '.($message->name ?: $message->email);
    }

    private function message(): ContactMessage
    {
        $record = $this->getRecord();
        assert($record instanceof ContactMessage);

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->replyAction(),
            Action::make('retry')
                ->label('Réessayer l’envoi')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('danger')
                ->visible(fn () => $this->message()->replies()->whereNull('sent_at')->exists())
                ->action(function (SendContactReply $sender) {
                    $failed = $this->message()->replies()->whereNull('sent_at')->get();
                    $sent = $failed->filter(fn ($reply) => $sender->send($reply))->count();
                    $sent === $failed->count()
                        ? Notification::make()->title('Réponse envoyée')->success()->send()
                        : Notification::make()->title('L’envoi a encore échoué')->body('Le détail est dans le fil.')->danger()->send();
                }),
            Action::make('handle')
                ->label('Marquer traité')
                ->icon(Heroicon::OutlinedCheck)
                ->color('gray')
                ->visible(fn () => ! $this->message()->isHandled())
                ->action(fn () => $this->message()->markHandled()),
            Action::make('reopen')
                ->label('Rouvrir')
                ->color('gray')
                ->visible(fn () => $this->message()->isHandled())
                ->action(fn () => $this->message()->reopen()),
            ActionGroup::make([
                Action::make('account')
                    ->label('Voir le compte')
                    ->icon(Heroicon::OutlinedUser)
                    ->visible(fn () => $this->message()->account() !== null)
                    ->url(fn () => UserResource::getUrl('index', ['tableSearch' => $this->message()->email])),
                Action::make('approveTeacher')
                    ->label('Valider comme prof')
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->visible(fn () => ($account = $this->message()->account()) !== null && ! $account->isTeacher())
                    ->requiresConfirmation()
                    ->modalDescription('Le compte reçoit le rôle prof, dès que son email est confirmé. Une demande en attente est validée et prévient la personne. Sinon, répondez au message pour la prévenir.')
                    ->action(fn (DecideTeacherVerification $decide) => $this->approveTeacher($decide)),
                AddAcademicDomainAction::make(fn (ContactMessage $record) => $record->email),
                DeleteAction::make(),
            ])->label('Autres actions')->button()->color('gray'),
        ];
    }

    private function replyAction(): Action
    {
        $render = function (Get $get, Set $set): void {
            $template = $get('template');
            if (! is_string($template) || $template === '') {
                return;
            }
            $admin = auth()->user();
            $signature = $admin instanceof User ? ($admin->first_name ?: $admin->name) : 'Meriz';
            $body = ContactReplyTemplates::render($template, (string) $get('locale'),
                (string) AcademicEmailChecker::domainOf($this->message()->email), $signature);
            if ($body !== null) {
                $set('body', $body);
            }
        };

        return Action::make('reply')
            ->label('Répondre')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Envoyer')
            ->modalDescription(fn () => 'À '.$this->message()->email.'.'.(config('mail.contact_reply_to')
                ? ' Sa réponse arrivera à '.config('mail.contact_reply_to').'.'
                : ' Attention : CONTACT_REPLY_TO n’est pas réglée, sa réponse irait à l’adresse d’expédition.'))
            ->fillForm(fn () => ['locale' => $this->message()->language === 'en' ? 'en' : 'fr'])
            ->schema([
                Select::make('template')->label('Modèle')->options(ContactReplyTemplates::options())
                    ->placeholder('Aucun')->live()->afterStateUpdated($render),
                Select::make('locale')->label('Langue')->options(['fr' => 'Français', 'en' => 'Anglais'])
                    ->required()->selectablePlaceholder(false)->live()->afterStateUpdated($render),
                Textarea::make('body')->label('Réponse')->required()->maxLength(5000)->rows(12),
            ])
            ->action(function (array $data, SendContactReply $sender) {
                $admin = auth()->user();
                assert($admin instanceof User);
                $reply = $sender->handle($this->message(), $admin, (string) $data['body'], (string) $data['locale']);
                $reply->sent_at !== null
                    ? Notification::make()->title('Réponse envoyée')->success()->send()
                    : Notification::make()->title('Réponse non envoyée')->body((string) $reply->error)->danger()->send();
            });
    }

    private function approveTeacher(DecideTeacherVerification $decide): void
    {
        $account = $this->message()->account();
        $admin = auth()->user();
        if ($account === null || ! $admin instanceof User) {
            return;
        }
        $pending = TeacherVerificationRequest::query()->where('user_id', $account->id)->pending()->first();
        $pending !== null ? $decide->approve($pending, $admin) : $decide->approveUser($account);
        Notification::make()->title('Compte validé comme prof')->success()->send();
    }
}
