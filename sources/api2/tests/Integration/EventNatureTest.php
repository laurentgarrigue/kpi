<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Nature des événements dans la page Événements (FEATURE_EVENT_NATURE.md NAT-01 à NAT-06).
 *
 * Jeu de données propre à la saison 2996, créé dans la transaction du test : groupes de section International et
 * nationale, catégories du classement des clubs (finales N1H, N1D, CFH), une compétition par cas.
 */
final class EventNatureTest extends ApiTestCase
{
    private const SEASON = '2996';
    private const INTERNATIONAL = 99961;
    private const FINALS = 99962;
    private const CUP_FINAL = 99963;
    private const NATIONAL_DAYS = 99964;
    private const REGIONAL = 99965;
    private const EMPTY = 99966;

    public function testNat01TheCatalogueIsServedInPriorityOrder(): void
    {
        $natures = $this->requestAs('TADMIN', 'GET', '/admin/events/natures?lang=en');

        self::assertSame(
            ['INTERNATIONAL_OFFICIAL', 'FRENCH_CHAMPIONSHIP', 'CUP_FINAL', 'FINAL_MULTI', 'FINAL_SINGLE', 'DAY_MULTI', 'DAY_SINGLE', 'INTERNATIONAL_OTHER', 'OTHER'],
            self::column($natures, 'code'),
        );
        self::assertSame('French Cup final', $natures[2]['label']);
        $this->requestAs('TDIV', 'GET', '/admin/events/natures', expectedStatus: 403);
    }

    public function testNat02To05TheProposalFollowsTheCompetitionsOfTheGamedays(): void
    {
        $this->seed();

        $expected = [
            self::INTERNATIONAL => 'INTERNATIONAL_OFFICIAL',
            self::FINALS => 'FRENCH_CHAMPIONSHIP',
            self::CUP_FINAL => 'CUP_FINAL',
            self::NATIONAL_DAYS => 'DAY_MULTI',
            self::REGIONAL => 'OTHER',
            self::EMPTY => null,
        ];
        foreach ($expected as $id => $nature) {
            $event = $this->requestAs('TADMIN', 'GET', '/admin/events/' . $id);
            self::assertSame(['nature' => null, 'proposedNature' => $nature, 'effectiveNature' => $nature], [
                'nature' => $event['nature'], 'proposedNature' => $event['proposedNature'], 'effectiveNature' => $event['effectiveNature'],
            ], (string) $id);
        }

        $list = $this->requestAs('TADMIN', 'GET', '/admin/events?search=Nature%20test&sortBy=Id&sortOrder=asc&limit=10');
        self::assertSame(array_values($expected), self::column($list['items'], 'proposedNature'));
    }

    public function testNat06AnAdminConfirmsChangesAndRemovesTheNature(): void
    {
        $db = $this->seed();
        $event = ['libelle' => 'Nature test jour', 'lieu' => 'Testville', 'dateDebut' => '2996-05-01', 'dateFin' => '2996-05-02'];

        $confirmed = $this->requestAs('TADMIN', 'PUT', '/admin/events/' . self::NATIONAL_DAYS, [...$event, 'nature' => 'FINAL_SINGLE']);
        self::assertSame(['FINAL_SINGLE', 'DAY_MULTI', 'FINAL_SINGLE'], [$confirmed['nature'], $confirmed['proposedNature'], $confirmed['effectiveNature']]);
        self::assertSame('FINAL_SINGLE', $db->fetchOne('SELECT nature FROM kp_evenement WHERE Id = ?', [self::NATIONAL_DAYS]));
        self::assertSame('FINAL_SINGLE', $db->fetchOne("SELECT Journal FROM kp_journal WHERE Actions = 'Nature Evenement' AND Evenements = ? ORDER BY Id DESC LIMIT 1", [self::NATIONAL_DAYS]));

        $unchanged = $this->requestAs('TADMIN', 'PUT', '/admin/events/' . self::NATIONAL_DAYS, $event);
        self::assertSame('FINAL_SINGLE', $unchanged['nature'], 'absent = unchanged');

        $removed = $this->requestAs('TADMIN', 'PUT', '/admin/events/' . self::NATIONAL_DAYS, [...$event, 'nature' => null]);
        self::assertSame([null, 'DAY_MULTI'], [$removed['nature'], $removed['effectiveNature']]);

        $this->requestAs('TADMIN', 'PUT', '/admin/events/' . self::NATIONAL_DAYS, [...$event, 'nature' => 'FINALE'], 400);
        $this->requestAs('TDIV', 'PUT', '/admin/events/' . self::NATIONAL_DAYS, [...$event, 'nature' => 'OTHER'], 403);
        self::assertNull($db->fetchOne('SELECT nature FROM kp_evenement WHERE Id = ?', [self::NATIONAL_DAYS]));
    }

