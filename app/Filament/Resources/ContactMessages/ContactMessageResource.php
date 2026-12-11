<?php

namespace App\Filament\Resources\ContactMessages;

use App\Filament\Actions\AddAcademicDomainAction;
use App\Filament\Resources\AdminResource;
use App\Filament\Resources\ContactMessages\Pages\ManageContactMessages;
use App\Models\ContactMessage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les messages laissés sur le formulaire de contact du site meriz.fr.
 *
 * Lecture seule : on lit, on répond par email, on marque traité, on
 * supprime. Le texte est affiché échappé, jamais interprété en HTML.
 * Conservation : 12 mois (ContactMessage::prunable).
 */
class ContactMessageResource extends AdminResource
{
    protected static ?string $model = ContactMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $modelLabel = 'message de contact';

    protected static ?string $pluralModelLabel = 'messages de contact';

    protected static ?string $navigationLabel = 'Messages de contact';

    protected static string|\UnitEnum|null $navigationGroup = 'Pilotage';

    protected static ?int $navigationSort = 4;

    /** Le nombre de messages à traiter, dans le menu. */
    public static function getNavigationBadge(): ?string
    {
        $count = ContactMessage::query()->whereNull('handled_at')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('name')->label('Nom')->placeholder('Non précisé'),
            TextEntry::make('email')->label('Adresse')->copyable(),
            TextEntry::make('topic')->label('Sujet')
                ->formatStateUsing(fn (string $state) => ContactMessage::TOPIC_LABELS[$state] ?? $state),
            TextEntry::make('language')->label('Langue du site'),
            TextEntry::make('created_at')->label('Reçu le')->dateTime('d/m/Y H:i'),
            TextEntry::make('message')->label('Message')->columnSpanFull()
                ->extraAttributes(['style' => 'white-space: pre-wrap']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                IconColumn::make('handled_at')
                    ->label('Traité')
                    ->boolean(),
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
            ->filters([
                Filter::make('todo')
                    ->label('À traiter')
                    ->query(fn (Builder $query) => $query->whereNull('handled_at')),
            ])
            ->recordActions([
                ViewAction::make()->label('Lire'),
                Action::make('reply')
                    ->label('Répondre')
                    ->url(fn (ContactMessage $record) => 'mailto:'.rawurlencode($record->email)
                        .'?subject='.rawurlencode('Re : votre message à Meriz')),
                Action::make('handle')
                    ->label('Marquer traité')
                    ->visible(fn (ContactMessage $record) => ! $record->isHandled())
                    ->action(fn (ContactMessage $record) => $record->forceFill(['handled_at' => now()])->save()),
                Action::make('reopen')
                    ->label('Remettre à traiter')
                    ->visible(fn (ContactMessage $record) => $record->isHandled())
                    ->action(fn (ContactMessage $record) => $record->forceFill(['handled_at' => null])->save()),
                AddAcademicDomainAction::make(fn (ContactMessage $record) => $record->email),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageContactMessages::route('/'),
        ];
    }
}
