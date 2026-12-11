<?php

namespace App\Services;

/**
 * Dit si un email appartient à un domaine scolaire ou universitaire.
 *
 * Deux sortes de règles, lues par AcademicDomainSources :
 *
 * - les motifs écrits à la main (config, .env, resources/academic/domains.txt,
 *   table academic_domains) : un motif couvre le domaine et ses
 *   sous-domaines, et * vaut un seul morceau de domaine, sans point. Un
 *   motif reconnu l'emporte toujours ;
 * - les listes importées (universités du monde, écoles) : un domaine exact
 *   couvre lui aussi ses sous-domaines, sauf si l'un des suffixes est dans
 *   la liste d'exclusion importée avec elles (webmails, domaines détournés).
 *
 * Les listes importées sont des tables de hachage : la recherche coûte un
 * accès par morceau du domaine, quelle que soit leur taille.
 */
class AcademicEmailChecker
{
    /** @var list<string>|null */
    private ?array $regexes = null;

    /**
     * @param  list<string>  $patterns  motifs écrits à la main
     * @param  array<string, true>  $domains  domaines importés, en clés
     * @param  array<string, true>  $excluded  domaines exclus des listes importées, en clés
     */
    public function __construct(
        private readonly array $patterns,
        private readonly array $domains = [],
        private readonly array $excluded = [],
    ) {}

    public function isAcademic(string $email): bool
    {
        return $this->explain($email) !== null;
    }

    /**
     * La règle qui reconnaît l'adresse, pour l'admin : « motif univ-*.fr »,
     * « liste importée : univ-lille.fr ». Null si l'adresse n'est pas reconnue.
     */
    public function explain(string $email): ?string
    {
        $domain = self::domainOf($email);

        if ($domain === null) {
            return null;
        }

        foreach ($this->compiled() as $pattern => $regex) {
            if (preg_match($regex, $domain) === 1) {
                return 'motif '.$pattern;
            }
        }

        $labels = explode('.', $domain);
        $suffixes = [];
        for ($i = 0; $i < count($labels); $i++) {
            $suffixes[] = implode('.', array_slice($labels, $i));
        }

        foreach ($suffixes as $suffix) {
            if (isset($this->excluded[$suffix])) {
                return null;
            }
        }

        foreach ($suffixes as $suffix) {
            if (isset($this->domains[$suffix])) {
                return 'liste importée : '.$suffix;
            }
        }

        return null;
    }

    /** Le domaine d'une adresse, en minuscules, ou null s'il manque. */
    public static function domainOf(string $email): ?string
    {
        $at = strrpos($email, '@');

        if ($at === false) {
            return null;
        }

        $domain = strtolower(trim(substr($email, $at + 1)));

        return $domain === '' ? null : $domain;
    }

    /**
     * @return array<string, string> motif => expression régulière
     */
    private function compiled(): array
    {
        if ($this->regexes === null) {
            $this->regexes = [];
            foreach ($this->patterns as $pattern) {
                $quoted = preg_quote(strtolower(trim($pattern)), '/');
                $body = str_replace('\*', '[a-z0-9-]+', $quoted);
                $this->regexes[$pattern] = '/^(?:[a-z0-9-]+\.)*'.$body.'$/D';
            }
        }

        return $this->regexes;
    }
}
