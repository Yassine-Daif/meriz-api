<?php

namespace App\Filament\Widgets;

use App\Services\LiveActivity;
use App\Support\StatsCalendar;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * En direct, en tête du tableau de bord : relu toutes les 30 secondes.
 *
 * Que des nombres. Une source muette s'affiche comme telle, en texte.
 */
class LiveActivityWidget extends StatsOverviewWidget
{
    protected static ?int $sort = -10;

    protected ?string $pollingInterval = '30s';

    protected int|array|null $columns = ['md' => 2, 'xl' => 4];

    protected ?string $heading = 'En ce moment';

    protected ?string $description = 'Relu toutes les 30 secondes.';

    protected function getStats(): array
    {
        $live = app(LiveActivity::class);
        $accounts = $live->activeAccounts();
        $coEditions = $live->coEditions();
        $visitors = $live->visitors();

        return [
            Stat::make('Comptes actifs, 5 dernières minutes', $accounts['total'])
                ->description(sprintf(
                    '%d élève(s), %d prof(s). Web %d, bureau %d, ancienne version %d.',
                    $accounts['roles']['student'] ?? 0,
                    $accounts['roles']['teacher'] ?? 0,
                    $accounts['platforms']['web'],
                    $accounts['platforms']['desktop'],
                    $accounts['platforms']['unknown'],
                ))
                ->icon(Heroicon::OutlinedSignal),

            Stat::make('Co-éditions ouvertes', $coEditions ?? '—')
                ->description($coEditions === null
                    ? 'Indisponible : le serveur temps réel ne répond pas.'
                    : 'Documents ouverts à deux personnes ou plus.')
                ->icon(Heroicon::OutlinedUserGroup),

            Stat::make('Examens en cours', $live->examsRunning())
                ->description('Devoirs publiés en mode examen.')
                ->icon(Heroicon::OutlinedLockClosed),

            Stat::make('Visiteurs, dernière heure', $visitors === null ? '—' : $visitors['site'] + $visitors['app'])
                ->description($visitors === null
                    ? 'Pas de mesure récente : l’estimation tirée des journaux du serveur manque ou date de plus de 15 minutes.'
                    : sprintf(
                        'Estimé : site %d, application %d. Relevé à %s.',
                        $visitors['site'],
                        $visitors['app'],
                        $visitors['generated_at']->setTimezone(StatsCalendar::TIMEZONE)->format('H:i'),
                    ))
                ->icon(Heroicon::OutlinedEye),
        ];
    }
}
