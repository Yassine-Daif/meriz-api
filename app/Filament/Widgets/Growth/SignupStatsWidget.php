<?php

namespace App\Filament\Widgets\Growth;

use App\Services\GrowthMetrics;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Inscriptions du jour, de 7 et de 30 jours, comparées à la période d'avant. */
class SignupStatsWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected int|array|null $columns = ['md' => 2, 'xl' => 4];

    protected ?string $heading = 'Inscriptions';

    protected ?string $description = 'Jours en heure de Paris. Chaque période est comparée à celle qui la précède, de même durée.';

    protected function getStats(): array
    {
        $metrics = app(GrowthMetrics::class);
        $stats = [];

        foreach ([1 => 'Aujourd’hui', 7 => '7 derniers jours', 30 => '30 derniers jours'] as $days => $label) {
            $window = $metrics->signupsWindow($days);
            $change = GrowthMetrics::change($window['current'], $window['previous']);
            $stats[] = Stat::make($label, $window['current'])
                ->description($change['text'])
                ->descriptionIcon(match ($change['trend']) {
                    'up' => Heroicon::OutlinedArrowTrendingUp,
                    'down' => Heroicon::OutlinedArrowTrendingDown,
                    default => Heroicon::OutlinedMinus,
                });
        }

        $rate = $metrics->verifiedRate();
        $categories = collect($metrics->categories())
            ->map(fn (int $count, string $label) => $label.' '.$count)
            ->implode(', ');

        $stats[] = Stat::make('Email confirmé', $rate === null ? 'Aucun compte' : $rate.' %')
            ->description('Par catégorie déclarée : '.$categories.'.')
            ->icon(Heroicon::OutlinedEnvelope);

        return $stats;
    }
}
