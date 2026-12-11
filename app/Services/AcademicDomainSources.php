<?php

namespace App\Services;

use App\Models\AcademicDomain;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * Rassemble les quatre sources des domaines scolaires et construit le
 * vérificateur :
 *
 * 1. config/academic.php et ACADEMIC_EXTRA_DOMAINS, comme avant ;
 * 2. resources/academic/domains.txt, la liste écrite à la main, sourcée ;
 * 3. la table academic_domains, éditée depuis l'administration ;
 * 4. resources/academic/imported.php, les listes libres importées par
 *    php artisan academic:import.
 *
 * Les motifs de la table sont gardés en cache, vidé à chaque changement
 * (AcademicDomain::booted).
 */
class AcademicDomainSources
{
    public const CACHE_KEY = 'academic.domains.table';

    /**
     * @param  list<string>  $configPatterns
     */
    public function __construct(
        private readonly array $configPatterns,
        private readonly string $manualFile,
        private readonly string $importedFile,
    ) {}

    public function checker(): AcademicEmailChecker
    {
        $imported = $this->imported();

        return new AcademicEmailChecker(
            array_values(array_unique([...$this->configPatterns, ...$this->manualPatterns(), ...$this->tablePatterns()])),
            array_fill_keys($imported['domains'], true),
            array_fill_keys($imported['excluded'], true),
        );
    }

    /**
     * @return list<string>
     */
    public function manualPatterns(): array
    {
        if (! is_file($this->manualFile)) {
            return [];
        }

        $patterns = [];
        foreach (file($this->manualFile, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $pattern = strtolower(trim(explode('#', $line, 2)[0]));
            if ($pattern !== '') {
                $patterns[] = $pattern;
            }
        }

        return $patterns;
    }

    /**
     * @return list<string>
     */
    public function tablePatterns(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => AcademicDomain::query()->orderBy('pattern')->pluck('pattern')->all());
        } catch (QueryException) {
            // Table absente : migrations pas encore passées.
            return [];
        }
    }

    /**
     * @return array{domains: list<string>, excluded: list<string>}
     */
    private function imported(): array
    {
        if (! is_file($this->importedFile)) {
            return ['domains' => [], 'excluded' => []];
        }

        /** @var array{domains: list<string>, excluded: list<string>} $data */
        $data = require $this->importedFile;

        return $data;
    }
}
