<?php

namespace App\Filament\Pages;

use App\Services\UsageMetrics;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Meriz sert-il, et à qui ? Totaux seulement, aucun compte nommé. */
class Usage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?string $title = 'Usage';

    protected static ?string $slug = 'usage';

    protected static string|\UnitEnum|null $navigationGroup = 'Pilotage';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.usage';

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true && ! auth()->user()->isAnonymized();
    }

    public function getSubheading(): ?string
    {
        return 'Retour des inscrits, premiers pas, parcours des profs, notions de la 2.0 et heures d’affluence.';
    }

    public function metrics(): UsageMetrics
    {
        return app(UsageMetrics::class);
    }

    /** Part en %, ou null si la base est vide. */
    public static function percent(?int $part, int $whole): ?int
    {
        return $part === null || $whole === 0 ? null : (int) round($part * 100 / $whole);
    }
}
