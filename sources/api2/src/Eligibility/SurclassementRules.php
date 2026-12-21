<?php

namespace App\Eligibility;

/**
 * Catalogue des surclassements : dans quels cas un joueur a besoin d'une demande validée pour jouer dans une compétition
 * nationale (ADR 0004, FEATURE_SURCLASSEMENTS_CNA.md § 2), versionné par saison.
 *
 * - jusqu'à la saison 2026 : règle historique (compétitions listées, sauf catégories d'âge exemptées), surclassement
 *   déclaré dans PCE ;
 * - dès la saison 2027 : demande à la CNA kayak-polo, selon l'âge et la compétition (tableau du règlement).
 *
 * Changer la règle, c'est ajouter une version qui commence à une saison, jamais modifier une version déjà appliquée
 * (les saisons passées gardent leur résultat).
 *
 * Tests : tests/Unit/Eligibility/SurclassementRulesTest.php.
 */
final class SurclassementRules
{
    /** Première saison de la règle « demande à la CNA ». */
    public const RULE_FROM_SEASON = '2027';

    /** Origine d'une ligne de kp_surclassement : import PCE (lecture seule) ou saisie dans KPI. */
    public const SOURCE_PCE = 'PCE';
    public const SOURCE_KPI = 'KPI';

    /** État d'une demande (kp_surclassement.Statut) : seul « validé » compte pour l'éligibilité dès 2027. */
    public const STATUS_REQUESTED = 'DEM';
    public const STATUS_VALIDATED = 'VAL';
    public const STATUS_REFUSED = 'REF';
    public const STATUSES = [self::STATUS_REQUESTED, self::STATUS_VALIDATED, self::STATUS_REFUSED];

    /** Compétitions qui exigeaient un surclassement jusqu'à la saison 2026 (hors catégories exemptes). */
    public const COMPETITIONS_UNTIL_2026 = [
        'N1D', 'N1F', 'N1H', 'N2', 'N2H', 'N3H', 'N3', 'N4H', 'N4', 'NQH', 'CFF', 'CFH', 'CFD',
    ];

    /**
     * Catégories d'âge qui n'avaient jamais besoin de surclassement jusqu'à la saison 2026. Les jeunes (sous JUN) et
     * les vétérans de V5 et plus en avaient besoin.
     */
    public const EXEMPT_CATEGORIES_UNTIL_2026 = ['JUN', 'SEN', 'V1', 'V2', 'V3', 'V4'];

    /**
     * Âges qui nécessitent une demande à la CNA, par code de compétition, dès la saison 2027. Une compétition absente
     * (N15, CF15, U13 Région…) n'exige jamais de demande. Un âge hors liste (17 ans et plus en seniors) n'en exige pas.
     */
    public const REQUEST_AGES_FROM_2027 = [
        'N18' => [14, 15],
        'CFD' => [15, 16],
        'N21H' => [16],
        'N21D' => [16],
        'N1H' => [16],
        'N1D' => [16],
        'N2' => [16],
        'N2D' => [16],
        'N3' => [16],
        'CFM' => [16],
    ];

    /**
     * Une demande validée est-elle nécessaire pour ce joueur dans cette compétition ?
     *
     * @param ?int    $age   âge atteint dans la saison (règle 2027), null quand la date de naissance est inconnue
     * @param ?string $categ catégorie d'âge de la saison (règle jusqu'en 2026), null quand inconnue
     *
     * Date de naissance inconnue dans une compétition concernée : la demande reste exigée (l'âge ne peut pas être vérifié).
     */
    public static function requiresRequest(string $season, string $competitionCode, ?int $age, ?string $categ): bool
    {
        if ((int) $season >= (int) self::RULE_FROM_SEASON) {
            if (!isset(self::REQUEST_AGES_FROM_2027[$competitionCode])) {
                return false;
            }

            return $age === null || in_array($age, self::REQUEST_AGES_FROM_2027[$competitionCode], true);
        }

        if (in_array($categ, self::EXEMPT_CATEGORIES_UNTIL_2026, true)) {
            return false;
        }

        return in_array($competitionCode, self::COMPETITIONS_UNTIL_2026, true);
    }
}
