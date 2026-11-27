<?php

namespace App\Http\Middleware;

use App\Models\Assignment;
use App\Models\ExamEvent;
use App\Models\User;
use App\Services\ExamSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pendant un examen, l'élève n'atteint que l'épreuve.
 *
 * Liste blanche : tout ce qui n'y figure pas reçoit 423, et le refus entre
 * dans la trace de la séance. Les paramètres sont lus bruts, avant la
 * liaison des modèles, pour ne rien charger de ce qui sera refusé.
 *
 * Limite assumée : le serveur ferme Meriz, pas le reste du poste.
 */
class RestrictDuringExam
{
    public const MESSAGE = 'Examen en cours : cette action est fermée jusqu\'à la fin de l\'épreuve.';

    /** Routes ouvertes quel que soit leur paramètre. */
    private const OPEN = [
        'GET api/me',
        'PATCH api/me',
        'GET api/me/exam',
    ];

    /** Routes ouvertes seulement sur le devoir d'examen. */
    private const EXAM_ASSIGNMENT = [
        'GET api/assignments/{assignment}',
        'GET api/assignments/{assignment}/interface-settings',
        'GET api/assignments/{assignment}/image',
        'POST api/assignments/{assignment}/start',
        'POST api/assignments/{assignment}/copy',
        'GET api/assignments/{assignment}/submission',
        'PUT api/assignments/{assignment}/submission',
        'POST api/assignments/{assignment}/exam-events',
    ];

    /** Routes ouvertes seulement sur le document d'examen de l'élève. */
    private const EXAM_DOCUMENT = [
        'GET api/documents/{document}',
        'PUT api/documents/{document}',
        'PATCH api/documents/{document}',
        'GET api/documents/{document}/comments',
    ];

    public function __construct(private ExamSession $exams) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $exam = $this->exams->activeFor($user);

        if ($exam === null || $this->allowed($request, $exam, $user)) {
            return $next($request);
        }

        $this->exams->record($exam, $user, ExamEvent::BLOCKED, details: [
            'route' => $request->method().' '.$request->route()?->uri(),
        ], coalesceSeconds: 60);

        return response()->json([
            'message' => self::MESSAGE,
            'exam' => ['assignment_id' => $exam->id],
        ], 423);
    }

    private function allowed(Request $request, Assignment $exam, User $user): bool
    {
        $route = $request->route();

        if ($route === null) {
            return false;
        }

        $key = $request->method().' '.$route->uri();

        if (in_array($key, self::OPEN, true)) {
            return true;
        }

        if (in_array($key, self::EXAM_ASSIGNMENT, true)) {
            return $route->originalParameter('assignment') === $exam->id;
        }

        if (in_array($key, self::EXAM_DOCUMENT, true)) {
            $documentId = $this->exams->documentId($exam, $user);

            return $documentId !== null && $route->originalParameter('document') === $documentId;
        }

        return false;
    }
}
