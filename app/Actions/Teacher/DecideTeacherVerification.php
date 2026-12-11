<?php

namespace App\Actions\Teacher;

use App\Enums\UsageCategory;
use App\Models\TeacherVerificationRequest;
use App\Models\User;
use App\Notifications\TeacherVerificationDecided;
use App\Services\ActivateVerifiedTeacher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Valide ou refuse une demande de vérification prof, depuis
 * l'administration.
 *
 * Valider écrit teacher_verified_at : le rôle prof arrive tout de suite si
 * l'email est confirmé, sinon à la confirmation (ActivateVerifiedTeacher).
 * Dans les deux cas, la personne reçoit un email dans la langue de sa
 * demande.
 */
class DecideTeacherVerification
{
    public function __construct(private readonly ActivateVerifiedTeacher $activate) {}

    public function approve(TeacherVerificationRequest $request, User $admin, ?string $note = null): void
    {
        DB::transaction(function () use ($request, $admin, $note) {
            $this->close($request, TeacherVerificationRequest::APPROVED, $admin, $note);
            $this->approveUser($request->user);
        });

        $this->tell($request);
    }

    /**
     * Valide un compte sans demande (depuis un message de contact). Pas
     * d'email ici : l'administrateur répond lui-même au message.
     */
    public function approveUser(User $user): void
    {
        $user->forceFill([
            'usage_category' => UsageCategory::Teacher,
            'teacher_verified_at' => now(),
            'teacher_verification_source' => 'admin',
        ])->save();
        $this->activate->handle($user);
    }

    public function reject(TeacherVerificationRequest $request, User $admin, string $reason): void
    {
        $this->close($request, TeacherVerificationRequest::REJECTED, $admin, $reason);
        $this->tell($request);
    }

    private function close(TeacherVerificationRequest $request, string $status, User $admin, ?string $note): void
    {
        $request->forceFill([
            'status' => $status,
            'decided_by' => $admin->id,
            'decided_at' => now(),
            'decision_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
        ])->save();
    }

    private function tell(TeacherVerificationRequest $request): void
    {
        try {
            $request->user->notify((new TeacherVerificationDecided($request))->locale($request->locale));
        } catch (Throwable $e) {
            Log::error("Réponse à la demande de vérification prof {$request->id} non envoyée.", ['exception' => $e]);
        }
    }
}
