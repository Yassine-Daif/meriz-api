<?php

namespace App\Filament\Resources\ContactMessages;

use App\Filament\Resources\AdminResource;
use App\Filament\Resources\ContactMessages\Pages\ManageContactMessages;
use App\Filament\Resources\ContactMessages\Pages\ViewContactMessage;
use App\Models\ContactMessage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les messages laissés sur le formulaire de contact du site meriz.fr.
 *
 * La fiche d'un message montre le fil (le message, puis les réponses) et
 * permet de répondre par email depuis l'administration. Le texte est
 * affiché échappé, jamais interprété en HTML.
 * Conservation : 12 mois (ContactMessage::prunable).
 */
class ContactMessageResource extends AdminResource
{
    protected static ?string $model = ContactMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $modelLabel = 'message de contact';

    protected static ?string $pluralModelLabel = 'messages de contact';

    protected static ?string $navigationLabel = 'Messages de contact';

    protected static ?string $breadcrumb = 'Messages de contact';

    protected static string|\UnitEnum|null $navigationGroup = 'Communauté';

    protected static ?int $navigationSort = 3;

    /** Le nombre de messages sans réponse, dans le menu. */
    public static function getNavigationBadge(): ?string
    {
        $count = ContactMessage::query()->where('status', ContactMessage::NEW)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Message')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('name')->label('Nom')->placeholder('Non précisé'),
                TextEntry::make('email')->label('Adresse')->copyable(),
                TextEntry::make('status')->label('État')->badge()
                    ->formatStateUsing(fn (string $state) => ContactMessage::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        ContactMessage::NEW => 'warning',
                        ContactMessage::REPLIED => 'info',
                        default => 'success',
                    }),
                TextEntry::make('topic')->label('Sujet')
                    ->formatStateUsing(fn (string $state) => ContactMessage::TOPIC_LABELS[$state] ?? $state),
                TextEntry::make('language')->label('Langue du site')
                    ->formatStateUsing(fn (string $state) => $state === 'en' ? 'Anglais' : 'Français'),
                TextEntry::make('created_at')->label('Reçu le')->dateTime('d/m/Y H:i'),
                TextEntry::make('message')->label('Message')->columnSpanFull()
                    ->formatStateUsing(fn (string $state) => self::multiline($state))->html(),
            ]),
            Section::make('Détails de l’annonce')->columns(3)->columnSpanFull()
                ->visible(fn (ContactMessage $record) => $record->topic === ContactMessage::ADVERTISING && is_array($record->details))
                ->schema([
                    TextEntry::make('details.company')->label('Entreprise'),
                    TextEntry::make('details.website')->label('Site web')
                        ->url(fn (?string $state) => $state, shouldOpenInNewTab: true),
                    TextEntry::make('details.siret')->label('SIRET ou TVA')->placeholder('Non précisé')->copyable(),
                    TextEntry::make('details.plan')->label('Formule voulue')
                        ->formatStateUsing(fn (?string $state) => ContactMessage::PLANS[$state] ?? $state),
                    TextEntry::make('details.start')->label('Début souhaité')->placeholder('Non précisé')->date('d/m/Y'),
                    TextEntry::make('details.visual')->label('Visuel')->placeholder('Aucun lien')
                        ->url(fn (?string $state) => $state, shouldOpenInNewTab: true),
                ]),
            Section::make('Réponses')->columnSpanFull()
                ->visible(fn (ContactMessage $record) => $record->replies()->exists())
                ->schema([
                    RepeatableEntry::make('replies')->hiddenLabel()->columns(3)->schema([
                        TextEntry::make('admin.first_name')->label('Par')->placeholder('Compte supprimé'),
                        TextEntry::make('sent_at')->label('Envoyée le')->dateTime('d/m/Y H:i')->placeholder('Non envoyée'),
                        TextEntry::make('error')->label('Échec de l’envoi')->color('danger')->placeholder('Aucun'),
                        TextEntry::make('body')->label('Réponse')->columnSpanFull()
                            ->formatStateUsing(fn (string $state) => self::multiline($state))->html(),
                    ]),
                ]),
        ]);
    }

    /** Texte saisi par quelqu'un, échappé, avec ses retours à la ligne. */
    private static function multiline(string $text): string
    {
        return nl2br(e($text), false);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('status')
                    ->label('État')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => ContactMessage::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        ContactMessage::NEW => 'warning',
                        ContactMessage::REPLIED => 'info',
                        default => 'success',
                    }),
                TextColumn::make('topic')
                    ->label('Sujet')
                    ->formatStateUsing(fn (string $state) => ContactMessage::TOPIC_LABELS[$state] ?? $state),
                TextColumn::make('email')
                    ->label('Adresse')
                    ->searchable(),
                TextColumn::make('message')
                    ->label('Message')
                    ->limit(80)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('created_at')
                    ->label('Reçu le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (ContactMessage $record) => static::getUrl('view', ['record' => $record]))
            ->filters([
                Filter::make('todo')
                    ->label('À traiter')
                    ->query(fn (Builder $query) => $query->where('status', '!=', ContactMessage::HANDLED)),
            ])
            ->recordActions([
                Action::make('read')
                    ->label('Ouvrir')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (ContactMessage $record) => static::getUrl('view', ['record' => $record])),
                Action::make('handle')
                    ->label('Marquer traité')
                    ->visible(fn (ContactMessage $record) => ! $record->isHandled())
                    ->action(fn (ContactMessage $record) => $record->markHandled()),
                Action::make('reopen')
                    ->label('Rouvrir')
                    ->visible(fn (ContactMessage $record) => $record->isHandled())
                    ->action(fn (ContactMessage $record) => $record->reopen()),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageContactMessages::route('/'),
            'view' => ViewContactMessage::route('/{record}'),
        ];
    }
}
