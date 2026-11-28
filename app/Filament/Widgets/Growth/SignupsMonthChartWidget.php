<?php

namespace App\Filament\Widgets\Growth;

use App\Services\GrowthMetrics;
use App\Support\StatsCalendar;
use Filament\Widgets\ChartWidget;

/**
 * Le mois en cours face au même mois de l'an dernier, en cumul : la
 * courbe de cette année s'arrête à aujourd'hui.
 */
class SignupsMonthChartWidget extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $maxHeight = '260px';

    public function getHeading(): string
    {
        $month = StatsCalendar::today()->locale('fr')->translatedFormat('F');

        return 'Inscriptions cumulées en '.$month.', cette année et l’an dernier';
    }

    protected function getData(): array
    {
        $today = StatsCalendar::today();
        $metrics = app(GrowthMetrics::class);
        $lastYear = $today->subYearNoOverflow();
        $current = $this->cumulative($metrics->signupsPerDay($today->startOfMonth(), $today));
        $previous = $this->cumulative($metrics->signupsPerDay($lastYear->startOfMonth(), $lastYear->endOfMonth()->startOfDay()));

        return [
            'datasets' => [
                [
                    'label' => (string) $today->year,
                    'data' => $current,
                    'borderColor' => 'rgb(217, 119, 6)',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.15)',
                ],
                [
                    'label' => (string) $lastYear->year,
                    'data' => $previous,
                    'borderColor' => 'rgb(100, 116, 139)',
                    'backgroundColor' => 'rgba(100, 116, 139, 0.1)',
                    'borderDash' => [6, 4],
                ],
            ],
            'labels' => array_map('strval', range(1, count($previous))),
        ];
    }

    /**
     * @param  array<string, int>  $perDay
     * @return list<int>
     */
    private function cumulative(array $perDay): array
    {
        $total = 0;
        $result = [];

        foreach ($perDay as $count) {
            $total += $count;
            $result[] = $total;
        }

        return $result;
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
