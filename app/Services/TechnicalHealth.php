<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * L'état technique de Meriz, pour la page Santé et le résumé du tableau
 * de bord. Chaque source muette donne null, jamais une erreur.
 */
class TechnicalHealth
{
    /** Une sauvegarde par nuit : au-delà, la dernière a été manquée. */
    public const BACKUP_LATE_HOURS = 26;

    public function __construct(
        private readonly TrafficReport $traffic,
        private readonly LiveActivity $live,
    ) {}

    /** Réponses 5xx de l'API sur 1 ou 7 jours, d'après GoAccess. null sans rapport. */
    public function serverErrors(int $days): ?int
    {
        $report = $this->traffic->read('api', $days);

        if ($report === null) {
            return null;
        }

        return (int) collect($report['statuses'] ?? [])
            ->filter(fn ($row) => is_array($row) && preg_match('/^5\d\d/', (string) ($row['label'] ?? '')) === 1)
            ->sum(fn (array $row) => (int) ($row['hits'] ?? 0));
    }

    /**
     * Dernière sauvegarde complète (base et fichiers privés), relevée par le
     * script de fréquentation dans live.json.
     *
     * @return array{at: Carbon, base: int, private: int, late: bool}|null
     */
    public function backup(): ?array
    {
        $backup = $this->live->liveReport()['data']['backup'] ?? null;

        if (! is_array($backup) || ! is_string($backup['at'] ?? null)) {
            return null;
        }

        try {
            $at = Carbon::parse($backup['at']);
        } catch (Throwable) {
            return null;
        }

        return [
            'at' => $at,
            'base' => max(0, (int) ($backup['base'] ?? 0)),
            'private' => max(0, (int) ($backup['private'] ?? 0)),
            'late' => $at->lt(now()->subHours(self::BACKUP_LATE_HOURS)),
        ];
    }

    /** @return array{pending: int, failed: int} */
    public function jobs(): array
    {
        return ['pending' => DB::table('jobs')->count(), 'failed' => DB::table('failed_jobs')->count()];
    }

    public function realtimeAnswers(): bool
    {
        return $this->live->coEditions() !== null;
    }

    /** Date du dernier relevé de fréquentation, null s'il manque. */
    public function trafficReportAt(): ?Carbon
    {
        return $this->live->liveReport()['generated_at'] ?? null;
    }

    /**
     * Ce qui demande un coup d'œil, en phrases. Liste vide : tout va bien.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];
        $backup = $this->backup();
        $report = $this->trafficReportAt();
        $jobs = $this->jobs();
        $errors = $this->serverErrors(1);

        if ($backup === null) {
            $problems[] = 'Aucune sauvegarde complète relevée.';
        } elseif ($backup['late']) {
            $problems[] = 'Dernière sauvegarde complète il y a plus de '.self::BACKUP_LATE_HOURS.' heures.';
        } elseif ($backup['private'] === 0) {
            $problems[] = 'La dernière sauvegarde ne contient pas les fichiers privés.';
        }

        if ($report === null || $report->lt(now()->subMinutes(LiveActivity::VISITORS_STALE_MINUTES))) {
            $problems[] = 'Le relevé de fréquentation manque ou date de plus de '.LiveActivity::VISITORS_STALE_MINUTES.' minutes.';
        }

        if ($errors !== null && $errors > 0) {
            $problems[] = $errors.' erreur(s) serveur (5xx) aujourd’hui.';
        }

        if ($jobs['failed'] > 0) {
            $problems[] = $jobs['failed'].' tâche(s) en échec.';
        }

        if (! $this->realtimeAnswers()) {
            $problems[] = 'Le serveur temps réel ne répond pas ou n’est pas configuré.';
        }

        return $problems;
    }
}
