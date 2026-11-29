<?php

namespace App\Http\Controllers;

use App\Actions\Classrooms\InviteCoTeacher;
use App\Http\Requests\Classrooms\InviteCoTeacherRequest;
use App\Http\Requests\Classrooms\UpdateCoTeacherRightsRequest;
use App\Http\Resources\ClassroomResource;
use App\Models\Classroom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * L'équipe enseignante d'une classe. Le responsable invite, règle les
 * droits et retire. Un co-prof peut partir de lui-même.
 *
 * {seat} est l'identifiant d'une place de co-prof, cherché seulement dans
 * cette classe, elle-même cherchée parmi les classes visibles.
 */
class ClassroomTeacherController extends Controller
{
    public const OWNER_OR_SELF_MESSAGE = 'Seul le prof responsable retire un co-prof. Un co-prof peut quitter l’équipe de lui-même.';

    public function store(InviteCoTeacherRequest $request, Classroom $classroom, InviteCoTeacher $invite): JsonResponse
    {
        $invite->handle($classroom, $request->user(), $request->validated('email'));

        return ClassroomResource::detailed($classroom, $request->user())->response()->setStatusCode(201);
    }

    public function update(UpdateCoTeacherRightsRequest $request, Classroom $classroom, string $seat): ClassroomResource
    {
        $classroom->teacherSeats()->findOrFail($seat)->forceFill($request->rights())->save();

        return ClassroomResource::detailed($classroom, $request->user());
    }

    /**
     * Retirer un co-prof ou annuler une invitation (responsable), ou
     * quitter l'équipe (le co-prof lui-même). Ses notes restent signées de
     * son nom.
     */
    public function destroy(Request $request, Classroom $classroom, string $seat): Response
    {
        $place = $classroom->teacherSeats()->findOrFail($seat);
        $user = $request->user();

        abort_unless($classroom->isOwnedBy($user) || $place->user_id === $user->id, 403, self::OWNER_OR_SELF_MESSAGE);

        $place->delete();

        return response()->noContent();
    }
}
