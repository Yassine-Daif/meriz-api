<?php

namespace App\Http\Controllers;

use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;

/**
 * Reçoit un message du formulaire de contact du site. Il se lit ensuite
 * dans l'admin, Pilotage > Messages de contact. Aucun email n'est envoyé.
 */
class ContactMessageController extends Controller
{
    public function store(StoreContactMessageRequest $request): JsonResponse
    {
        // Un robot reçoit la même réponse qu'une personne, et rien n'est gardé.
        if (! $request->looksAutomated()) {
            ContactMessage::create([
                ...$request->safe()->only(['name', 'email', 'topic', 'message', 'language']),
                'details' => $request->advertisingDetails(),
            ]);
        }

        return response()->json(['message' => 'Message reçu.'], 202);
    }
}
