<?php

namespace App\Filament\Pages;

use App\Services\TechnicalHealth;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Sauvegardes, erreurs, tâches, temps réel et relevés : ce qui tient Meriz debout. */
class Health extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static ?string $title = 'Santé technique';

    protected static ?string $slug = 'sante';

    protected static string|\UnitEnum|null $navigationGroup = 'Supervision';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.health';

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true && ! auth()->user()->isAnonymized();
    }

    public function getSubheading(): ?string
    {
        return 'Sauvegardes, erreurs du serveur, tâches en file, temps réel et relevé de fréquentation.';
    }

    public function health(): TechnicalHealth
    {
        return app(TechnicalHealth::class);
    }
}