    private function seed(): Connection
    {
        $db = $this->beginWrites();
        $db->executeStatement("INSERT INTO kp_groupe (section, ordre, Code_niveau, Groupe, Libelle) VALUES
            (1, 1, 'INT', 'TNATI', 'Nature test international'), (2, 1, 'NAT', 'TNATN', 'Nature test national')");
        $competitions = ['ECA' => 'TNATI', 'NPOH' => 'TNATN', 'NPOD' => 'TNATN', 'CFHF' => 'TNATN', 'N2H' => 'TNATN', 'N3H' => 'TNATN', 'REGX' => 'TNATN'];
        foreach ($competitions as $code => $group) {
            $db->executeStatement(
                "INSERT INTO kp_competition (Code, Code_saison, Libelle, Soustitre, Soustitre2, BandeauLink, LogoLink, SponsorLink,
                    Bandeau_actif, Logo_actif, Sponsor_actif, Code_ref, Code_typeclt, Verrou, Statut, Publication)
                 VALUES (?, ?, ?, NULL, NULL, '', '', '', 'N', 'N', '', ?, 'CHPT', 'N', 'ENC', 'N')",
                [$code, self::SEASON, 'Nature test ' . $code, $group],
            );
        }
        foreach ([['N1H', 'NPOH'], ['N1D', 'NPOD'], ['CFH', 'CFHF']] as [$category, $final]) {
            $db->insert('kp_club_ranking_category', ['season' => self::SEASON, 'code' => $category, 'label' => $category, 'entry_codes' => '', 'final_code' => $final]);
        }

        $gamedays = [
            self::INTERNATIONAL => ['ECA', 'NPOH'],
            self::FINALS => ['NPOH', 'NPOD'],
            self::CUP_FINAL => ['CFHF'],
            self::NATIONAL_DAYS => ['N2H', 'N3H'],
            self::REGIONAL => ['REGX'],
            self::EMPTY => [],
        ];
        $gamedayId = 999610;
        foreach ($gamedays as $eventId => $codes) {
            $db->executeStatement(
                "INSERT INTO kp_evenement (Id, Libelle, Lieu, Date_debut, Date_fin, Publication, logo, app) VALUES (?, ?, 'Testville', '2996-05-01', '2996-05-02', 'N', NULL, 'N')",
                [$eventId, 'Nature test ' . $eventId],
            );
            foreach ($codes as $code) {
                ++$gamedayId;
                $db->executeStatement(
                    "INSERT INTO kp_journee (Id, Code_competition, Code_saison, Date_debut, Date_fin, Nom, Libelle, Lieu, Etat, Type, Publication)
                     VALUES (?, ?, ?, '2996-05-01', '2996-05-02', 'Nature test', 'NT', 'Testville', 'O', 'C', 'N')",
                    [$gamedayId, $code, self::SEASON],
                );
                $db->insert('kp_evenement_journee', ['Id_evenement' => $eventId, 'Id_journee' => $gamedayId]);
            }
        }

        return $db;
    }
}
