<?php

namespace App\Filament\Resources\MaintenanceWindows;

use App\Filament\Resources\AdminResource;
use App\Filament\Resources\MaintenanceWindows\Pages\ManageMaintenanceWindows;
use App\Models\MaintenanceWindow;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Les maintenances annoncées aux utilisateurs. L'application les affiche
 * en bandeau, avec un compte à rebours, jusqu'à leur fin.
 *
 * Seule ressource qui se crée ici : une annonce n'a pas d'autre origine.
 * La coupure réelle reste `php artisan down`, posée par deploy/deploy-api.sh.
 */
class MaintenanceWindowResource extends AdminResource
{
    protected static ?string $model = MaintenanceWindow::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $modelLabel = 'maintenance programmée';

    protected static ?string $pluralModelLabel = 'maintenances programmées';

    protected static ?string $navigationLabel = 'Maintenances programmées';

    protected static string|\UnitEnum|null $navigationGroup = 'Supervision';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return true;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('message')
                ->label('Message affiché')
                ->helperText('Par exemple : « Mise à jour vers Meriz 2.0, une dizaine de minutes. »')
                ->rows(3)
                ->required()
                ->maxLength(280),
            DateTimePicker::make('starts_at')
                ->label('Début')
                ->seconds(false)
                ->required(),
            DateTimePicker::make('ends_at')
                ->label('Fin prévue')
                ->helperText('Facultative. Sans fin, l\'annonce disparaît six heures après le début.')
                ->seconds(false)
                ->after('starts_at'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('message')
                    ->label('Message')
                    ->wrap()
                    ->limit(80),
                TextColumn::make('starts_at')
                    ->label('Début')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('ends_at')
                    ->label('Fin prévue')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Non précisée'),
            ])
            ->defaultSort('starts_at', 'desc')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageMaintenanceWindows::route('/'),
        ];
    }
}
