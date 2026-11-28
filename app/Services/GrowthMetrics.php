<?php

namespace App\Services;

use App\Enums\UsageCategory;
use App\Models\DailyStat;
use App\Models\User;
use App\Support\StatsCalendar;
use Carbon\CarbonImmutable;

/**
 * Les chiffres de la page Croissance : inscriptions, écarts et séries.
 *
 * Les inscriptions se lisent directement dans users (un compte supprimé est
 * anonymisé, jamais effacé : il reste compté). Les actifs viennent de
 * daily_stats, seule mémoire de l'activité passée.
 */
class GrowthMetrics
{
    /**
     * Inscriptions par jour de Paris, de $first à $last inclus, en une requête.
     *
     * @return array<string, int> date AAAA-MM-JJ => nombre
     */
    public function signupsPerDay(CarbonImmutable $first, CarbonImmutable $last): array
    {
        $days = [];
        for ($day = $first->startOfDay(); $day->lte($last); $day = $day->addDay()) {
            $days[$day->toDateString()] = 0;
        }

        [$start] = StatsCalendar::between($first);
        [, $end] = StatsCalendar::between($last);

        User::query()->whereBetween('created_at', [$start, $end])->pluck('created_at')
            ->each(function ($created) use (&$days): void {
                $key = CarbonImmutable::parse($created)->setTimezone(StatsCalendar::TIMEZONE)->toDateString();
                if (isset($days[$key])) {
                    $days[$key]++;
                }
            });

        return $days;
    }

    /** Inscriptions sur les $days jours qui finissent aujourd'hui, et sur les $days d'avant. */
    public function signupsWindow(int $days): array
    {
        $today = StatsCalendar::today();

        return [
            'current' => User::query()->whereBetween('created_at', StatsCalendar::between($today, $days))->count(),
            'previous' => User::query()->whereBetween('created_at', StatsCalendar::between($today->subDays($days), $days))->count(),
        ];
    }

    /**
     * L'écart en texte, jamais en couleur seule.
     *
     * @return array{text: string, trend: 'up'|'down'|'flat'}
     */
    public static function change(int $current, int $previous): array
    {
        if ($previous === 0) {
            return $current === 0
                ? ['text' => 'Aucune sur les deux périodes', 'trend' => 'flat']
                : ['text' => 'Aucune sur la période précédente', 'trend' => 'up'];
        }

        $percent = (int) round(($current - $previous) * 100 / $previous);

        return match (true) {
            $percent > 0 => ['text' => 'En hausse de '.$percent.' % sur la période précédente ('.$previous.')', 'trend' => 'up'],
            $percent < 0 => ['text' => 'En baisse de '.abs($percent).' % sur la période précédente ('.$previous.')', 'trend' => 'down'],
            default => ['text' => 'Stable sur la période précédente ('.$previous.')', 'trend' => 'flat'],
        };
    }

    /**
     * Comptes par catégorie d'usage déclarée, comptes supprimés exclus.
     *
     * @return array<string, int> libellé => nombre
     */
    public function categories(): array
    {
        $labels = [
            UsageCategory::Student->value => 'Élèves et étudiants',
            UsageCategory::Teacher->value => 'Enseignants',
            UsageCategory::Professional->value => 'Professionnels',
            UsageCategory::Individual->value => 'Particuliers',
        ];

        $counts = User::query()->whereNull('anonymized_at')
            ->selectRaw('usage_category, count(*) as total')
            ->groupBy('usage_category')
            ->pluck('total', 'usage_category');

        $result = [];
        foreach ($labels as $value => $label) {
            $result[$label] = (int) ($counts[$value] ?? 0);
        }
        // Une clé null devient '' dans un tableau PHP.
        $result['Non renseignée'] = (int) ($counts[''] ?? 0);

        return $result;
    }

    /** Part des comptes non supprimés dont l'email est confirmé, en %. null sans compte. */
    public function verifiedRate(): ?int
    {
        $total = User::query()->whereNull('anonymized_at')->count();

        if ($total === 0) {
            return null;
        }

        return (int) round(User::query()->whereNull('anonymized_at')->whereNotNull('email_verified_at')->count() * 100 / $total);
    }

    /**
     * Actifs des $days derniers jours, d'après daily_stats.
     *
     * @return array<string, array{day: int|null, week: int|null, month: int|null}>
     */
    public function activeSeries(int $days): array
    {
        $last = StatsCalendar::today()->subDay();
        $first = $last->subDays($days - 1);
        $stats = DailyStat::query()
            ->whereBetween('day', [$first->toDateString(), $last->toDateString()])
            ->get()
            ->keyBy(fn (DailyStat $stat) => $stat->day->toDateString());

        $series = [];
        for ($day = $first; $day->lte($last); $day = $day->addDay()) {
            $stat = $stats->get($day->toDateString());
            $series[$day->toDateString()] = [
                'day' => $stat?->active_day,
                'week' => $stat?->active_week,
                'month' => $stat?->active_month,
            ];
        }

        return $series;
    }
}
