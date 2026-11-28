<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\DailyStat;
use App\Models\Document;
use App\Models\Submission;
use App\Models\User;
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

        return DailyStat::updateOrCreate(['day' => $day->toDateString()], [
            'signups' => (clone $signups)->count(),
            'signups_student' => (clone $signups)->where('role', UserRole::Student)->count(),
            'signups_teacher' => (clone $signups)->where('role', UserRole::Teacher)->count(),
            'verified_signups' => (clone $signups)->whereNotNull('email_verified_at')->count(),
            'documents_created' => Document::query()->whereBetween('created_at', $range)->count(),
            'submissions' => Submission::query()->whereBetween('submitted_at', $range)->count(),
            ...$this->actives($day),
        ]);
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
