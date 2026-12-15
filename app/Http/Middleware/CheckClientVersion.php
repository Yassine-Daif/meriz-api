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

        if ($version !== null) {
            $minimum = config('clients.minimum_version');

            return is_string($minimum) && version_compare($version, $minimum, '<')
                ? $this->refuse()
                : $next($request);
        }

        if ($this->transitionIsOver() || $this->touchesRichContent($request)) {
            return $this->refuse();
        }

        return $next($request);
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
     * L'écriture remplace-t-elle un contenu qui porte des données 2.0 ?
     * Lecture par identifiant brut, avant la liaison des modèles et la
     * Policy. Sur le document d'autrui, un 426 dirait seulement qu'il porte
     * des données 2.0, et son identifiant ne se devine pas.
     */
    private function touchesRichContent(Request $request): bool
    {
        // Sans compte, l'authentification répond 401 : rien à protéger ici.
        $user = $request->user('sanctum');

        if ($user === null) {
            return false;
        }

        if ($request->is('api/documents/*') && in_array($request->method(), ['PUT', 'PATCH'], true)) {
            $id = $request->segment(3);

            return $request->segment(4) === null
                && RichContent::has(Document::query()->whereKey($id)->value('content'));
        }

        if ($request->isMethod('PUT') && $request->is('api/assignments/*/submission')) {
            return RichContent::has(Submission::query()
                ->where('assignment_id', $request->segment(3))
                ->where('user_id', $user->getAuthIdentifier())
                ->value('content'));
        }

        return false;
    }

    private function refuse(): Response
    {
        return response()->json([
            'message' => self::MESSAGE,
            'minimum_version' => config('clients.minimum_version'),
        ], 426);
    }
}
