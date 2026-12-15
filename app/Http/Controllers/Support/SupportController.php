<?php

namespace App\Http\Controllers\Support;

use App\Http\Controllers\Controller;
use App\Support\AdFree;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Masquer les publicités, pour son propre compte. Le droit vient d'un don
 * récent (AdFree) ; l'interrupteur hide_ads dit seulement si on s'en sert.
 */
class SupportController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate(['hide_ads' => ['required', 'boolean']]);
        $user = $request->user();
        AdFree::codeFor($user);

        if ($validated['hide_ads'] && AdFree::until($user) === null) {
            return response()->json([
                'message' => __('Masquer les publicités est réservé aux personnes qui soutiennent Meriz : un don d’au moins :amount € depuis la page de soutien, avec votre compte, l’active pendant :days jours.', ['amount' => AdFree::MINIMUM_AMOUNT, 'days' => AdFree::DAYS]),
                'errors' => ['hide_ads' => ['not_supporter']],
            ], 422);
        }

        $user->forceFill(['hide_ads' => (bool) $validated['hide_ads']])->save();

        return response()->json(['support' => AdFree::summary($user)]);
    }
}
