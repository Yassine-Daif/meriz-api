<?php

namespace App\Http\Controllers;

use App\Http\Requests\Stats\ExerciseOpenedRequest;
use App\Support\StatsCalendar;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Compte une ouverture d'exercice : un total par jour, exercice et mode.
 * Ni compte, ni adresse, ni navigateur n'est gardé.
 */
class ExerciseOpenedController extends Controller
{
    public function __invoke(ExerciseOpenedRequest $request): Response
    {
        $key = [
            'day' => StatsCalendar::today()->toDateString(),
            'exercise' => $request->validated('exercise'),
            'mode' => $request->validated('mode'),
        ];

        // Créer la ligne si besoin puis incrémenter : deux requêtes
        // simultanées ne perdent aucune ouverture.
        DB::table('exercise_opens')->insertOrIgnore([...$key, 'count' => 0]);
        DB::table('exercise_opens')->where($key)->increment('count');

        return response()->noContent();
    }
}
