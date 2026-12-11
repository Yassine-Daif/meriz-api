<?php

namespace App\Console\Commands;

use App\Models\AcademicDomain;
use FilesystemIterator;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Régénère resources/academic/imported.php à partir de deux listes libres
 * (licence MIT, voir resources/academic/LICENCES.md) :
 *
 * - JetBrains swot : https://github.com/JetBrains/swot, dossier lib/domains,
 *   un fichier par établissement (lib/domains/fr/univ-lille.txt donne
 *   univ-lille.fr), tlds.txt (zones réservées à l'enseignement),
 *   stoplist.txt et abused.txt (domaines à exclure) ;
 * - Hipo university-domains-list : world_universities_and_domains.json.
 *
 * Se lance sur un poste de développement, avec les listes téléchargées.
 * Le serveur ne télécharge rien : il lit le fichier généré, commité.
 */
class ImportAcademicDomains extends Command
{
    protected $signature = 'academic:import
        {swot : dossier lib/domains de JetBrains swot}
        {hipo : fichier world_universities_and_domains.json de Hipo}
        {--source= : texte de provenance écrit en tête du fichier (versions des listes)}';

    protected $description = 'Régénère la liste importée des domaines scolaires (swot et Hipo)';

    private const DOMAIN = '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/';

    public function handle(): int
    {
        $swot = rtrim((string) $this->argument('swot'), '/\\');
        $hipo = (string) $this->argument('hipo');

        if (! is_dir($swot) || ! is_file($swot.'/tlds.txt') || ! is_file($hipo)) {
            $this->error('Listes introuvables : donner le dossier lib/domains de swot et le JSON de Hipo.');

            return self::FAILURE;
        }

        $domains = [];
        // Itérateur natif : 30 000 fichiers, sans les garder en mémoire.
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($swot, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($swot) + 1));
            if ($file->getExtension() !== 'txt' || in_array($relative, ['tlds.txt', 'stoplist.txt', 'abused.txt'], true)) {
                continue;
            }
            $parts = explode('/', substr($relative, 0, -4));
            $domains[] = implode('.', array_reverse($parts));
        }
        $domains = [...$domains, ...$this->lines($swot.'/tlds.txt')];

        /** @var list<array{domains?: list<string>}> $universities */
        $universities = json_decode((string) file_get_contents($hipo), true, flags: JSON_THROW_ON_ERROR);
        foreach ($universities as $university) {
            foreach ($university['domains'] ?? [] as $domain) {
                $domains[] = $domain;
            }
        }

        $excluded = [...$this->lines($swot.'/stoplist.txt'), ...$this->lines($swot.'/abused.txt'), ...AcademicDomain::WEBMAIL];

        $clean = fn (array $list) => collect($list)
            ->map(fn ($domain) => strtolower(trim((string) $domain)))
            ->filter(fn ($domain) => preg_match(self::DOMAIN, $domain) === 1)
            ->unique()->sort()->values()->all();

        $excluded = $clean($excluded);
        $domains = array_values(array_diff($clean($domains), $excluded));

        $source = (string) ($this->option('source') ?: 'JetBrains swot et Hipo university-domains-list');
        $php = "<?php\n\n"
            .'// Généré par php artisan academic:import le '.now()->format('d/m/Y').". Ne pas modifier à la main.\n"
            .'// Sources (licence MIT, voir LICENCES.md) : '.str_replace(["\n", '?>'], ' ', $source).".\n\n"
            ."return [\n"
            ."    'domains' => [\n".$this->quoted($domains)."    ],\n"
            ."    'excluded' => [\n".$this->quoted($excluded)."    ],\n"
            ."];\n";

        file_put_contents(resource_path('academic/imported.php'), $php);
        $this->info(count($domains).' domaines, '.count($excluded).' exclus.');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function lines(string $file): array
    {
        return is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
    }

    /**
     * @param  list<string>  $list
     */
    private function quoted(array $list): string
    {
        return implode('', array_map(fn ($domain) => "        '".$domain."',\n", $list));
    }
}
