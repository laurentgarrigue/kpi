<?php

namespace App\Tests\Unit\Eligibility;

use App\AgeCategory\AgeCategoryRule;
use App\Eligibility\PlayerEligibilityChecker;
use App\Eligibility\PlayerEligibilityRules as Rules;
use App\Entente\EntenteRepository;
use App\Entente\SelectionClubs;
use App\Entente\TeamClubs;
use App\Tests\Support\FfckAgeCategoryTable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

/**
 * Règles « joueur en règle » (PlayerEligibilityRules) appliquées par PlayerEligibilityChecker.
 *
 * On teste les deux fonctions pures : evaluate() (quels critères échouent) et
 * decide() (bloquer / forcer / alerter). Le SQL (checkPlayer, enforceOnCopiedRoster)
 * n'est pas couvert ici.
 */
final class PlayerEligibilityCheckerTest extends TestCase
{
    private PlayerEligibilityChecker $checker;

    protected function setUp(): void
    {
        $connection = $this->createStub(Connection::class);
        $this->checker = new PlayerEligibilityChecker(
            $connection,
            new AgeCategoryRule(new FfckAgeCategoryTable()),
            new TeamClubs(new EntenteRepository($connection), new SelectionClubs($connection)),
        );
    }

    private const COMPLIANT = [
        'Origine' => '2026',
        'Type_licence' => 'Carte 1 an Compétition',
        'Etat_certificat_CK' => 'OUI',
        'Pagaie_ECA' => 'PAGV',
        'date_surclassement' => null,
    ];

    public function testLevelDetection(): void
    {
        self::assertSame(Rules::LEVEL_NATIONAL, Rules::levelFor('N1H', 'NAT'));
        self::assertSame(Rules::LEVEL_NATIONAL, Rules::levelFor('CFH', 'NAT'));
        self::assertSame(Rules::LEVEL_REGIONAL, Rules::levelFor('REG-BRE', 'REG'));
        self::assertNull(Rules::levelFor('T-ACI', 'INT'));
        self::assertNull(Rules::levelFor('ECA', null));
    }

    public function testCompliantPlayerPassesBothLevels(): void
    {
        self::assertSame([], $this->checker->evaluate(self::COMPLIANT, Rules::LEVEL_NATIONAL, '2026', 'N1H', 'SEN'));
        self::assertSame([], $this->checker->evaluate(self::COMPLIANT, Rules::LEVEL_REGIONAL, '2026', 'REG-BRE', 'SEN'));
    }

    public function testNationalCriteria(): void
    {
        $row = ['Origine' => '2025', 'Type_licence' => 'Carte 1 an Loisir', 'Etat_certificat_CK' => 'NON', 'Pagaie_ECA' => 'PAGJ'];
        self::assertSame(
            [Rules::ERROR_LICENCE_SEASON, Rules::ERROR_LICENCE_TYPE, Rules::ERROR_CERTIFICATE, Rules::ERROR_PAGAIE, Rules::ERROR_SURCLASSEMENT],
            $this->checker->evaluate($row, Rules::LEVEL_NATIONAL, '2026', 'N1H', 'CAD')
        );
        // Licence compétition exigée en national aussi
        self::assertSame([Rules::ERROR_LICENCE_TYPE], $this->checker->evaluate(['Type_licence' => null] + self::COMPLIANT, Rules::LEVEL_NATIONAL, '2026', 'N1H', 'SEN'));
    }

    /** PAGE_ENTENTES.md § 3: club of the team or of its entente, national only, from 2027. */
    public function testThePlayerBelongsToAClubOfTheTeam(): void
    {
        $evaluate = fn (?string $club, string $level = Rules::LEVEL_NATIONAL, string $season = '2027', ?array $teamClubs = ['5006', '3512']): array => $this->checker->evaluate(
            ['Origine' => $season, 'Numero_club' => $club] + self::COMPLIANT, $level, $season, 'NPO', 'SEN', $teamClubs,
        );

        self::assertSame([], $evaluate('5006'));
        self::assertSame([], $evaluate('3512'), 'partner club of the entente');
        self::assertSame([Rules::ERROR_OTHER_CLUB], $evaluate('1412'));
        self::assertSame([Rules::ERROR_OTHER_CLUB], $evaluate(null));
        self::assertSame([], $evaluate('1412', season: '2026'));
        self::assertSame([], $evaluate('1412', level: Rules::LEVEL_REGIONAL));
        self::assertSame([], $evaluate('1412', teamClubs: null), 'selection');
    }

