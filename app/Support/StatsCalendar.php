<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Les journées des statistiques, en heure de Paris.
 *
 * La base garde ses dates en UTC. Une journée de statistiques va de minuit à
 * minuit à Paris : between() donne ses bornes en UTC pour les requêtes.
 */
final class StatsCalendar
{
    public const TIMEZONE = 'Europe/Paris';

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }

    public static function endOfToday(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->endOfDay();
    }

    public static function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, self::TIMEZONE)->startOfDay();
    }

    /**
     * Bornes UTC de la période de $days jours qui finit le jour $last inclus.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function between(CarbonImmutable $last, int $days = 1): array
    {
        $start = $last->subDays($days - 1)->startOfDay()->utc();
        $end = $last->endOfDay()->utc();

        return [$start, $end];
    }
}
