<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Growth\ActiveUsersChartWidget;
use App\Filament\Widgets\Growth\SignupsMonthChartWidget;
use App\Filament\Widgets\Growth\SignupStatsWidget;
use App\Filament\Widgets\Growth\SignupsWeekChartWidget;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Inscriptions et activité dans le temps. Totaux seulement, aucun compte nommé. */
class Growth extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingUp;

    protected static ?string $title = 'Croissance';

    protected static ?string $slug = 'croissance';

    protected static string|\UnitEnum|null $navigationGroup = 'Pilotage';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.growth';

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true && ! auth()->user()->isAnonymized();
    }

    public function getSubheading(): ?string
    {
        return 'Inscriptions et comptes actifs dans le temps, en totaux.';
    }

    protected function getHeaderWidgets(): array
    {
        return [
            SignupStatsWidget::class,
            SignupsWeekChartWidget::class,
            SignupsMonthChartWidget::class,
            ActiveUsersChartWidget::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return ['md' => 2];
    }
}
