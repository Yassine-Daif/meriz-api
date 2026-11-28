<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\StatsCalendar;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Relève l'activité d'un compte pour les statistiques de l'admin.
 *
 * Deux traces seulement :
 * - le jour d'activité et la plateforme, une ligne par jour au plus, gardée
 *   35 jours pour compter les actifs distincts sur 7 et 30 jours ;
 * - sur le jeton, que Sanctum met déjà à jour à chaque appel : la
 *   plateforme, la version de l'application et le dernier jour relevé.
 *
 * Le jeton est déjà chargé : tant que rien ne change, aucune requête de plus.
 * Lu après la réponse, quand l'authentification par jeton a eu lieu.
 */
class RecordActivity
{
    /** Valeurs de X-Meriz-Platform envoyées par l'application. */
    public const PLATFORMS = ['web', 'desktop'];

    public const UNKNOWN = 'unknown';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        // Un jeton supprimé pendant l'appel (déconnexion, suppression du
        // compte) n'a plus rien à relever.
        if ($user instanceof User && $token instanceof PersonalAccessToken && $token->exists === true) {
            $this->record($user, $token, $this->platform($request), $this->version($request));
        }

        return $response;
    }

    private function record(User $user, PersonalAccessToken $token, string $platform, ?string $version): void
    {
        $today = StatsCalendar::today()->toDateString();
        $known = $token->client_active_on === $today && $token->client_platform === $platform;

        if (! $known) {
            DB::table('user_activity_days')->insertOrIgnore([
                'user_id' => $user->id,
                'day' => $today,
                'platform' => $platform,
            ]);
        }

        if ($known && $token->client_version === $version) {
            return;
        }

        $token->forceFill([
            'client_platform' => $platform,
            'client_version' => $version,
            'client_active_on' => $today,
        ])->saveQuietly();
    }

    private function platform(Request $request): string
    {
        $header = $request->header('X-Meriz-Platform');

        return in_array($header, self::PLATFORMS, true) ? $header : self::UNKNOWN;
    }

    private function version(Request $request): ?string
    {
        $header = $request->header('X-Meriz-Version');

        return is_string($header) && preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,6}$/', $header) === 1 ? $header : null;
    }
}
