<?php

namespace App\Filament\Widgets\Growth;

use App\Services\GrowthMetrics;
use App\Support\StatsCalendar;
use Filament\Widgets\ChartWidget;

/**
 * Comptes actifs distincts sur 1, 7 et 30 jours, pour les 90 derniers jours.
 * Avant la mesure, la courbe est vide plutôt qu'à zéro.
 */
class ActiveUsersChartWidget extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $heading = 'Comptes actifs, 90 derniers jours';

    protected ?string $description = 'Comptes distincts qui ont utilisé Meriz dans la journée, sur 7 jours et sur 30 jours. Calculé chaque nuit.';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '300px';

    protected function getData(): array
    {
        $series = app(GrowthMetrics::class)->activeSeries(90);
        $pick = fn (string $key) => array_values(array_map(fn (array $row) => $row[$key], $series));

        return [
            'datasets' => [
                ['label' => 'Dans la journée', 'data' => $pick('day'), 'borderColor' => 'rgb(217, 119, 6)', 'backgroundColor' => 'rgba(245, 158, 11, 0.15)', 'pointRadius' => 0],
                ['label' => 'Sur 7 jours', 'data' => $pick('week'), 'borderColor' => 'rgb(37, 99, 235)', 'backgroundColor' => 'rgba(37, 99, 235, 0.1)', 'borderDash' => [6, 4], 'pointRadius' => 0],
                ['label' => 'Sur 30 jours', 'data' => $pick('month'), 'borderColor' => 'rgb(22, 163, 74)', 'backgroundColor' => 'rgba(22, 163, 74, 0.1)', 'borderDash' => [2, 3], 'pointRadius' => 0],
            ],
            'labels' => array_map(
                fn (string $day) => StatsCalendar::day($day)->format('d/m'),
                array_keys($series),
            ),
        ];
    }

    /** Axe vertical en nombres entiers, depuis zéro : on compte des personnes. */
    protected function getOptions(): array
    {
        return ['scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
