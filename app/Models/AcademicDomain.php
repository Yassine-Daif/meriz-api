<?php

namespace App\Models;

use App\Services\AcademicDomainSources;
use App\Services\AcademicEmailChecker;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/**
 * Un motif de domaine scolaire ajouté par l'administration.
 * Même syntaxe que config/academic.php : « edu.it », « ac-*.fr ».
 *
 * @property int $id
 * @property string $pattern
 * @property string|null $country
 * @property string|null $note
 * @property int|null $added_by
 */
class AcademicDomain extends Model
{
    protected $fillable = ['pattern', 'country', 'note', 'added_by'];

    /** Adresses de messagerie grand public : jamais un domaine scolaire. */
    public const WEBMAIL = [
        'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.fr', 'hotmail.com', 'hotmail.fr',
        'outlook.com', 'outlook.fr', 'live.com', 'live.fr', 'msn.com', 'icloud.com', 'me.com',
        'gmx.com', 'gmx.fr', 'gmx.de', 'orange.fr', 'wanadoo.fr', 'free.fr', 'sfr.fr',
        'laposte.net', 'proton.me', 'protonmail.com', 'aol.com', 'yandex.com', 'mail.com', 'email.com',
    ];

    /** Syntaxe d'un motif : morceaux de lettres, chiffres et tirets, ou *, séparés par des points. */
    public const PATTERN_REGEX = '/^[a-z0-9*](?:[a-z0-9*-]*[a-z0-9*])?(?:\.[a-z0-9*](?:[a-z0-9*-]*[a-z0-9*])?)+$/';

    protected static function booted(): void
    {
        $forget = function (): void {
            Cache::forget(AcademicDomainSources::CACHE_KEY);
            app()->forgetInstance(AcademicEmailChecker::class);
        };
        static::saved($forget);
        static::deleted($forget);
    }

    /** @return BelongsTo<User, $this> */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** Le motif mis en forme, ou un message d'erreur en français. */
    public static function problemWith(string $pattern): ?string
    {
        $pattern = strtolower(trim($pattern));

        if (preg_match(self::PATTERN_REGEX, $pattern) !== 1) {
            return 'Motif invalide. Exemples : « edu.it », « ac-*.fr ».';
        }

        if (str_starts_with($pattern, '*.') || substr_count($pattern, '*') > 1) {
            return 'Un seul joker, et pas en tête : « ac-*.fr », pas « *.fr ».';
        }

        $checker = new AcademicEmailChecker([$pattern]);
        foreach (self::WEBMAIL as $webmail) {
            if ($checker->isAcademic('x@'.$webmail)) {
                return 'Ce motif couvrirait une messagerie grand public ('.$webmail.').';
            }
        }

        return null;
    }
}
