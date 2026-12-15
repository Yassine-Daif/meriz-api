<?php

namespace App\Support;

use App\Models\SupporterPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Masquer les publicités : réservé aux comptes qui ont fait un don d'au
 * moins MINIMUM_AMOUNT depuis la page de soutien (Ko-fi), pendant DAYS
 * jours après ce don. Un soutien mensuel renouvelle la date tout seul.
 */
final class AdFree
{
    public const MINIMUM_AMOUNT = 3;

    public const DAYS = 30;

    /** Fin du droit au masquage, ou null si le compte n'y a pas droit. */
    public static function until(User $user): ?CarbonImmutable
    {
        $paidAt = SupporterPayment::query()
            ->real()
            ->where('user_id', $user->id)
            ->where('amount', '>=', self::MINIMUM_AMOUNT)
            ->max('paid_at');

        if ($paidAt === null) {
            return null;
        }

        $until = CarbonImmutable::parse($paidAt)->addDays(self::DAYS);

        return $until->isFuture() ? $until : null;
    }

    /** Le code à coller dans le message du don, créé au premier besoin. */
    public static function codeFor(User $user): string
    {
        if ($user->supporter_code) {
            return $user->supporter_code;
        }

        do {
            $code = 'MZ-'.Str::upper(Str::random(6));
        } while (User::query()->where('supporter_code', $code)->exists());

        $user->forceFill(['supporter_code' => $code])->save();

        return $code;
    }

    /**
     * Ce que /me renvoie au titulaire du compte.
     *
     * @return array{code: string|null, ads_free_until: string|null, hide_ads: bool}
     */
    public static function summary(User $user): array
    {
        $until = self::until($user);

        return [
            'code' => $user->supporter_code,
            'ads_free_until' => $until?->toIso8601String(),
            'hide_ads' => $until !== null && $user->hide_ads,
        ];
    }
}
