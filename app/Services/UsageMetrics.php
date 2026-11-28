<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\UserRole;
use App\Http\Requests\Stats\ExerciseOpenedRequest;
use App\Models\DailyStat;
use App\Models\Document;
use App\Models\User;
use App\Support\StatsCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Les chiffres de la page Usage : Meriz sert-il, et à qui ?
 *
 * Totaux seulement. Les comptes supprimés (anonymisés) sont laissés de côté,
 * sauf dans la rétention, qui compte une vague telle qu'elle était.
 */
class UsageMetrics
{
    /** Sous ce nombre de comptes, un établissement ou un domaine n'est pas nommé. */
    public const ESTABLISHMENT_MINIMUM = 3;

    /**
     * Les dernières vagues d'inscription, la plus récente en tête.
     *
     * @return list<array{week: CarbonImmutable, size: int, week_1: int|null, week_4: int|null, week_8: int|null}>
     */
    public function cohorts(int $weeks = 12): array
    {
        return DB::table('cohort_retention')
            ->orderByDesc('cohort_week')
            ->limit($weeks)
            ->get()
            ->map(fn (object $row) => [
                'week' => CarbonImmutable::parse($row->cohort_week, StatsCalendar::TIMEZONE),
                'size' => (int) $row->size,
                'week_1' => $row->week_1 === null ? null : (int) $row->week_1,
                'week_4' => $row->week_4 === null ? null : (int) $row->week_4,
                'week_8' => $row->week_8 === null ? null : (int) $row->week_8,
            ])
            ->all();
    }

    /**
     * Comptes inscrits sur les $days derniers jours, âgés d'au moins 7 jours,
     * et combien ont créé un document dans leurs 7 premiers jours.
     *
     * @return array{eligible: int, activated: int}
     */
    public function activation(int $days): array
    {
        $window = [now()->subDays($days), now()->subDays(7)];
        $users = User::query()->whereNull('anonymized_at')->whereBetween('created_at', $window)->pluck('created_at', 'id');

        // Premier document de chacun de ces comptes, en une requête.
        $first = Document::query()
            ->join('users', 'users.id', '=', 'documents.user_id')
            ->whereNull('users.anonymized_at')
            ->whereBetween('users.created_at', $window)
            ->groupBy('documents.user_id')
            ->selectRaw('documents.user_id as owner, min(documents.created_at) as first_at')
            ->pluck('first_at', 'owner');

        $activated = 0;
        foreach ($users as $id => $created) {
            $at = $first[$id] ?? null;
            if ($at !== null && CarbonImmutable::parse($at)->lte(CarbonImmutable::parse($created)->addDays(7))) {
                $activated++;
            }
        }

        return ['eligible' => $users->count(), 'activated' => $activated];
    }

    /**
     * Le parcours d'un prof, étape par étape.
     *
     * @return array<string, int> étape => nombre de profs
     */
    public function teacherFunnel(): array
    {
        $teachers = fn () => User::query()->whereNull('anonymized_at')->where('role', UserRole::Teacher);
        $published = fn ($query) => $query->where('status', AssignmentStatus::Published);

        return [
            'Comptes prof' => $teachers()->count(),
            'Avec une classe' => $teachers()->whereHas('taughtClassrooms')->count(),
            'Avec un devoir publié' => $teachers()->whereHas('taughtClassrooms.assignments', $published)->count(),
            'Avec un rendu reçu' => $teachers()->whereHas('taughtClassrooms.assignments.submissions')->count(),
        ];
    }

    /**
     * Comptes actifs sur 30 jours par version de l'appli et plateforme,
     * d'après le jeton le plus récent de chacun.
     *
     * @return list<array{version: string, platform: string, accounts: int}>
     */
    public function versions(): array
    {
        $latest = DB::table('personal_access_tokens')
            ->where('tokenable_type', (new User)->getMorphClass())
            ->where('last_used_at', '>=', now()->subDays(30))
            ->orderBy('last_used_at')
            ->get(['tokenable_id', 'client_platform', 'client_version'])
            ->keyBy('tokenable_id');

        $platforms = ['web' => 'Web', 'desktop' => 'Bureau'];

        return $latest
            ->countBy(fn (object $token) => ($token->client_version ?? 'Avant 2.0').'|'.($platforms[$token->client_platform] ?? 'Inconnue'))
            ->sortDesc()
            ->map(function (int $accounts, string $key) {
                [$version, $platform] = explode('|', $key);

                return ['version' => $version, 'platform' => $platform, 'accounts' => $accounts];
            })
            ->values()
            ->all();
    }

