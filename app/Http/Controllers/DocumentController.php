<?php

namespace App\Http\Controllers;

use App\Actions\Documents\CreateDocument;
use App\Actions\Documents\UpdateDocument;
use App\Events\WorkUpdated;
use App\Http\Requests\Documents\IndexDocumentsRequest;
use App\Http\Requests\Documents\StoreDocumentRequest;
use App\Http\Requests\Documents\UpdateDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\ExamEvent;
use App\Services\ExamSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Le paramètre {document} est résolu dans les documents de l'utilisateur
 * connecté (voir AppServiceProvider). La Policy revérifie la propriété.
 */
class DocumentController extends Controller
{
    public function index(IndexDocumentsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Document::class);

        // Liste strictement personnelle : les documents de groupe se listent
        // par GET /api/groups/{id}/documents.
        $documents = $request->user()->documents()
            ->personal()
            ->select(['id', 'name', 'assignment_id', 'group_id', 'last_observed_at', 'created_at', 'updated_at'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return DocumentResource::collection($documents);
    }

    public function store(StoreDocumentRequest $request, CreateDocument $createDocument): JsonResponse
    {
        Gate::authorize('create', Document::class);

        $document = $createDocument->handle($request->user(), $request->validated());

        return (new DocumentResource($document))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Document $document, ExamSession $exams): DocumentResource
    {
        Gate::authorize('view', $document);

        if ($document->assignment !== null) {
            $exams->recordWork($document->assignment, $request->user(), ExamEvent::WORK_OPENED, coalesceSeconds: 60);
        }

        return new DocumentResource($document);
    }

    public function update(UpdateDocumentRequest $request, Document $document, UpdateDocument $update, ExamSession $exams): DocumentResource
    {
        Gate::authorize('update', $document);

        $update->handle($document, $request->validated());

        // Pendant un examen, l'enregistrement automatique tourne souvent :
        // une ligne par minute suffit à dire que l'élève travaille.
        if ($document->assignment !== null) {
            $exams->recordWork($document->assignment, $request->user(), ExamEvent::WORK_SAVED, coalesceSeconds: 60);
        }

        // Travail rattaché à un devoir : on annonce la mise à jour. C'est
        // WorkUpdated qui décide de partir ou non, selon le drapeau de suivi.
        if ($document->assignment_id !== null) {
            WorkUpdated::dispatch($document);
        }

        return new DocumentResource($document);
    }

    public function destroy(Document $document): Response
    {
        Gate::authorize('delete', $document);

        $document->delete();

        return response()->noContent();
    }
}
