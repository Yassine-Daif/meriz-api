<?php

namespace App\Models;

use App\Support\StatsCalendar;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Une annonce sponsorisée, sur meriz.fr et l'accueil de l'appli.
 *
 * Exclusivité : une seule annonce à la fois, les périodes ne se chevauchent
 * pas (overlaps). L'image vit sur le disque local et passe par le serveur
 * Meriz : le visiteur ne charge jamais rien chez l'annonceur. Les compteurs
 * (sponsor_stats) sont des totaux par jour, sans donnée de visiteur.
 *
 * @property int $id
 * @property string $advertiser
 * @property string $title
 * @property string $text
 * @property string $url
 * @property string|null $image_path
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 */
#[Fillable(['advertiser', 'title', 'text', 'url', 'image_path', 'starts_on', 'ends_on', 'notes'])]
class Sponsor extends Model
{
    public const IMAGE_DISK = 'local';

    /** @param Builder<Sponsor> $query */
    public function scopeActive(Builder $query): void
    {
        $today = StatsCalendar::today()->toDateString();
        $query->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today);
    }

    /** Une autre annonce occupe-t-elle déjà une partie de cette période ? */
    public static function overlaps(string $startsOn, string $endsOn, ?int $ignoreId = null): bool
    {
        return static::query()
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->exists();
    }

    /** Ajoute un affichage ou un clic au total du jour. */
    public function record(string $column): void
    {
        $key = ['sponsor_id' => $this->id, 'day' => StatsCalendar::today()->toDateString()];

        // Créer la ligne si besoin puis incrémenter : deux appels simultanés
        // ne perdent rien.
        DB::table('sponsor_stats')->insertOrIgnore([...$key, 'views' => 0, 'clicks' => 0]);
        DB::table('sponsor_stats')->where($key)->increment($column === 'clicks' ? 'clicks' : 'views');
    }

    /** Total d'affichages ou de clics, depuis une date ou depuis toujours. */
    public function total(string $column, ?string $since = null): int
    {
        return (int) DB::table('sponsor_stats')
            ->where('sponsor_id', $this->id)
            ->when($since, fn ($query) => $query->where('day', '>=', $since))
            ->sum($column === 'clicks' ? 'clicks' : 'views');
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
        ];
    }
}
