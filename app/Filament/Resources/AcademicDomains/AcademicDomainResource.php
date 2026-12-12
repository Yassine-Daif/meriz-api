<?php

namespace App\Filament\Resources\AcademicDomains;

use App\Filament\Resources\AcademicDomains\Pages\ManageAcademicDomains;
use App\Filament\Resources\AdminResource;
use App\Models\AcademicDomain;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Les domaines scolaires ajoutés à la main, sans déploiement. Ils
 * s'ajoutent à config/academic.php et aux listes de resources/academic,
 * qui ne se modifient pas ici.
 */
class AcademicDomainResource extends AdminResource
{
    protected static ?string $model = AcademicDomain::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?string $modelLabel = 'domaine scolaire';

    protected static ?string $pluralModelLabel = 'domaines scolaires';

    protected static ?string $navigationLabel = 'Domaines scolaires';

    protected static string|\UnitEnum|null $navigationGroup = 'Communauté';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return true;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('pattern')
                ->label('Domaine ou motif')
                ->helperText('Couvre aussi les sous-domaines. « edu.it », « lycee-exemple.fr », ou « ac-*.fr » (* = un seul morceau).')
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true)
                ->dehydrateStateUsing(fn (string $state) => strtolower(trim($state)))
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                    $problem = AcademicDomain::problemWith((string) $value);
                    if ($problem !== null) {
                        $fail($problem);
                    }
                }),
            TextInput::make('country')->label('Pays')->maxLength(100),
            TextInput::make('note')
                ->label('Note')
                ->helperText('D\'où vient ce domaine : le message d\'un prof, la page officielle qui le prouve.')
                ->maxLength(500)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('pattern')->label('Domaine')->searchable()->sortable()->fontFamily('mono'),
                TextColumn::make('country')->label('Pays')->searchable()->sortable()->placeholder('Non précisé'),
                TextColumn::make('note')->label('Note')->limit(60)->wrap()->placeholder('Aucune'),
                TextColumn::make('addedBy.name')->label('Ajouté par')->placeholder('Inconnu'),
                TextColumn::make('created_at')->label('Ajouté le')->dateTime('d/m/Y')->sortable(),
            ])
            ->defaultSort('pattern')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAcademicDomains::route('/'),
        ];
    }
}
