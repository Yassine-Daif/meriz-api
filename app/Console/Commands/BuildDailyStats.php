<?php

namespace App\Console\Commands;

use App\Services\DailyStatsBuilder;
use App\Support\StatsCalendar;
use Illuminate\Console\Command;

/** Lancée chaque nuit : les totaux de la veille, puis la purge des jours d'activité. */
class BuildDailyStats extends Command
{
    protected $signature = 'meriz:daily-stats
        {--day= : Jour à calculer (AAAA-MM-JJ), la veille par défaut}
        {--backfill= : Recalcule aussi ce nombre de jours avant}';

    protected $description = 'Calculer les statistiques quotidiennes de l’admin et purger les jours d’activité anciens';

    public function handle(DailyStatsBuilder $builder): int
    {
        $option = $this->option('day');
        $backfill = $this->option('backfill');

        if (is_string($option) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $option) !== 1) {
            $this->error('Jour attendu au format AAAA-MM-JJ.');

            return self::FAILURE;
        }

        if ($backfill !== null && (! ctype_digit((string) $backfill) || (int) $backfill > 3650)) {
            $this->error('--backfill attend un nombre de jours entre 0 et 3650.');

            return self::FAILURE;
        }

        $last = is_string($option) ? StatsCalendar::day($option) : StatsCalendar::today()->subDay();
        $count = (int) ($backfill ?? 0);

        for ($i = $count; $i >= 0; $i--) {
            $builder->build($last->subDays($i));
        }

        // Les vagues avant la purge : elles lisent encore l'activité la plus ancienne.
        $builder->refreshCohorts();
        $purged = $builder->purgeActivity();
        $this->info(($count + 1).' jour(s) calculé(s), '.$purged.' jour(s) d’activité purgé(s).');

        return self::SUCCESS;
    }
}
