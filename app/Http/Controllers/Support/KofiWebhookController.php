<?php

namespace App\Http\Controllers\Support;

use App\Http\Controllers\Controller;
use App\Models\SupporterPayment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Reçoit les paiements de la page Ko-fi de Meriz.
 *
 * Ko-fi envoie un champ `data`, du JSON, avec le jeton de vérification
 * affiché dans ses réglages (KOFI_VERIFICATION_TOKEN). Un paiement est
 * gardé une seule fois (kofi_transaction_id unique), puis rattaché à un
 * compte : par le code de soutien (MZ-XXXXXX) écrit dans le message, sinon
 * par l'email. Sinon, il attend dans l'admin qu'on le rattache à la main.
 * Un envoi d'essai de Ko-fi est gardé, marqué comme test.
 */
class KofiWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $token = (string) config('services.kofi.token');
        $data = json_decode((string) $request->input('data'), true);

        if ($token === '' || ! is_array($data) || ! hash_equals($token, (string) ($data['verification_token'] ?? ''))) {
            return response('', 403);
        }

        $transaction = (string) ($data['kofi_transaction_id'] ?? '');
        if ($transaction === '' || ! is_numeric($data['amount'] ?? null)) {
            return response('', 422);
        }

        $message = isset($data['message']) ? Str::limit((string) $data['message'], 2000, '') : null;
        $email = isset($data['email']) ? Str::lower(Str::limit(trim((string) $data['email']), 254, '')) : null;

        SupporterPayment::query()->firstOrCreate(['kofi_transaction_id' => Str::limit($transaction, 100, '')], [
            'user_id' => $this->owner($message, $email)?->id,
            'email' => $email,
            'from_name' => isset($data['from_name']) ? Str::limit((string) $data['from_name'], 120, '') : null,
            'amount' => round((float) $data['amount'], 2),
            'currency' => Str::upper(Str::limit((string) ($data['currency'] ?? 'EUR'), 3, '')),
            'type' => Str::limit((string) ($data['type'] ?? 'Donation'), 30, ''),
            'is_subscription' => (bool) ($data['is_subscription_payment'] ?? false),
            'is_public' => (bool) ($data['is_public'] ?? true),
            'is_test' => $transaction === SupporterPayment::KOFI_TEST_TRANSACTION,
            'message' => $message,
            'paid_at' => isset($data['timestamp']) ? Carbon::parse((string) $data['timestamp']) : now(),
        ]);

        return response('', 200);
    }

    /** Le compte de ce don : code de soutien d'abord, email ensuite. */
    private function owner(?string $message, ?string $email): ?User
    {
        if ($message && preg_match('/\bMZ-[A-Z0-9]{6}\b/i', $message, $match)) {
            $user = User::query()->where('supporter_code', Str::upper($match[0]))->whereNull('anonymized_at')->first();
            if ($user) {
                return $user;
            }
        }

        return $email
            ? User::query()->where('email', $email)->whereNull('anonymized_at')->first()
            : null;
    }
}
