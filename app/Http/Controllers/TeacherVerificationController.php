<?php

namespace App\Http\Controllers;

use App\Actions\Teacher\RequestTeacherVerification;
use App\Http\Requests\Teacher\StoreTeacherVerificationRequest;
use App\Models\TeacherVerificationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Demander à être reconnu prof quand l'adresse n'est pas dans la liste des
 * domaines scolaires. Un administrateur décide, depuis l'administration.
 */
class TeacherVerificationController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $latest = TeacherVerificationRequest::query()->where('user_id', $request->user()->id)->latest('id')->first();

        return response()->json(['data' => $latest === null ? null : self::present($latest)]);
    }

    public function store(StoreTeacherVerificationRequest $request, RequestTeacherVerification $verification): JsonResponse
    {
        $user = $request->user();

        if ($user->isTeacher()) {
            return response()->json(['message' => __('Votre compte a déjà le rôle prof.')], 409);
        }

        if (! $user->hasVerifiedEmail()) {
            return response()->json(['message' => __('Confirmez d’abord votre adresse email.')], 403);
        }

        $created = DB::transaction(function () use ($user, $request, $verification) {
            $pending = TeacherVerificationRequest::query()->where('user_id', $user->id)->pending()->lockForUpdate()->exists();

            return $pending ? null : $verification->handle($user, $request->validated('institution'), $request->validated('message'));
        });

        if ($created === null) {
            return response()->json(['message' => __('Une demande est déjà en attente.')], 409);
        }

        return response()->json(['data' => self::present($created)], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(TeacherVerificationRequest $request): array
    {
        return [
            'id' => $request->id,
            'status' => $request->status,
            'institution' => $request->institution,
            'decision_note' => $request->status === TeacherVerificationRequest::REJECTED ? $request->decision_note : null,
            'created_at' => $request->created_at?->toIso8601String(),
            'decided_at' => $request->decided_at?->toIso8601String(),
        ];
    }
}
