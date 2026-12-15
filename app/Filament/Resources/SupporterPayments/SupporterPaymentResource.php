<?php

namespace App\Filament\Resources\SupporterPayments;

use App\Filament\Resources\AdminResource;
use App\Filament\Resources\SupporterPayments\Pages\ManageSupporterPayments;
use App\Models\SupporterPayment;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * Les soutiens reçus par Ko-fi (webhook). Un soutien d'au moins 3 €
 * rattaché à un compte lui permet de masquer les publicités 30 jours.
 *
 * Le rattachement se fait seul (code de soutien, puis email). Sinon, on
 * le fait ici, en cherchant le compte par son adresse. Comme un message,
 * un soutien est « nouveau » jusqu'à ce qu'on l'ouvre ou le marque vu.
 * Un essai se marque « test » et quitte les listes ordinaires.
 */
class SupporterPaymentResource extends AdminResource
{
    protected static ?string $model = SupporterPayment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static ?string $modelLabel = 'soutien Ko-fi';

    protected static ?string $pluralModelLabel = 'soutiens Ko-fi';

    protected static ?string $navigationLabel = 'Soutiens Ko-fi';

    protected static string|\UnitEnum|null $navigationGroup = 'Pilotage';

    protected static ?int $navigationSort = 6;

    /** Les vrais soutiens pas encore vus, dans le menu. */
    public static function getNavigationBadge(): ?string
    {
        $count = SupporterPayment::query()->unseen()->count();

        return $count > 0 ? (string) $count : null;
    }

    /** Nom affiché : « Anonyme » pour un don privé. */
    private static function donor(SupporterPayment $record): string
    {
        return $record->is_public ? ($record->from_name ?: 'Sans nom') : 'Anonyme';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Soutien')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('donor')->label('Donateur')->state(fn (SupporterPayment $record) => self::donor($record)),
                TextEntry::make('amount')->label('Montant')
                    ->formatStateUsing(fn (SupporterPayment $record) => number_format((float) $record->amount, 2, ',', ' ').' '.$record->currency),
                TextEntry::make('paid_at')->label('Reçu le')->dateTime('d/m/Y H:i'),
                TextEntry::make('type')->label('Type Ko-fi'),
                IconEntry::make('is_subscription')->label('Soutien mensuel')->boolean(),
                IconEntry::make('is_public')->label('Don public')->boolean(),
                TextEntry::make('email')->label('Adresse Ko-fi')->copyable()->placeholder('Non transmise'),
                TextEntry::make('user.email')->label('Compte Meriz')->placeholder('Aucun'),
                TextEntry::make('kofi_transaction_id')->label('Transaction Ko-fi')->copyable(),
                TextEntry::make('message')->label('Message')->columnSpanFull()->placeholder('Aucun message')
                    ->formatStateUsing(fn (string $state) => nl2br(e($state), false))->html(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('state')->label('État')->badge()
                    ->state(fn (SupporterPayment $record) => match (true) {
                        $record->is_test => 'Test',
                        $record->seen_at === null => 'Nouveau',
                        default => 'Vu',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'Nouveau' => 'warning',
                        'Test' => 'gray',
                        default => 'success',
                    }),
                TextColumn::make('paid_at')->label('Reçu le')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('amount')->label('Montant')
                    ->formatStateUsing(fn (SupporterPayment $record) => number_format((float) $record->amount, 2, ',', ' ').' '.$record->currency),
                TextColumn::make('from_name')->label('Nom Ko-fi')->state(fn (SupporterPayment $record) => self::donor($record)),
                TextColumn::make('email')->label('Adresse Ko-fi')->searchable()->placeholder('Non transmise'),
                IconColumn::make('is_subscription')->label('Mensuel')->boolean(),
                TextColumn::make('user.email')->label('Compte Meriz')->searchable()
                    ->placeholder(fn (SupporterPayment $record) => $record->is_public ? 'À rattacher' : 'Don anonyme'),
                TextColumn::make('message')->label('Message')->limit(60)->wrap()->placeholder('Aucun'),
            ])
            ->defaultSort('paid_at', 'desc')
            ->recordActions([
                // Ouvrir le détail vaut « vu », comme un message de contact.
                ViewAction::make()->label('Détails')
                    ->mutateRecordDataUsing(function (array $data, SupporterPayment $record): array {
                        $record->markSeen();

                        return $data;
                    }),
                Action::make('seen')->label('Marquer vu')->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (SupporterPayment $record) => $record->seen_at === null && ! $record->is_test)
                    ->action(fn (SupporterPayment $record) => $record->markSeen()),
                Action::make('test')
                    ->label(fn (SupporterPayment $record) => $record->is_test ? 'Ce n’est pas un test' : 'Marquer comme test')
                    ->icon(Heroicon::OutlinedBeaker)
                    ->requiresConfirmation()
                    ->modalDescription(fn (SupporterPayment $record) => $record->is_test
                        ? 'Le soutien revient dans les listes et compte de nouveau pour le masquage des pubs.'
                        : 'Le soutien passe dans l’onglet Tests et ne compte plus pour le masquage des pubs.')
                    ->action(fn (SupporterPayment $record) => $record->forceFill(['is_test' => ! $record->is_test, 'seen_at' => $record->seen_at ?? now()])->save()),
                Action::make('attach')
                    ->visible(fn (SupporterPayment $record) => $record->is_public && ! $record->is_test)
                    ->label(fn (SupporterPayment $record) => $record->user_id ? 'Changer de compte' : 'Rattacher à un compte')
                    ->icon(Heroicon::OutlinedLink)
                    ->schema([
                        Select::make('user_id')->label('Compte Meriz (adresse email)')
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search) => User::query()
                                ->whereNull('anonymized_at')
                                ->where('email', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($search)).'%')
                                ->limit(20)->pluck('email', 'id')->all())
                            ->getOptionLabelUsing(fn (mixed $value) => User::query()->find($value)?->email)
                            ->required(),
                    ])
                    ->action(fn (SupporterPayment $record, array $data) => $record->forceFill(['user_id' => (int) $data['user_id'], 'seen_at' => $record->seen_at ?? now()])->save()),
            ])
            ->toolbarActions([
                BulkAction::make('seen')->label('Marquer vus')->icon(Heroicon::OutlinedCheck)
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => SupporterPayment::query()->whereKey($records->modelKeys())->whereNull('seen_at')->update(['seen_at' => now()])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSupporterPayments::route('/'),
        ];
    }
}
