<?php

namespace App\Filament\Resources\Sponsors;

use App\Filament\Resources\AdminResource;
use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Models\Sponsor;
use App\Support\StatsCalendar;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Les annonces sponsorisées, affichées sur meriz.fr et l'accueil de l'appli.
 *
 * Une seule à la fois : deux périodes ne peuvent pas se chevaucher. Sans
 * annonce en cours, les emplacements présentent la page « Annoncer sur
 * Meriz ». L'image reste sur le serveur (disque local) et passe par l'API.
 */
class SponsorResource extends AdminResource
{
    protected static ?string $model = Sponsor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $modelLabel = 'annonce';

    protected static ?string $pluralModelLabel = 'annonces';

    protected static ?string $navigationLabel = 'Annonces';

    protected static string|\UnitEnum|null $navigationGroup = 'Pilotage';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return true;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('advertiser')->label('Annonceur')->required()->maxLength(120)
                ->helperText('Pour vous seulement, il ne s’affiche pas.'),
            TextInput::make('url')->label('Adresse du lien')->required()->url()->maxLength(500),
            TextInput::make('title')->label('Titre affiché')->required()->maxLength(60),
            Textarea::make('text')->label('Texte affiché')->required()->maxLength(140)->rows(2),
            FileUpload::make('image_path')->label('Image (logo ou visuel)')
                ->disk(Sponsor::IMAGE_DISK)->directory('sponsors')->visibility('private')
                ->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(1024)
                ->helperText('PNG, JPEG ou WebP, 1 Mo au plus. Carré ou presque : affichée en 64 × 64 px.'),
            DatePicker::make('starts_on')->label('Début')->required()->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('ends_on')->label('Fin (incluse)')->required()->native(false)->displayFormat('d/m/Y')
                ->afterOrEqual('starts_on')
                ->rule(fn (Get $get, ?Sponsor $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                    $start = (string) $get('starts_on');
                    if ($start !== '' && is_string($value) && Sponsor::overlaps($start, $value, $record?->id)) {
                        $fail('Une autre annonce occupe déjà une partie de cette période : une seule annonce à la fois.');
                    }
                }),
            Textarea::make('notes')->label('Notes (facture, contact…)')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $month = StatsCalendar::today()->startOfMonth()->toDateString();

        return $table
            ->columns([
                TextColumn::make('advertiser')->label('Annonceur')->searchable(),
                TextColumn::make('title')->label('Titre')->limit(40),
                TextColumn::make('starts_on')->label('Début')->date('d/m/Y')->sortable(),
                TextColumn::make('ends_on')->label('Fin')->date('d/m/Y'),
                TextColumn::make('state')->label('État')->badge()
                    ->state(fn (Sponsor $record) => self::state($record))
                    ->color(fn (string $state) => match ($state) {
                        'En cours' => 'success',
                        'À venir' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('views_month')->label('Affichages ce mois')->numeric()
                    ->state(fn (Sponsor $record) => $record->total('views', $month)),
                TextColumn::make('clicks_month')->label('Clics ce mois')->numeric()
                    ->state(fn (Sponsor $record) => $record->total('clicks', $month)),
                TextColumn::make('views_total')->label('Affichages au total')->numeric()
                    ->state(fn (Sponsor $record) => $record->total('views')),
                TextColumn::make('clicks_total')->label('Clics au total')->numeric()
                    ->state(fn (Sponsor $record) => $record->total('clicks')),
            ])
            ->defaultSort('starts_on', 'desc')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    private static function state(Sponsor $sponsor): string
    {
        $today = StatsCalendar::today()->toDateString();

        return match (true) {
            $sponsor->starts_on->toDateString() > $today => 'À venir',
            $sponsor->ends_on->toDateString() < $today => 'Terminée',
            default => 'En cours',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSponsors::route('/'),
        ];
    }
}
