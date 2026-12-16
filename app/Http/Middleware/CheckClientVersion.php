<?php

namespace App\Http\Middleware;

use App\Models\Document;
use App\Models\Submission;
use App\Support\RichContent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Une application trop ancienne ne doit plus écrire.
 *
 * L'application envoie sa version dans X-Meriz-Version. Un client sans cet
 * entête date d'avant la 2.0 : il ignore l'héritage, les CIF et les statuts
 * de relecture, et les effacerait en enregistrant. Il reste accepté pendant
 * la transition (config clients.legacy_until), sauf sur un contenu qui porte
 * déjà ces données. Les lectures passent toujours : rien ne se perd à lire.
 *
 * Même chose pour les fonctions plus récentes (règles de nommage, SQLite,
 * options du SQL) : un client plus ancien que la version de chacune
 * (clients.feature_versions) ne peut pas écraser un contenu qui la porte.
 *
 * Le refus est un 426 : l'application à jour garde la modification en file
 * et propose de recharger.
 */
class CheckClientVersion
{
    public const MESSAGE = 'Cette version de Meriz ne peut plus enregistrer. Rechargez la page ou mettez le logiciel à jour : vos modifications restent sur cet appareil.';

    private const WRITES = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Toujours ouvertes : se connecter, se déconnecter, lire l'état, et ce
     * qui vient du site ou ne touche à aucun document (contact, compteur
     * d'exercices). Le site n'envoie pas de version, ni Ko-fi pour ses dons.
     */
    private const EXEMPT = ['api/auth/*', 'api/status', 'api/health', 'api/contact', 'api/stats/*', 'api/kofi/*'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), self::WRITES, true) || $request->is(...self::EXEMPT)) {
            return $next($request);
        }

        $version = $this->version($request);

        // Une seule lecture du contenu en place, et seulement si elle sert.
        $stored = false;
        $content = function () use (&$stored, $request): ?string {
            if ($stored === false) {
                $stored = $this->storedContent($request);
            }

            return $stored;
        };

        $needed = $this->neededVersion($version, $content);
        if ($needed !== null) {
            return $this->refuse($needed);
        }

        if ($version !== null) {
            $minimum = config('clients.minimum_version');

            return is_string($minimum) && version_compare($version, $minimum, '<')
                ? $this->refuse()
                : $next($request);
        }

        if ($this->transitionIsOver() || RichContent::has($content())) {
            return $this->refuse();
        }

        return $next($request);
    }

    /**
     * La version exigée par une fonction récente du contenu en place, si
     * ce client est plus ancien ; sinon null. Le contenu n'est lu que
     * pour un client qui pourrait être trop ancien.
     *
     * @param  Closure(): ?string  $content
     */
    private function neededVersion(?string $version, Closure $content): ?string
    {
        $versions = array_filter((array) config('clients.feature_versions'), 'is_string');
        $tooOld = array_filter($versions, fn (string $minimum) => $version === null || version_compare($version, $minimum, '<'));

        if ($tooOld === []) {
            return null;
        }

        foreach (RichContent::features($content()) as $feature) {
            if (isset($tooOld[$feature])) {
                return $tooOld[$feature];
            }
        }

        return null;
    }

    /** La version annoncée, ou null pour un client d'avant la 2.0. */
    private function version(Request $request): ?string
    {
        $header = $request->header('X-Meriz-Version');

        return is_string($header) && preg_match('/^\d+\.\d+\.\d+$/', $header) === 1 ? $header : null;
    }

    private function transitionIsOver(): bool
    {
        $until = config('clients.legacy_until');

        return is_string($until) && Carbon::parse($until)->endOfDay()->isPast();
    }

    /**
     * Le contenu que cette écriture remplacerait, ou null. Lecture par
     * identifiant brut, avant la liaison des modèles et la Policy. Sur le
     * document d'autrui, un 426 dirait seulement qu'il porte des données
     * récentes, et son identifiant ne se devine pas.
     */
    private function storedContent(Request $request): ?string
    {
        // Sans compte, l'authentification répond 401 : rien à protéger ici.
        $user = $request->user('sanctum');

        if ($user === null) {
            return null;
        }

        if ($request->is('api/documents/*') && in_array($request->method(), ['PUT', 'PATCH'], true)) {
            return $request->segment(4) === null
                ? Document::query()->whereKey($request->segment(3))->value('content')
                : null;
        }

        if ($request->isMethod('PUT') && $request->is('api/assignments/*/submission')) {
            return Submission::query()
                ->where('assignment_id', $request->segment(3))
                ->where('user_id', $user->getAuthIdentifier())
                ->value('content');
        }

        return null;
    }

    private function refuse(?string $minimum = null): Response
    {
        return response()->json([
            'message' => self::MESSAGE,
            'minimum_version' => $minimum ?? config('clients.minimum_version'),
        ], 426);
    }
}
