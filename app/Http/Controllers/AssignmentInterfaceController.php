<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Lecture légère : aucun énoncé, modèle de base ou corrigé lors du suivi. */
class AssignmentInterfaceController extends Controller
{
    public function show(Assignment $assignment): JsonResponse
    {
        Gate::authorize('view', $assignment);

        return response()->json(['data' => [
            'interface_settings' => $assignment->interface_settings,
            // Conventions du devoir : appliquées à l'ouverture du travail.
            'conventions_settings' => $assignment->conventions_settings,
            // L'éditeur relit ceci toutes les 10 secondes : un examen lancé ou
            // levé s'applique sans recharger la page.
            'exam' => [
                'active' => $assignment->examModeActive(),
                'settings' => $assignment->examSettings(),
            ],
        ]])
            ->header('Cache-Control', 'no-store');
    }
}
