<?php

namespace Tests\Unit;

use App\Services\AcademicEmailChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AcademicEmailCheckerTest extends TestCase
{
    private function checker(array $extra = []): AcademicEmailChecker
    {
        $config = require __DIR__.'/../../config/academic.php';

        return new AcademicEmailChecker([...$config['domains'], ...$extra]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function academicEmails(): array
    {
        return [
            'université française' => ['x@univ-lyon1.fr'],
            'sous-domaine étudiant' => ['x@etu.univ-lyon1.fr'],
            'majuscules' => ['X@UNIV-LYON1.FR'],
            'académie' => ['x@ac-versailles.fr'],
            'américain .edu' => ['x@mit.edu'],
            'britannique .ac.uk' => ['x@ox.ac.uk'],
            'australien .edu.au' => ['x@student.unimelb.edu.au'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonAcademicEmails(): array
    {
        return [
            'gmail' => ['x@gmail.com'],
            'edu en tête de domaine' => ['x@edu.fake.com'],
            'domaine scolaire en préfixe' => ['x@univ-lyon1.fr.evil.com'],
            'joker qui traverse un point' => ['x@univ-evil.com.fr'],
            'suffixe collé' => ['x@notedu'],
            'suffixe collé bis' => ['x@fakeunivac.uk'],
            'sans arobase' => ['univ-lyon1.fr'],
            'domaine vide' => ['x@'],
        ];
    }

    #[DataProvider('academicEmails')]
    public function test_recognizes_academic_emails(string $email): void
    {
        $this->assertTrue($this->checker()->isAcademic($email));
    }

    #[DataProvider('nonAcademicEmails')]
    public function test_rejects_non_academic_emails(string $email): void
    {
        $this->assertFalse($this->checker()->isAcademic($email));
    }

    public function test_imported_domains_cover_their_subdomains(): void
    {
        $checker = new AcademicEmailChecker([], ['univ-exemple.fr' => true], []);

        $this->assertTrue($checker->isAcademic('x@univ-exemple.fr'));
        $this->assertTrue($checker->isAcademic('x@etu.univ-exemple.fr'));
        $this->assertFalse($checker->isAcademic('x@univ-exemple.fr.evil.com'));
        $this->assertFalse($checker->isAcademic('x@notuniv-exemple.fr'));
        $this->assertSame('liste importée : univ-exemple.fr', $checker->explain('x@etu.univ-exemple.fr'));
    }

    public function test_an_excluded_suffix_beats_an_imported_domain(): void
    {
        $checker = new AcademicEmailChecker([], ['ecole.fr' => true], ['alumni.ecole.fr' => true]);

        $this->assertTrue($checker->isAcademic('x@ecole.fr'));
        $this->assertFalse($checker->isAcademic('x@alumni.ecole.fr'));
        $this->assertFalse($checker->isAcademic('x@a.alumni.ecole.fr'));
    }

    public function test_a_handwritten_pattern_beats_the_exclusions(): void
    {
        // Ajouté à la main, donc décidé : l'exclusion importée ne l'annule pas.
        $checker = new AcademicEmailChecker(['alumni.ecole.fr'], ['ecole.fr' => true], ['alumni.ecole.fr' => true]);

        $this->assertSame('motif alumni.ecole.fr', $checker->explain('x@alumni.ecole.fr'));
    }

    public function test_the_shipped_lists_cover_the_domains_seen_in_production(): void
    {
        $imported = require __DIR__.'/../../resources/academic/imported.php';
        $manual = array_values(array_filter(array_map(
            fn (string $line) => strtolower(trim(explode('#', $line, 2)[0])),
            file(__DIR__.'/../../resources/academic/domains.txt', FILE_IGNORE_NEW_LINES) ?: [],
        )));
        $config = require __DIR__.'/../../config/academic.php';
        $checker = new AcademicEmailChecker(
            [...$config['domains'], ...$manual],
            array_fill_keys($imported['domains'], true),
            array_fill_keys($imported['excluded'], true),
        );

        foreach (['x@lycee.edu.it', 'x@scuola.istruzione.it', 'x@edu.esiee.fr', 'x@uit.ac.ma', 'x@etudiant.univ-reims.fr', 'x@ecole.zone.sch.uk'] as $email) {
            $this->assertTrue($checker->isAcademic($email), $email);
        }
        foreach (['x@gmail.com', 'x@icloud.com', 'x@gmx.com', 'x@istruzione.it', 'x@edu.fake.com'] as $email) {
            $this->assertFalse($checker->isAcademic($email), $email);
        }
    }

    public function test_a_lookup_stays_fast_on_the_full_list(): void
    {
        $imported = require __DIR__.'/../../resources/academic/imported.php';
        $checker = new AcademicEmailChecker(['edu', 'ac-*.fr'], array_fill_keys($imported['domains'], true), array_fill_keys($imported['excluded'], true));

        $start = hrtime(true);
        for ($i = 0; $i < 1000; $i++) {
            $checker->isAcademic('prenom.nom@etu.univ-lille.fr');
        }
        $perLookupMs = (hrtime(true) - $start) / 1e6 / 1000;

        $this->assertLessThan(1.0, $perLookupMs);
    }

    public function test_extra_domains_from_config_are_recognized(): void
    {
        $this->assertFalse($this->checker()->isAcademic('x@mon-lycee.org'));
        $this->assertTrue($this->checker(['mon-lycee.org'])->isAcademic('x@mon-lycee.org'));
    }
}
