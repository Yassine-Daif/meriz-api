<?php

namespace App\Filament\Widgets\Growth;

use App\Services\GrowthMetrics;
use App\Support\StatsCalendar;
use Filament\Widgets\ChartWidget;

/** Les 7 derniers jours d'inscriptions, face aux 7 jours d'avant. */
class SignupsWeekChartWidget extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $heading = 'Inscriptions : 7 derniers jours et 7 jours d’avant';

    protected ?string $maxHeight = '260px';

    protected function getData(): array
    {
        $today = StatsCalendar::today();
        $metrics = app(GrowthMetrics::class);
        $current = $metrics->signupsPerDay($today->subDays(6), $today);
        $previous = $metrics->signupsPerDay($today->subDays(13), $today->subDays(7));

        return [
            'datasets' => [
                [
                    'label' => '7 derniers jours',
                    'data' => array_values($current),
                    'backgroundColor' => 'rgba(245, 158, 11, 0.6)',
                    'borderColor' => 'rgb(217, 119, 6)',
                ],
                [
                    'label' => '7 jours d’avant',
                    'data' => array_values($previous),
                    'backgroundColor' => 'rgba(100, 116, 139, 0.35)',
                    'borderColor' => 'rgb(100, 116, 139)',
                ],
            ],
            'labels' => array_map(
                fn (string $day) => StatsCalendar::day($day)->locale('fr')->translatedFormat('D d/m'),
                array_keys($current),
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
        return 'bar';
    }
}
