<?php

namespace App\Filament\Resources\SupporterPayments;

use App\Filament\Resources\AdminResource;
use App\Filament\Resources\SupporterPayments\Pages\ManageSupporterPayments;
use App\Models\SupporterPayment;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Les soutiens reçus par Ko-fi (webhook). Un soutien d'au moins 3 €
 * rattaché à un compte lui permet de masquer les publicités 30 jours.
 *
 * Le rattachement se fait seul (code de soutien, puis email). Sinon, on
 * le fait ici, en cherchant le compte par son adresse.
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

    /** Les soutiens sans compte, dans le menu. */
    public static function getNavigationBadge(): ?string
    {
        $count = SupporterPayment::query()->whereNull('user_id')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('paid_at')->label('Reçu le')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('amount')->label('Montant')
                    ->formatStateUsing(fn (SupporterPayment $record) => number_format((float) $record->amount, 2, ',', ' ').' '.$record->currency),
                TextColumn::make('from_name')->label('Nom Ko-fi')->placeholder('Anonyme'),
                TextColumn::make('email')->label('Adresse Ko-fi')->searchable()->placeholder('Non transmise'),
                IconColumn::make('is_subscription')->label('Mensuel')->boolean(),
                TextColumn::make('user.email')->label('Compte Meriz')->placeholder('À rattacher')->searchable(),
                TextColumn::make('message')->label('Message')->limit(60)->wrap()->placeholder('Aucun'),
            ])
            ->defaultSort('paid_at', 'desc')
            ->recordActions([
                Action::make('attach')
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
                    ->action(fn (SupporterPayment $record, array $data) => $record->forceFill(['user_id' => (int) $data['user_id']])->save()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSupporterPayments::route('/'),
        ];
    }
}
