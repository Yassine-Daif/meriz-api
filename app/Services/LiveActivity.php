<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\UserRole;
use App\Http\Middleware\RecordActivity;
use App\Models\Assignment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Pusher\Pusher;
use Throwable;

/**
 * Ce qui se passe sur Meriz en ce moment, pour le tableau de bord.
 *
 * Que des nombres. Chaque source qui ne répond pas donne null, jamais une
 * erreur : le tableau de bord s'affiche toujours.
 */
class LiveActivity
{
    /** Un compte est actif s'il a appelé l'API dans ces dernières minutes. */
    public const ACTIVE_MINUTES = 5;

    /** Au-delà, le relevé des visiteurs est trop vieux pour être montré. */
    public const VISITORS_STALE_MINUTES = 15;

    /**
     * Comptes distincts actifs, par rôle et par plateforme.
     *
     * @return array{total: int, roles: array<string, int>, platforms: array<string, int>}
     */
    public function activeAccounts(): array
    {
        $since = now()->subMinutes(self::ACTIVE_MINUTES);

        // Un compte peut avoir plusieurs jetons : on garde sa plateforme la
        // plus récente, et il ne compte qu'une fois.
        $rows = DB::table('personal_access_tokens')
            ->join('users', 'users.id', '=', 'personal_access_tokens.tokenable_id')
            ->where('personal_access_tokens.tokenable_type', (new User)->getMorphClass())
            ->where('personal_access_tokens.last_used_at', '>=', $since)
            ->orderBy('personal_access_tokens.last_used_at')
            ->get(['users.id', 'users.role', 'personal_access_tokens.client_platform'])
            ->keyBy('id');

        $roles = [UserRole::Student->value => 0, UserRole::Teacher->value => 0];
        $platforms = ['web' => 0, 'desktop' => 0, RecordActivity::UNKNOWN => 0];

        foreach ($rows as $row) {
            $role = (string) $row->role;
            $roles[$role] = ($roles[$role] ?? 0) + 1;
            $platform = in_array($row->client_platform, RecordActivity::PLATFORMS, true) ? $row->client_platform : RecordActivity::UNKNOWN;
            $platforms[$platform]++;
        }

        return ['total' => $rows->count(), 'roles' => $roles, 'platforms' => $platforms];
    }

    public function examsRunning(): int
    {
        return Assignment::query()
            ->where('exam_mode', true)
            ->where('status', AssignmentStatus::Published)
            ->count();
    }

    /**
     * Documents ouverts à deux personnes ou plus, d'après Reverb.
     * null quand Reverb n'est pas joignable ou pas configuré.
     */
    public function coEditions(): ?int
    {
        // Rangé dans un tableau : le cache ne garde pas un null, et un Reverb
        // muet ferait attendre chaque rafraîchissement.
        return Cache::remember('admin.live.coeditions', 20, function (): array {
            $config = config('broadcasting.connections.reverb');

            if (config('broadcasting.default') !== 'reverb' || ! is_array($config) || empty($config['key'])) {
                return ['count' => null];
            }

            try {
                // Client à part, avec un délai court : le tableau de bord ne
                // doit pas attendre 30 secondes un serveur qui ne répond pas.
                $pusher = new Pusher($config['key'], $config['secret'], (string) $config['app_id'], [
                    ...$config['options'],
                    'timeout' => 2,
                ]);
                // Lecture en tableau : sans canal ouvert, Reverb répond
                // "channels": [] et getChannels() de la lib Pusher plante.
                $answer = $pusher->get('/channels', ['filter_by_prefix' => 'presence-documents.', 'info' => 'user_count'], true);
            } catch (Throwable) {
                return ['count' => null];
            }

            if (! is_array($answer)) {
                return ['count' => null];
            }

            $count = 0;
            foreach ((array) ($answer['channels'] ?? []) as $channel) {
                if (is_array($channel) && (int) ($channel['user_count'] ?? 0) >= 2) {
                    $count++;
                }
            }

            return ['count' => $count];
        })['count'];
    }

    /**
     * Visiteurs distincts sur une heure, estimés depuis les journaux nginx
     * par le script de fréquentation. null si le relevé manque ou date.
     *
     * @return array{site: int, app: int, generated_at: Carbon}|null
     */
    public function visitors(): ?array
    {
        $report = $this->liveReport();

        if ($report === null || $report['generated_at']->lt(now()->subMinutes(self::VISITORS_STALE_MINUTES))) {
            return null;
        }

        [$data, $generated] = [$report['data'], $report['generated_at']];

        return [
            'site' => max(0, (int) ($data['site'] ?? 0)),
            'app' => max(0, (int) ($data['app'] ?? 0)),
            'generated_at' => $generated,
        ];
    }

    /**
     * live.json tel qu'écrit par le script de fréquentation, quel que soit
     * son âge. null s'il manque ou ne se lit pas.
     *
     * @return array{data: array<string, mixed>, generated_at: Carbon}|null
     */
    public function liveReport(): ?array
    {
        $path = config('traffic.directory').'/live.json';

        if (! File::exists($path)) {
            return null;
        }

        try {
            $data = json_decode(File::get($path), true, 8, JSON_THROW_ON_ERROR);

            // Sans date, un relevé passerait pour frais : Carbon::parse('') vaut maintenant.
            if (! is_array($data) || ! is_string($data['generated_at'] ?? null) || $data['generated_at'] === '') {
                return null;
            }

            return ['data' => $data, 'generated_at' => Carbon::parse($data['generated_at'])];
        } catch (Throwable) {
            return null;
        }
    }
}
