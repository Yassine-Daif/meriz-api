<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Une maintenance programmée depuis l'admin, annoncée dans l'application.
 */
#[Fillable(['message', 'starts_at', 'ends_at'])]
class MaintenanceWindow extends Model
{
    /** Clé de l'annonce gardée en cache par ServiceStatusController. */
    public const CACHE_KEY = 'service-status.maintenance';

    protected static function booted(): void
    {
        // Une annonce corrigée dans l'admin se voit tout de suite.
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * La prochaine maintenance qui n'est pas finie : en cours, ou à venir.
     * Une fenêtre sans fin compte comme finie six heures après son début,
     * pour qu'un oubli dans l'admin ne laisse pas le bandeau à vie.
     */
    public static function upcoming(): ?self
    {
        $now = now();

        return self::query()
            ->where(fn ($query) => $query
                ->where('ends_at', '>', $now)
                ->orWhere(fn ($open) => $open->whereNull('ends_at')->where('starts_at', '>', $now->copy()->subHours(6))))
            ->orderBy('starts_at')
            ->first();
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
