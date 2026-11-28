<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Health;
use App\Services\TechnicalHealth;
use Filament\Widgets\Widget;

/** En tête du tableau de bord : tout va bien, ou ce qui demande un coup d'œil. */
class HealthSummaryWidget extends Widget
{
    protected static ?int $sort = -20;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.health-summary';

    /** @return array{problems: list<string>, url: string} */
    protected function getViewData(): array
    {
        return ['problems' => app(TechnicalHealth::class)->problems(), 'url' => Health::getUrl()];
    }
}
