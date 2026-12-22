<?php

namespace App\Service;

use Doctrine\DBAL\Connection;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class PceImportService
{
    private const BATCH_SIZE_LICENCIES = 300;
    private const BATCH_SIZE_ARBITRES = 300;
    private const BATCH_SIZE_SURCLASSEMENTS = 100;

    /** Set by parseSurclassementLine(): the last line was unreadable (as opposed to another discipline, ignored). */
    private bool $lastSurclassementLineInError = false;

    /** Overseas department number (PCE) → two-character KPI prefix, shared by CD and Club codes. */
    private const OVERSEAS_PREFIXES = [
        '971' => '9A',
        '972' => '9B',
        '973' => '9C',
        '974' => '9D',
        '975' => '9E',
        '976' => '9F',
        '988' => '9G',
        '986' => '9I',
    ];

    private string $season = '';
    private array $messages = [];
    /** @var array<string, string> KPI club code → PCE club code, for the file being imported. */
    private array $federalClubCodes = [];

    /** @var list<string> what the import did to the surclassements beyond the counts, shown by the command */
    private array $surclassementNotes = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly string $ffckPceUrl,
        private readonly string $ffckPceUser,
        private readonly string $ffckPcePwd,
        /** Dev-only query log; null in prod. Reset after each batch, otherwise it keeps every INSERT in memory. */
        private readonly ?DebugDataHolder $debugDataHolder = null
    ) {
    }

    /**
     * Execute the full PCE import process, from the FFCK extranet or from a local PCE file.
     *
     * @return array{
     *   season: string,
     *   nbLicencies: int,
     *   nbArbitres: int,
     *   nbSurclassements: int,
     *   nbReqLicencies: int,
     *   nbReqArbitres: int,
     *   nbReqSurclassements: int,
     *   downloadTime: int,
     *   totalTime: int,
     *   messages: string[],
     *   surclassementNotes: list<string>
     * }
     */
    public function importPce(?string $localFile = null): array
    {
        $this->messages = [];
        $this->federalClubCodes = [];
        $this->surclassementNotes = [];
        $startTime = time();

        $content = $localFile === null ? $this->downloadPceFile() : $this->readLocalPceFile($localFile);
        $downloadTime = time() - $startTime;

        // Parse and import
        $stats = $this->parsePceFile($content);

        // Post-import updates
        $this->updateComiteReg($this->season);
        $this->updateComiteDept($this->season);
        $this->updateClub($this->season);
        $this->updateClubFederalCodes();
        $this->updateLicencies();

        $totalTime = time() - $startTime;

        $this->messages[] = "Traitement terminé avec succès.";
        $this->messages[] = $totalTime . " secondes (dl=" . $downloadTime . ").";

        $this->logger->info('PCE import completed', [
            'season' => $this->season,
            'licencies' => $stats['nbLicencies'],
            'arbitres' => $stats['nbArbitres'],
            'surclassements' => $stats['nbSurclassements'],
            'duration' => $totalTime,
        ]);

        return [
            'season' => $this->season,
            'nbLicencies' => $stats['nbLicencies'],
            'nbArbitres' => $stats['nbArbitres'],
            'nbSurclassements' => $stats['nbSurclassements'],
            'nbReqLicencies' => $stats['nbReqLicencies'],
            'nbReqArbitres' => $stats['nbReqArbitres'],
            'nbReqSurclassements' => $stats['nbReqSurclassements'],
            'downloadTime' => $downloadTime,
            'totalTime' => $totalTime,
            'messages' => $this->messages,
            'surclassementNotes' => $this->surclassementNotes,
        ];
    }

    private function downloadPceFile(): string
    {
        $url = rtrim($this->ffckPceUrl, '/') . '/' . date('Y');

        $response = $this->httpClient->request('GET', $url, [
            'auth_basic' => [$this->ffckPceUser, $this->ffckPcePwd],
            'timeout' => 120,
        ]);

        $content = $response->getContent();

        if (empty($content)) {
            throw new \RuntimeException('Le fichier PCE téléchargé est vide');
        }

        $this->messages[] = "Importation du fichier PCE";

        return $content;
    }

    private function readLocalPceFile(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException(sprintf('Le fichier PCE local "%s" est introuvable ou illisible', $path));
        }

        $content = (string) file_get_contents($path);

        if (trim($content) === '') {
            throw new \RuntimeException(sprintf('Le fichier PCE local "%s" est vide', $path));
        }

        $this->messages[] = "Importation du fichier PCE local " . $path;

        return $content;
    }

    /**
     * @return array{nbLicencies: int, nbArbitres: int, nbSurclassements: int, nbReqLicencies: int, nbReqArbitres: int, nbReqSurclassements: int}
     */
    private function parsePceFile(string $content): array
    {
        $section = '';
        $nbLicencies = 0;
        $nbArbitres = 0;
        $nbSurclassements = 0;
        $countLicencies = 0;
        $arrayLicencies = [];
        $countArbitres = 0;
        $arrayArbitres = [];
        $surclassementRows = [];
        $surclassementErrors = 0;
        $surclassementSection = false;
        $nbReq1 = 0;
        $nbReq2 = 0;

        $lines = explode("\n", $content);

        foreach ($lines as $buffer) {
            $buffer = trim($buffer);
            if (strlen($buffer) === 0) {
                continue;
            }

            if ($buffer[0] === '[') {
                $section = substr($buffer, 1, strlen($buffer) - 2);
                continue;
            }

            if (strcasecmp($section, 'date_valeur') === 0) {
                $this->processDateValeur($buffer);
                continue;
            }

            if (strcasecmp($section, 'licencies') === 0) {
                $temp = $this->parseLicencieLine($buffer);
                if ($temp === null) {
                    continue;
                }
                $nbLicencies++;
                $countLicencies++;
                $arrayLicencies = array_merge($arrayLicencies, $temp);

                if ($countLicencies === self::BATCH_SIZE_LICENCIES) {
                    $this->insertLicenciesBatch($countLicencies, $arrayLicencies);
                    $nbReq1++;
                    $arrayLicencies = [];
                    $countLicencies = 0;
                }
                continue;
            }

            if (strcasecmp($section, 'juges_kap') === 0) {
                $temp = $this->parseJugeLine($buffer);
                if ($temp === null) {
                    continue;
                }
                $nbArbitres++;
                $countArbitres++;
                $arrayArbitres = array_merge($arrayArbitres, $temp);

                if ($nbArbitres === 1 && $nbReq2 === 0) {
                    $this->truncateJuges();
                }
                if ($countArbitres === self::BATCH_SIZE_ARBITRES) {
                    $this->insertJugesBatch($countArbitres, $arrayArbitres);
                    $nbReq2++;
                    $arrayArbitres = [];
                    $countArbitres = 0;
                }
                continue;
            }

            if (strcasecmp($section, 'surclassements') === 0) {
                // Collected first: the rows of the season are replaced only once the whole section is known to be sound.
                $surclassementSection = true;
                $temp = $this->parseSurclassementLine($buffer);
                $nbSurclassements++;
                if ($temp !== null) {
                    $surclassementRows[] = $temp;
                } elseif ($this->lastSurclassementLineInError) {
                    $surclassementErrors++;
                }
                continue;
            }
        }

        // Flush remaining batches
        if ($countLicencies > 0) {
            $this->insertLicenciesBatch($countLicencies, $arrayLicencies);
            $nbReq1++;
        }
        if ($countArbitres > 0) {
            $this->insertJugesBatch($countArbitres, $arrayArbitres);
            $nbReq2++;
        }
        $nbReq3 = $this->syncSurclassements($surclassementRows, $surclassementSection, $surclassementErrors);

        $this->messages[] = "MAJ " . $nbLicencies . " licenciés (" . $nbReq1 . " req.)...";
        $this->messages[] = "MAJ " . $nbArbitres . " arbitres (" . $nbReq2 . " req.)...";
        $this->messages[] = "MAJ " . $nbSurclassements . " surclassements (" . $nbReq3 . " req.)...";

        return [
            'nbLicencies' => $nbLicencies,
            'nbArbitres' => $nbArbitres,
            'nbSurclassements' => $nbSurclassements,
            'nbReqLicencies' => $nbReq1,
            'nbReqArbitres' => $nbReq2,
            'nbReqSurclassements' => $nbReq3,
        ];
    }

    private function processDateValeur(string $buffer): void
    {
        $this->season = $this->resolveSeason($buffer);
        $this->messages[] = "Date du Fichier : " . $buffer . " => Saison active : " . $this->season;
    }

    private function resolveSeason(string $date): string
    {
        $sql = "SELECT Code FROM kp_saison WHERE Nat_debut <= ? AND Nat_fin >= ?";
        $result = $this->connection->fetchOne($sql, [$date, $date]);

        if ($result !== false) {
            return (string) $result;
        }

        return substr($date, 0, 4);
    }

    /**
     * @return array|null 22-element flat array for batch insert, or null on error
     */
    private function parseLicencieLine(string $buffer): ?array
    {
        $replaceSearch = ['CANOE KAYAK', 'CANOE-KAYAK', 'C.K.'];
        $arrayToken = explode(';', $buffer);
        $nbToken = count($arrayToken);

        if ($nbToken < 17) {
            $this->messages[] = "Erreur [licencies] : " . $buffer . " - token = " . $nbToken;
            return null;
        }

        $matric = $arrayToken[0];
        $origine = $this->season;
        $nom = $arrayToken[1];
        $prenom = $arrayToken[2];
        $sexe = $arrayToken[3];
        $naissance = $arrayToken[4];

        $club = str_replace($replaceSearch, 'CK', $arrayToken[5]);
        $numClub = $this->convertirCodeClub($arrayToken[6]);
        $this->rememberFederalClubCode($numClub, $arrayToken[6]);
        $comiteDept = str_replace($replaceSearch, 'CK', $arrayToken[7]);
        $numComiteDept = $this->convertirDepartement($arrayToken[8]);
        $comiteReg = str_replace($replaceSearch, 'CK', $arrayToken[9]);
        $numComiteReg = $arrayToken[10];

        $etat = $arrayToken[11];
        $pagaieEvi = $arrayToken[12];
        $pagaieMer = $arrayToken[13];
        $pagaieEca = $arrayToken[14];
        $etatCertificatAps = $arrayToken[15];
        $etatCertificatCk = $arrayToken[16];
        $typeLicence = isset($arrayToken[17]) ? trim($arrayToken[17]) : null;

        return [
            $matric, $origine, $nom, $prenom, $sexe, $naissance, $club, $numClub,
            $comiteDept, $numComiteDept, $comiteReg, $numComiteReg, $etat,
            $pagaieEvi, $pagaieMer, $pagaieEca, null, null, null,
            $etatCertificatAps, $etatCertificatCk, $typeLicence,
        ];
    }

    /** When several PCE codes give the same KPI code, the smallest one is kept. */
    private function rememberFederalClubCode(string $clubCode, string $federalCode): void
    {
        $known = $this->federalClubCodes[$clubCode] ?? null;

        if ($federalCode !== '' && ($known === null || strcmp($federalCode, $known) < 0)) {
            $this->federalClubCodes[$clubCode] = $federalCode;
        }
    }

    private function insertLicenciesBatch(int $count, array $params): void
    {
        $placeholders = implode(',', array_fill(0, $count, '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'));

        $sql = "INSERT INTO kp_licence
            (Matric, Origine, Nom, Prenom, Sexe, Naissance, Club, Numero_club,
            Comite_dept, Numero_comite_dept, Comite_reg, Numero_comite_reg, Etat,
            Pagaie_EVI, Pagaie_MER, Pagaie_ECA, Date_certificat_CK, Date_certificat_APS,
            Reserve, Etat_certificat_APS, Etat_certificat_CK, Type_licence)
            VALUES $placeholders
            ON DUPLICATE KEY UPDATE
                Matric = VALUES(Matric), Origine = VALUES(Origine), Nom = VALUES(Nom),
                Prenom = VALUES(Prenom), Sexe = VALUES(Sexe), Naissance = VALUES(Naissance),
                Club = VALUES(Club), Numero_club = VALUES(Numero_club), Comite_dept = VALUES(Comite_dept),
                Numero_comite_dept = VALUES(Numero_comite_dept), Comite_reg = VALUES(Comite_reg), Numero_comite_reg = VALUES(Numero_comite_reg),
                Etat = VALUES(Etat), Pagaie_EVI = VALUES(Pagaie_EVI), Pagaie_MER = VALUES(Pagaie_MER),
                Pagaie_ECA = VALUES(Pagaie_ECA), Date_certificat_CK = VALUES(Date_certificat_CK), Date_certificat_APS = VALUES(Date_certificat_APS),
                Reserve = VALUES(Reserve), Etat_certificat_CK = VALUES(Etat_certificat_CK), Etat_certificat_APS = VALUES(Etat_certificat_APS),
                Type_licence = VALUES(Type_licence)";

        $this->connection->executeStatement($sql, $params);
        $this->debugDataHolder?->reset();
    }

    /**
     * @return array|null 9-element flat array, or null on error
     */
    private function parseJugeLine(string $buffer): ?array
    {
        $arrayToken = explode(';', $buffer);
        $nbToken = count($arrayToken);

        if ($nbToken !== 8) {
            $this->messages[] = "Erreur [juges_pol] : " . $buffer;
            return null;
        }

        $matric = $arrayToken[0];
        $livret = $arrayToken[7];
        $niveau = '';
        $saisonJuge = $this->season;

        $regional = 'N';
        $interregional = 'N';
        $national = 'N';
        $international = 'N';
        $arb = '';

        // New format: YYYY-KAP-...
        if (preg_match('/^(\d{4})-KAP-(.+)$/', $livret, $matches)) {
            $saisonJuge = $matches[1];
            $parts = explode('-', $matches[2]);

            if ($parts[0] === 'A') {
                // Arbitre
                if (isset($parts[1])) {
                    $levelPrefix = substr($parts[1], 0, 3);
                    if ($levelPrefix === 'REG') {
                        $arb = 'Reg';
                        $regional = 'O';
                        if (isset($parts[2]) && $parts[2] === 'S') {
                            $niveau = 'S';
                        }
                    } elseif ($levelPrefix === 'NAT') {
                        $arb = 'Nat';
                        $national = 'O';
                        if (strlen($parts[1]) === 4) {
                            $niveau = substr($parts[1], 3, 1); // NATA, NATB, NATC
                        } elseif (isset($parts[2]) && $parts[2] === 'S') {
                            $niveau = 'S';
                        }
                    } elseif ($levelPrefix === 'INT') {
                        $arb = 'Int';
                        $international = 'O';
                        $niveau = '';
                    }
                }
            } elseif ($parts[0] === 'OTM') {
                $arb = 'OTM';
                if (isset($parts[1]) && $parts[1] === 'S') {
                    $niveau = 'S';
                }
            } elseif ($parts[0] === 'JO') {
                $arb = 'JO';
            }
        } else {
            // Legacy format
            $niveau = substr($livret, -1);
            if ($niveau !== 'A' && $niveau !== 'B' && $niveau !== 'C') {
                $niveau = '';
            }
            if (strlen($arrayToken[3]) > 0) {
                $regional = substr($arrayToken[3], 0, 1);
                if ($regional === 'O') {
                    $arb = 'Reg';
                }
            }
            if (strrpos($livret, 'JREG') !== false) {
                $niveau = 'S';
            }
            if (strlen($arrayToken[4]) > 0) {
                $interregional = substr($arrayToken[4], 0, 1);
                if ($interregional === 'O') {
                    $arb = 'IR';
                }
            }
            if (strlen($arrayToken[5]) > 0) {
                $national = substr($arrayToken[5], 0, 1);
                if ($national === 'O') {
                    $arb = 'Nat';
                }
            }
            if (strrpos($livret, 'JNAT') !== false) {
                $niveau = 'S';
            }
            if (strlen($arrayToken[6]) > 0) {
                $international = substr($arrayToken[6], 0, 1);
                if ($international === 'O') {
                    $arb = 'Int';
                    $niveau = '';
                }
            }
            if (strrpos($livret, 'OTM') !== false) {
                $arb = 'OTM';
            }
            if (strrpos($livret, 'OTMS') !== false) {
                $niveau = 'S';
            }
            if (strrpos($livret, 'JO') !== false) {
                $arb = 'JO';
            }
        }

        return [
            $matric, $regional, $interregional, $national,
            $international, $arb, $livret, $niveau, $saisonJuge,
        ];
    }

    private function truncateJuges(): void
    {
        $this->connection->executeStatement("DELETE FROM kp_arbitre WHERE Matric < 2000000");
    }

    private function insertJugesBatch(int $count, array $params): void
    {
        $placeholders = implode(',', array_fill(0, $count, '(?,?,?,?,?,?,?,?,?)'));

        $sql = "INSERT INTO kp_arbitre
            VALUES $placeholders
            ON DUPLICATE KEY UPDATE
                Matric = VALUES(Matric), regional = VALUES(regional), interregional = VALUES(interregional),
                national = VALUES(national), international = VALUES(international), arbitre = VALUES(arbitre),
                livret = VALUES(livret), niveau = VALUES(niveau), saison = VALUES(saison)";

        $this->connection->executeStatement($sql, $params);
        $this->debugDataHolder?->reset();
    }

    /**
     * @return array|null 4-element flat array, or null if not KAP discipline
     */
    private function parseSurclassementLine(string $buffer): ?array
    {
        $arrayToken = explode(';', $buffer);
        $nbToken = count($arrayToken);

        $this->lastSurclassementLineInError = false;
        if ($nbToken !== 6) {
            $this->messages[] = "Erreur [surclassements] : " . $buffer;
            $this->lastSurclassementLineInError = true;
            return null;
        }

        $discipline = $arrayToken[3];
        if ($discipline !== 'KAP') {
            return null;
        }

        $matric = $arrayToken[0];
        $categorie = $arrayToken[4];
        $dateSurclassement = $this->dateFrToSql($arrayToken[5]);

        return [$matric, $this->season, $categorie, $dateSurclassement];
    }

    private function addSurclassementNote(string $note): void
    {
        $this->messages[] = $note;
        $this->surclassementNotes[] = $note;
    }

    /**
     * PCE stays master of its own surclassements (FEATURE_SURCLASSEMENTS_CNA.md § 3): the PCE rows of the season are
     * replaced by the file (those absent from it disappear), the rows entered in KPI (Source = KPI) are never touched.
     * A section with an unreadable line deletes nothing.
     *
     * @param list<array{0: string, 1: string, 2: string, 3: string}> $rows
     *
     * @return int number of insert requests
     */
    private function syncSurclassements(array $rows, bool $sectionPresent, int $errors): int
    {
        if (!$sectionPresent) {
            return 0;
        }

        if ($errors > 0) {
            $this->addSurclassementNote("Section surclassements en erreur ({$errors} ligne(s)) : aucune suppression.");
        }

        $nbReq = 0;
        $this->connection->transactional(function () use ($rows, $errors, &$nbReq): void {
            if ($errors === 0) {
                $this->connection->executeStatement(
                    "DELETE FROM kp_surclassement WHERE Saison = ? AND Source = 'PCE'",
                    [$this->season]
                );
            }
            foreach (array_chunk($rows, self::BATCH_SIZE_SURCLASSEMENTS) as $batch) {
                $this->insertSurclassementsBatch(count($batch), array_merge(...$batch));
                $nbReq++;
            }
        });

        $kept = $this->countKpiSurclassementsOfTheFile($rows);
        if ($kept > 0) {
            $this->addSurclassementNote("{$kept} surclassement(s) KPI conservé(s) (non écrasés par PCE).");
        }

        return $nbReq;
    }

    /** @param list<array{0: string, 1: string, 2: string, 3: string}> $rows */
    private function countKpiSurclassementsOfTheFile(array $rows): int
    {
        $kept = 0;
        foreach (array_chunk(array_column($rows, 0), self::BATCH_SIZE_SURCLASSEMENTS) as $matrics) {
            $placeholders = implode(',', array_fill(0, count($matrics), '?'));
            $kept += (int) $this->connection->fetchOne(
                "SELECT COUNT(*) FROM kp_surclassement WHERE Saison = ? AND Source = 'KPI' AND Matric IN ($placeholders)",
                array_merge([$this->season], $matrics)
            );
        }

        return $kept;
    }

    /** @param list<string> $params 4 values per row: matric, season, category, date */
    private function insertSurclassementsBatch(int $count, array $params): void
    {
        $placeholders = implode(',', array_fill(0, $count, "(?,?,?,?,'PCE','VAL')"));

        // A row entered in KPI (same player and season) is kept as is: only PCE rows are updated.
        $sql = "INSERT INTO kp_surclassement (Matric, Saison, Cat, `Date`, Source, Statut)
            VALUES $placeholders
            ON DUPLICATE KEY UPDATE
                Cat = IF(Source = 'PCE', VALUES(Cat), Cat),
                `Date` = IF(Source = 'PCE', VALUES(`Date`), `Date`),
                Statut = IF(Source = 'PCE', VALUES(Statut), Statut)";

        $this->connection->executeStatement($sql, $params);
        $this->debugDataHolder?->reset();
    }

    private function updateComiteReg(string $season): void
    {
        $this->messages[] = "Mise à jour des Comités Régionaux ...";
        $sql = "INSERT INTO kp_cr (Code, Libelle, Officiel, Reserve)
            SELECT lc.Numero_comite_reg,
                MIN(REPLACE(REPLACE(lc.Comite_reg, 'COMITE REGIONAL', 'CR'), 'CANOE KAYAK', 'CK')),
                'O', ''
            FROM kp_licence lc
            WHERE lc.Numero_club NOT IN ('0', '0000')
            AND lc.Numero_comite_reg <> '98'
            AND lc.Origine = ?
            AND lc.Comite_reg <> ''
            GROUP BY lc.Numero_comite_reg
            ON DUPLICATE KEY UPDATE Libelle = VALUES(Libelle)";
        $this->connection->executeStatement($sql, [$season]);
    }

    private function updateComiteDept(string $season): void
    {
        $this->messages[] = "Mise à jour des Comités Départementaux ...";
        $sql = "INSERT INTO kp_cd (Code, Libelle, Officiel, Reserve, Code_comite_reg)
            SELECT lc.Numero_comite_dept,
                MIN(REPLACE(REPLACE(lc.Comite_dept, 'COMITE DEPARTEMENTAL', 'CD'), 'CANOE KAYAK', 'CK')),
                'O', '', MIN(lc.Numero_comite_reg)
            FROM kp_licence lc
            WHERE lc.Numero_club NOT IN ('0', '0000')
            AND lc.Numero_comite_reg <> '98'
            AND lc.Origine = ?
            AND lc.Comite_dept <> ''
            GROUP BY lc.Numero_comite_dept
            ON DUPLICATE KEY UPDATE Libelle = VALUES(Libelle), Code_comite_reg = VALUES(Code_comite_reg)";
        $this->connection->executeStatement($sql, [$season]);
    }

    private function updateClub(string $season): void
    {
        $this->messages[] = "Mise à jour des Clubs ...";
        $sql = "INSERT INTO kp_club (Code, Libelle, Officiel, Reserve, Code_comite_dep)
            SELECT lc.Numero_club,
                MIN(lc.Club),
                'O', '', MIN(lc.Numero_comite_dept)
            FROM kp_licence lc
            WHERE lc.Numero_club NOT IN ('0', '0000')
            AND lc.Numero_comite_reg <> '98'
            AND lc.Origine = ?
            AND lc.Club != ''
            GROUP BY lc.Numero_club
            ON DUPLICATE KEY UPDATE Libelle = VALUES(Libelle), Code_comite_dep = VALUES(Code_comite_dep)";
        $this->connection->executeStatement($sql, [$season]);
    }

    private function updateClubFederalCodes(): void
    {
        foreach ($this->federalClubCodes as $clubCode => $federalCode) {
            $this->connection->executeStatement(
                'UPDATE kp_club SET Code_federal = ? WHERE Code = ?',
                [$federalCode, (string) $clubCode]
            );
        }
        $this->debugDataHolder?->reset();
    }

    private function updateLicencies(): void
    {
        $this->messages[] = "Traitement final base des licenciés ...";
        // Gender normalization
        $this->connection->executeStatement("UPDATE kp_licence SET Sexe = 'M' WHERE Sexe = 'H'");
        $this->connection->executeStatement("UPDATE kp_licence SET Sexe = 'F' WHERE Sexe = 'D'");

        // Clear club/dept/region names
        $this->connection->executeStatement("UPDATE kp_licence SET Club = '', Comite_dept = '', Comite_reg = '' WHERE 1");
    }

    private function convertirCodeClub(string $code): string
    {
        $dept = substr($code, 0, 3);
        $club = substr($code, 3);

        if (array_key_exists($dept, self::OVERSEAS_PREFIXES)) {
            return self::OVERSEAS_PREFIXES[$dept] . str_pad(ltrim($club, '0'), 2, '0', STR_PAD_LEFT);
        }

        // Corse
        if ($dept === '02A' || $dept === '02B') {
            return substr($dept, 1) . str_pad(ltrim($club, '0'), 2, '0', STR_PAD_LEFT);
        }

        // Other departments
        $dept = ltrim($dept, '0');
        if (strlen($dept) === 1) {
            $dept = '0' . $dept;
        }

        return $dept . str_pad(ltrim($club, '0'), 2, '0', STR_PAD_LEFT);
    }

    private function convertirDepartement(string $code): string
    {
        $code = substr($code, 2); // Remove first two chars (CD)

        if (array_key_exists($code, self::OVERSEAS_PREFIXES)) {
            return self::OVERSEAS_PREFIXES[$code] . '00';
        }

        $code = substr($code, 1); // Remove leading digit

        if (strlen($code) === 2) {
            return $code . '00';
        } elseif (strlen($code) === 1) {
            return '0' . $code . '00';
        }

        return $code . '00';
    }

    /**
     * Convert French date (DD/MM/YYYY) to SQL date (YYYY-MM-DD).
     */
    private function dateFrToSql(string $dateFr, string $separator = '/'): string
    {
        $data = explode($separator, $dateFr);
        if (count($data) === 3) {
            return $data[2] . '-' . $data[1] . '-' . $data[0];
        }

        return $dateFr;
    }
}
