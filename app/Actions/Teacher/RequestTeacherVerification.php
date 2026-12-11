<?php

namespace App\Actions\Teacher;

use App\Models\TeacherVerificationRequest;
use App\Models\User;
use App\Notifications\NewTeacherVerificationRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Enregistre une demande de vérification prof et prévient les
 * administrateurs. Un échec d'envoi ne fait pas échouer la demande : elle
 * reste visible dans l'administration.
 */
class RequestTeacherVerification
{
    public function handle(User $user, string $institution, ?string $message): TeacherVerificationRequest
    {
        $request = TeacherVerificationRequest::query()->create([
            'user_id' => $user->id,
            'institution' => trim($institution),
            'message' => $message !== null && trim($message) !== '' ? trim($message) : null,
            'locale' => app()->getLocale() === 'en' ? 'en' : 'fr',
        ]);

        try {
            $admins = User::query()->where('is_admin', true)->whereNull('anonymized_at')->get();
            Notification::send($admins, (new NewTeacherVerificationRequest)->locale('fr'));
        } catch (Throwable $e) {
            Log::error("Alerte de demande de vérification prof non envoyée (demande {$request->id}).", ['exception' => $e]);
        }

        return $request;
    }
}
