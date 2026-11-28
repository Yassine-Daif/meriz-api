<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\DailyStat;
use App\Models\Document;
use App\Models\ExamEvent;
use App\Models\Submission;
use App\Models\User;
use App\Support\ModelFeatures;
use App\Support\StatsCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Calcule les totaux d'une journée et les range dans daily_stats.
 *
 * Idempotent : relancer un jour le réécrit. Les actifs se lisent dans
 * user_activity_days, qui ne remonte qu'à 35 jours : pour un jour plus
 * ancien, ou d'avant la mesure, ils restent à null.
 */
class DailyStatsBuilder
{
    /** Durée de vie de user_activity_days. */
    public const ACTIVITY_DAYS_KEPT = 35;

    public function build(CarbonImmutable $day): DailyStat
    {
        $day = $day->setTimezone(StatsCalendar::TIMEZONE)->startOfDay();
        $range = StatsCalendar::between($day);
        $signups = User::query()->whereBetween('created_at', $range);

        // Une mesure qui n'est plus possible (activité purgée, documents d'un
        // jour passé) vaut null : elle n'efface jamais ce qui a été relevé.
        $measured = array_filter([
            ...$this->actives($day),
            ...$this->adoption($day),
        ], fn (?int $value) => $value !== null);

        return DailyStat::updateOrCreate(['day' => $day->toDateString()], [
            'signups' => (clone $signups)->count(),
            'signups_student' => (clone $signups)->where('role', UserRole::Student)->count(),
            'signups_teacher' => (clone $signups)->where('role', UserRole::Teacher)->count(),
            'verified_signups' => (clone $signups)->whereNotNull('email_verified_at')->count(),
            'documents_created' => Document::query()->whereBetween('created_at', $range)->count(),
            'submissions' => Submission::query()->whereBetween('submitted_at', $range)->count(),
            'exams_started' => DB::table('exam_events')->where('type', ExamEvent::EXAM_STARTED)->whereBetween('occurred_at', $range)->count(),
            'exercises_opened' => (int) DB::table('exercise_opens')->where('day', $day->toDateString())->sum('count'),
            ...$measured,
        ]);
    }

    /**
     * Rétention par vague : pour les 20 dernières semaines d'inscription,
     * comptes revenus 1, 4 et 8 semaines après. Une semaine S+k n'est
     * calculée que finie et encore couverte par user_activity_days.
     */
    public function refreshCohorts(): void
    {
        $measured = DB::table('user_activity_days')->min('day');
        $yesterday = StatsCalendar::today()->subDay();
        $thisWeek = StatsCalendar::today()->startOfWeek();

        for ($i = 1; $i <= 20; $i++) {
            $cohort = $thisWeek->subWeeks($i);
            $signups = [$cohort->utc(), $cohort->addDays(6)->endOfDay()->utc()];
            $values = ['size' => User::query()->whereBetween('created_at', $signups)->count()];

            foreach ([1, 4, 8] as $k) {
                $start = $cohort->addWeeks($k);
                $end = $start->addDays(6);

                if ($measured === null || $end->gt($yesterday) || $start->toDateString() < $measured) {
                    continue;
                }

                $values['week_'.$k] = DB::table('user_activity_days')
                    ->join('users', 'users.id', '=', 'user_activity_days.user_id')
                    ->whereBetween('users.created_at', $signups)
                    ->whereBetween('user_activity_days.day', [$start->toDateString(), $end->toDateString()])
                    ->distinct()
                    ->count('user_activity_days.user_id');
            }

            DB::table('cohort_retention')->updateOrInsert(
                ['cohort_week' => $cohort->toDateString()],
                [...$values, 'updated_at' => now()],
            );
        }
    }

    /**
     * Documents qui portent une notion de la 2.0, relevés sur l'état actuel :
     * seulement pour la veille, un jour plus ancien ne se mesure plus.
     *
     * @return array<string, int|null>
     */
    private function adoption(CarbonImmutable $day): array
    {
        $counts = ['docs_inheritance' => null, 'docs_relative' => null, 'docs_cif' => null, 'docs_reviewed' => null];

        if (! $day->equalTo(StatsCalendar::today()->subDay())) {
            return $counts;
        }

        $counts = array_map(fn () => 0, $counts);

        Document::query()->select(['id', 'content'])->chunkById(200, function ($documents) use (&$counts): void {
            foreach ($documents as $document) {
                $features = ModelFeatures::of($document->content);
                $counts['docs_inheritance'] += (int) $features['inheritance'];
                $counts['docs_relative'] += (int) $features['relative'];
                $counts['docs_cif'] += (int) $features['cif'];
                $counts['docs_reviewed'] += (int) $features['reviewed'];
            }
        });

        return $counts;
    }

    /** Supprime les jours d'activité trop anciens. Renvoie le nombre de lignes. */
    public function purgeActivity(): int
    {
        $limit = StatsCalendar::today()->subDays(self::ACTIVITY_DAYS_KEPT)->toDateString();

        return DB::table('user_activity_days')->where('day', '<', $limit)->delete();
    }

    /** @return array<string, int|null> */
    private function actives(CarbonImmutable $day): array
    {
        $measured = DB::table('user_activity_days')->min('day');
        $empty = ['active_day' => null, 'active_week' => null, 'active_month' => null, 'active_web' => null, 'active_desktop' => null];

        if ($measured === null || $day->toDateString() < $measured) {
            return $empty;
        }

        $distinct = fn (int $days, ?string $platform = null) => DB::table('user_activity_days')
            ->whereBetween('day', [$day->subDays($days - 1)->toDateString(), $day->toDateString()])
            ->when($platform !== null, fn ($query) => $query->where('platform', $platform))
            ->distinct()
            ->count('user_id');

        return [
            'active_day' => $distinct(1),
            // Une fenêtre qui commence avant la mesure serait sous-comptée.
            'active_week' => $day->subDays(6)->toDateString() >= $measured ? $distinct(7) : null,
            'active_month' => $day->subDays(29)->toDateString() >= $measured ? $distinct(30) : null,
            'active_web' => $distinct(1, 'web'),
            'active_desktop' => $distinct(1, 'desktop'),
        ];
    }
}