    public function testAnotherClubOnlyMattersForAPlayingStatus(): void
    {
        $add = PlayerEligibilityChecker::OPERATION_ADD;
        $decide = fn (array $errors, string $status): bool => $this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $add, $status, false, 7, '2027')['allowed'];

        self::assertFalse($decide([Rules::ERROR_OTHER_CLUB], '-'));
        self::assertFalse($decide([Rules::ERROR_OTHER_CLUB], 'C'));
        self::assertTrue($decide([Rules::ERROR_OTHER_CLUB], 'E'));
        self::assertTrue($decide([Rules::ERROR_OTHER_CLUB], 'A'));
        self::assertFalse($decide([Rules::ERROR_OTHER_CLUB, Rules::ERROR_CERTIFICATE], 'E'), 'the other criteria still apply');
    }

    public function testSurclassement(): void
    {
        $withDate = ['date_surclassement' => '2026-01-10'] + self::COMPLIANT;
        self::assertSame([], $this->checker->evaluate($withDate, Rules::LEVEL_NATIONAL, '2026', 'N1H', 'CAD'));
        // Compétition non listée ou catégorie exemptée
        self::assertSame([], $this->checker->evaluate(self::COMPLIANT, Rules::LEVEL_NATIONAL, '2026', 'NPO', 'CAD'));
        self::assertSame([], $this->checker->evaluate(self::COMPLIANT, Rules::LEVEL_NATIONAL, '2026', 'N1H', 'JUN'));
        // Vétérans à partir de V5 : surclassement obligatoire
        self::assertSame([Rules::ERROR_SURCLASSEMENT], $this->checker->evaluate(self::COMPLIANT, Rules::LEVEL_NATIONAL, '2026', 'N1H', 'V5'));
    }

    public function testRegionalCriteria(): void
    {
        // Pagaie jaune suffit en régional, pas en national
        $yellow = ['Pagaie_ECA' => 'PAGJ'] + self::COMPLIANT;
        self::assertSame([], $this->checker->evaluate($yellow, Rules::LEVEL_REGIONAL, '2026', 'REG-BRE', 'CAD'));
        self::assertSame([Rules::ERROR_PAGAIE], $this->checker->evaluate($yellow, Rules::LEVEL_NATIONAL, '2026', 'NPO', 'SEN'));

        $row = ['Origine' => '2026', 'Type_licence' => 'Carte 1 an Loisir', 'Etat_certificat_CK' => 'NON', 'Pagaie_ECA' => 'PAGB'];
        self::assertSame(
            [Rules::ERROR_LICENCE_TYPE, Rules::ERROR_CERTIFICATE, Rules::ERROR_PAGAIE],
            $this->checker->evaluate($row, Rules::LEVEL_REGIONAL, '2026', 'REG-BRE', 'CAD')
        );
    }

    public function testUnknownOrMissingLicenceFailsEverything(): void
    {
        self::assertSame(
            [Rules::ERROR_LICENCE_SEASON, Rules::ERROR_LICENCE_TYPE, Rules::ERROR_CERTIFICATE, Rules::ERROR_PAGAIE],
            $this->checker->evaluate([], Rules::LEVEL_REGIONAL, '2026', 'REG-BRE', '')
        );
        self::assertContains(Rules::ERROR_PAGAIE, $this->checker->evaluate(['Pagaie_ECA' => 'PAGI'] + self::COMPLIANT, Rules::LEVEL_REGIONAL, '2026', 'REG-BRE', 'SEN'));
    }

    public function testDecideCompliantAlwaysAllowed(): void
    {
        $d = $this->checker->decide(Rules::LEVEL_NATIONAL, [], PlayerEligibilityChecker::OPERATION_ADD, '-', false, 7);
        self::assertTrue($d['allowed']);
    }

    public function testDecideNationalAdd(): void
    {
        $errors = [Rules::ERROR_CERTIFICATE];
        $add = PlayerEligibilityChecker::OPERATION_ADD;

        // Refusé sans forçage, quel que soit le statut
        self::assertFalse($this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $add, 'A', false, 1)['allowed']);
        // Forçage profil <= 2 uniquement vers E / A
        self::assertTrue($this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $add, 'A', true, 2)['allowed']);
        self::assertTrue($this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $add, 'E', true, 1)['allowed']);
        self::assertFalse($this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $add, '-', true, 1)['allowed']);
        // Profil 3 : jamais, et canForce = false
        $d = $this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $add, 'A', true, 3);
        self::assertFalse($d['allowed']);
        self::assertFalse($d['canForce']);
    }

    public function testDecideNationalStatusChange(): void
    {
        $errors = [Rules::ERROR_PAGAIE];
        $status = PlayerEligibilityChecker::OPERATION_STATUS_CHANGE;

        // Statuts non joueurs toujours autorisés
        foreach (['E', 'A', 'X'] as $s) {
            self::assertTrue($this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $status, $s, false, 7)['allowed'], $s);
        }
        // Joueur / capitaine : bloqué, forçable par profil <= 2
        foreach (['-', 'C'] as $s) {
            self::assertFalse($this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $status, $s, false, 1)['allowed'], $s);
            self::assertFalse($this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $status, $s, true, 3)['allowed'], $s);
            $d = $this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $status, $s, true, 2);
            self::assertTrue($d['allowed'], $s);
        }
    }

    public function testDecideRegionalOnlyWarns(): void
    {
        $errors = [Rules::ERROR_CERTIFICATE];

        $d = $this->checker->decide(Rules::LEVEL_REGIONAL, $errors, PlayerEligibilityChecker::OPERATION_ADD, 'E', false, 7);
        self::assertTrue($d['allowed']);
        self::assertSame($errors, $d['warnings']);

        $d = $this->checker->decide(Rules::LEVEL_REGIONAL, $errors, PlayerEligibilityChecker::OPERATION_STATUS_CHANGE, 'C', false, 7);
        self::assertTrue($d['allowed']);
        self::assertSame($errors, $d['warnings']);

        // Passage vers un statut non joueur : rien à signaler
        $d = $this->checker->decide(Rules::LEVEL_REGIONAL, $errors, PlayerEligibilityChecker::OPERATION_STATUS_CHANGE, 'X', false, 7);
        self::assertSame([], $d['warnings']);
    }

    /** CATEGORIE_AGE.md story 20: warning only, in a competition with age bounds (Age_min or Age_max set, non-zero). */
    public function testUnknownBirthDateInACompetitionWithAgeBoundsGivesTheUnverifiableCategoryWarning(): void
    {
        foreach ([null, '', '1901-01-01', '0000-00-00'] as $unknown) {
            self::assertSame([Rules::WARNING_BIRTH_DATE_UNKNOWN], $this->checker->ageWarnings($unknown, 18, null), (string) $unknown);
        }
        self::assertSame([Rules::WARNING_BIRTH_DATE_UNKNOWN], $this->checker->ageWarnings(null, null, 35));
    }

    public function testNoUnknownBirthDateWarningWithAKnownDateOrWithoutAgeBounds(): void
    {
        self::assertSame([], $this->checker->ageWarnings('2980-03-01', 18, 35));
        self::assertSame([], $this->checker->ageWarnings(null, null, null));
        self::assertSame([], $this->checker->ageWarnings(null, 0, 0));
    }

    public function testNationalPagaieIsOnlyAdvisoryFrom2027(): void
    {
        $add = PlayerEligibilityChecker::OPERATION_ADD;
        $errors = [Rules::ERROR_PAGAIE];

        // 2026 : toujours bloquant
        self::assertFalse($this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $add, '-', false, 1, '2026')['allowed']);
        // 2027 : signalée mais acceptée, sans forçage
        $d = $this->checker->decide(Rules::LEVEL_NATIONAL, $errors, $add, '-', false, 7, '2027');
        self::assertTrue($d['allowed']);
        self::assertSame($errors, $d['warnings']);
        // les autres critères restent bloquants
        self::assertFalse($this->checker->decide(Rules::LEVEL_NATIONAL, [Rules::ERROR_PAGAIE, Rules::ERROR_CERTIFICATE], $add, '-', false, 7, '2027')['allowed']);
        // la pagaie est toujours détectée
        self::assertSame([Rules::ERROR_PAGAIE], $this->checker->evaluate(['Pagaie_ECA' => 'PAGJ', 'Origine' => '2027'] + self::COMPLIANT, Rules::LEVEL_NATIONAL, '2027', 'NPO', 'SEN'));
        self::assertSame([Rules::ERROR_PAGAIE], $this->checker->describe(Rules::LEVEL_NATIONAL, '2027')['advisoryErrors']);
        self::assertSame([], $this->checker->describe(Rules::LEVEL_NATIONAL, '2026')['advisoryErrors']);
    }

    /** Joueur en règle sur tous les autres critères, saison 2027. */
    private const COMPLIANT_2027 = ['Origine' => '2027'] + self::COMPLIANT;

    /** Surclassement 2027 (FEATURE_SURCLASSEMENTS_CNA.md story 10) : seule une demande validée suffit. */
    public function testSurclassement2027RequiresAValidatedRequest(): void
    {
        $born2011 = ['Naissance' => '2011-05-01'] + self::COMPLIANT_2027; // 16 ans en 2027
        $surcl = Rules::ERROR_SURCLASSEMENT;

        self::assertSame([$surcl], $this->checker->evaluate($born2011, Rules::LEVEL_NATIONAL, '2027', 'N1H', 'CAD'));
        self::assertSame([$surcl], $this->checker->evaluate(['statut_surclassement' => 'DEM'] + $born2011, Rules::LEVEL_NATIONAL, '2027', 'N1H', 'CAD'));
        self::assertSame([$surcl], $this->checker->evaluate(['statut_surclassement' => 'REF'] + $born2011, Rules::LEVEL_NATIONAL, '2027', 'N1H', 'CAD'));
        self::assertSame([], $this->checker->evaluate(['statut_surclassement' => 'VAL'] + $born2011, Rules::LEVEL_NATIONAL, '2027', 'N1H', 'CAD'));
    }

    public function testSurclassement2027DependsOnTheAgeNotTheCategory(): void
    {
        $surcl = Rules::ERROR_SURCLASSEMENT;
        // 17 ans en N1H : aucune demande
        self::assertSame([], $this->checker->evaluate(['Naissance' => '2010-01-01'] + self::COMPLIANT_2027, Rules::LEVEL_NATIONAL, '2027', 'N1H', 'CAD'));
        // 62 ans (V5 et plus) : plus de demande dès 2027
        self::assertSame([], $this->checker->evaluate(['Naissance' => '1965-01-01'] + self::COMPLIANT_2027, Rules::LEVEL_NATIONAL, '2027', 'N1H', 'V6'));
        // 15 ans en N18 : demande nécessaire
        self::assertSame([$surcl], $this->checker->evaluate(['Naissance' => '2012-03-01'] + self::COMPLIANT_2027, Rules::LEVEL_NATIONAL, '2027', 'N18', 'MIN'));
    }

    public function testSurclassement2027UnknownBirthDateStaysBlockingInACoveredCompetition(): void
    {
        self::assertSame([Rules::ERROR_SURCLASSEMENT], $this->checker->evaluate(['Naissance' => null] + self::COMPLIANT_2027, Rules::LEVEL_NATIONAL, '2027', 'N1H', null));
        self::assertSame([], $this->checker->evaluate(['Naissance' => null] + self::COMPLIANT_2027, Rules::LEVEL_NATIONAL, '2027', 'N15', null));
    }

    public function testSurclassementUntil2026IsUnchangedAndIgnoresTheState(): void
    {
        $young = ['Naissance' => '2010-01-01', 'statut_surclassement' => 'REF'] + self::COMPLIANT;
        // règle historique : une date de surclassement suffit, l'état n'existe pas encore
        self::assertSame([Rules::ERROR_SURCLASSEMENT], $this->checker->evaluate($young, Rules::LEVEL_NATIONAL, '2026', 'N1H', 'CAD'));
        self::assertSame([], $this->checker->evaluate(['date_surclassement' => '2026-01-10'] + $young, Rules::LEVEL_NATIONAL, '2026', 'N1H', 'CAD'));
    }
}