    /**
     * Comptes par domaine d'adresse scolaire et par établissement rattaché.
     * Sous le seuil, regroupés dans une seule ligne, jamais nommés.
     *
     * @return array{domains: array{named: array<string, int>, others: int}, institutions: array{named: array<string, int>, others: int}}
     */
    public function establishments(): array
    {
        $domains = User::query()->whereNull('anonymized_at')->where('is_academic', true)->pluck('email')
            ->map(fn (string $email) => mb_strtolower((string) substr(strrchr($email, '@') ?: '', 1)))
            ->filter()
            ->countBy();

        $institutions = DB::table('users')
            ->join('education_institutions', 'education_institutions.id', '=', 'users.education_institution_id')
            ->whereNull('users.anonymized_at')
            ->groupBy('education_institutions.id', 'education_institutions.name')
            ->selectRaw('education_institutions.name as name, count(*) as total')
            ->pluck('total', 'name')
            ->map(fn ($total) => (int) $total);

        return ['domains' => $this->threshold($domains->all()), 'institutions' => $this->threshold($institutions->all())];
    }

    /**
     * @param  array<string, int>  $counts
     * @return array{named: array<string, int>, others: int}
     */
    private function threshold(array $counts): array
    {
        arsort($counts);
        $named = array_filter($counts, fn (int $count) => $count >= self::ESTABLISHMENT_MINIMUM);

        return ['named' => $named, 'others' => array_sum($counts) - array_sum($named)];
    }

    /**
     * Ouvertures d'exercices sur les $days derniers jours, par exercice.
     *
     * @return array<string, array{start: int, solution: int}>
     */
    public function exerciseOpens(int $days = 30): array
    {
        $result = array_fill_keys(array_keys(ExerciseOpenedRequest::EXERCISES), ['start' => 0, 'solution' => 0]);

        DB::table('exercise_opens')
            ->where('day', '>=', StatsCalendar::today()->subDays($days - 1)->toDateString())
            ->groupBy('exercise', 'mode')
            ->selectRaw('exercise, mode, sum(count) as total')
            ->get()
            ->each(function (object $row) use (&$result): void {
                if (isset($result[$row->exercise]) && in_array($row->mode, ExerciseOpenedRequest::MODES, true)) {
                    $result[$row->exercise][$row->mode] = (int) $row->total;
                }
            });

        return $result;
    }

    /**
     * Le dernier relevé d'adoption de la 2.0, et les totaux sur 30 jours.
     *
     * @return array{day: CarbonImmutable|null, documents: int, inheritance: int|null, relative: int|null, cif: int|null, reviewed: int|null, exams: int, exercises: int}
     */
    public function adoption(): array
    {
        $last = DailyStat::query()->whereNotNull('docs_inheritance')->orderByDesc('day')->first();
        $since = StatsCalendar::today()->subDays(30)->toDateString();
        $window = DailyStat::query()->where('day', '>=', $since);

        return [
            'day' => $last === null ? null : CarbonImmutable::parse($last->day),
            'documents' => Document::query()->count(),
            'inheritance' => $last?->docs_inheritance,
            'relative' => $last?->docs_relative,
            'cif' => $last?->docs_cif,
            'reviewed' => $last?->docs_reviewed,
            'exams' => (int) (clone $window)->sum('exams_started'),
            'exercises' => (int) (clone $window)->sum('exercises_opened'),
        ];
    }

    /**
     * Requêtes de l'API par jour de semaine et heure de Paris, sur 30 jours,
     * lues dans hours.json. null si le relevé manque ou ne se lit pas.
     *
     * @return list<list<int>>|null 7 lignes (lundi en tête) de 24 nombres
     */
    public function peakHours(): ?array
    {
        $path = config('traffic.directory').'/hours.json';

        if (! File::exists($path)) {
            return null;
        }

        try {
            $grid = json_decode(File::get($path), true, 8, JSON_THROW_ON_ERROR)['grid'] ?? null;
        } catch (Throwable) {
            return null;
        }

        if (! is_array($grid) || count($grid) !== 7) {
            return null;
        }

        $result = [];
        foreach ($grid as $row) {
            if (! is_array($row) || count($row) !== 24) {
                return null;
            }
            $result[] = array_map(fn ($value) => max(0, (int) $value), array_values($row));
        }

        return $result;
    }
}
