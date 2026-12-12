<?php

namespace App\Filament\Widgets;

use App\Models\Submission;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

/**
 * Les rendus déposés, semaine par semaine, sur deux mois.
 *
 * Même méthode que les inscriptions : des comptages bornés par des dates,
 * portables d'une base à l'autre.
 */
class RendusChartWidget extends ChartWidget
{
    protected static ?int $sort = 20;

    protected ?string $heading = 'Rendus déposés par semaine';

    protected ?string $maxHeight = '260px';

    /** Côte à côte sur grand écran, l'un sous l'autre en dessous : assez large pour se lire. */
    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    protected function getData(): array
    {
        $labels = [];
        $valeurs = [];
        $debut = Carbon::now()->startOfWeek()->subWeeks(7);

        for ($i = 0; $i < 8; $i++) {
            $semaine = $debut->copy()->addWeeks($i);

            $labels[] = 'sem. '.$semaine->translatedFormat('d/m');
            $valeurs[] = Submission::whereBetween('submitted_at', [
                $semaine->copy()->startOfWeek(),
                $semaine->copy()->endOfWeek(),
            ])->count();
        }

        return [
            'datasets' => [[
                'label' => 'Rendus',
                'data' => $valeurs,
                'borderColor' => 'rgb(91, 82, 236)',
                'backgroundColor' => 'rgba(91, 82, 236, 0.2)',
                'fill' => true,
            ]],
            'labels' => $labels,
        ];
    }

    /**
     * Des comptages : l'axe part de zéro, sans valeurs négatives ni décimales.
     * Les dates restent à plat et s'espacent d'elles-mêmes : penchées, elles
     * mangeaient la moitié de la hauteur quand le graphique est étroit.
     */
    protected function getOptions(): array
    {
        return [
            'aspectRatio' => 1.6,
            'scales' => [
                'x' => ['ticks' => ['maxRotation' => 0, 'autoSkip' => true, 'autoSkipPadding' => 12]],
                'y' => ['beginAtZero' => true, 'min' => 0, 'ticks' => ['precision' => 0]],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
