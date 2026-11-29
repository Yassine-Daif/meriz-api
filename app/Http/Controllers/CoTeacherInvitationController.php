<?php

namespace App\Http\Controllers;

use App\Http\Resources\ClassroomResource;
use App\Http\Resources\PublicProfileResource;
use App\Models\ClassroomTeacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Les invitations de co-prof reçues par le compte connecté. Une invitation
 * d'un autre n'existe pas : 404.
 */
class CoTeacherInvitationController extends Controller
{
    public const MEMBER_MESSAGE = 'Vous êtes élève de cette classe. Quittez-la avant d’y entrer comme co-prof.';

    public const TEACHER_ONLY_MESSAGE = 'Seul un compte prof peut devenir co-prof.';

    public function index(Request $request): JsonResponse
    {
        $invitations = ClassroomTeacher::where('user_id', $request->user()->id)
            ->whereNull('accepted_at')
            ->with('classroom.teacher')
            ->oldest()
            ->get();

        return response()->json(['data' => $invitations->map(fn (ClassroomTeacher $seat) => [
            'id' => $seat->id,
            'classroom' => ['id' => $seat->classroom->id, 'name' => $seat->classroom->name],
            'teacher' => (new PublicProfileResource($seat->classroom->teacher))->toArray($request),
            'rights' => $seat->rights(),
            'invited_at' => $seat->created_at?->toIso8601String(),
        ])->values()]);
    }

    public function accept(Request $request, string $invitation): ClassroomResource
    {
        $user = $request->user();

        $seat = DB::transaction(function () use ($user, $invitation) {
            $seat = $this->pending($user->id, $invitation)->lockForUpdate()->firstOrFail();

            if (! $user->isTeacher()) {
                throw ValidationException::withMessages(['invitation' => self::TEACHER_ONLY_MESSAGE]);
            }
            if ($seat->classroom->hasMember($user)) {
                throw ValidationException::withMessages(['invitation' => self::MEMBER_MESSAGE]);
            }

            $seat->forceFill(['accepted_at' => now()])->save();

            return $seat;
        });

        return ClassroomResource::detailed($seat->classroom, $user);
    }

    public function decline(Request $request, string $invitation): Response
    {
        $this->pending($request->user()->id, $invitation)->firstOrFail()->delete();

        return response()->noContent();
    }

    /**
     * @return Builder<ClassroomTeacher>
     */
    private function pending(int $userId, string $id)
    {
        return ClassroomTeacher::whereKey($id)->where('user_id', $userId)->whereNull('accepted_at');
    }
}
