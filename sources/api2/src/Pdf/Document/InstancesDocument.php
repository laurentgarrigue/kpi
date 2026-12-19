<?php

namespace App\Pdf\Document;

use App\Designation\AppealJuryRules;
use App\Designation\AppealJurySeat;
use App\Designation\Designation;
use App\Designation\DesignationRepository;
use App\Designation\EffectiveDesignations;
use App\Event\EventNatures;
use App\Pdf\InvalidPdfRequest;
use App\Pdf\PdfAccessChecker;
use App\Pdf\PdfAccessDenied;
use App\Pdf\PdfCatalog;
use App\Pdf\PdfCompetitions;
use App\Pdf\PdfContent;
use App\Pdf\PdfDocumentProvider;
use App\Pdf\PdfLabels;
use App\Pdf\PdfPlace;
use App\Pdf\PdfRequest;
use App\Pdf\PdfTextOptions;
use App\Pdf\PdfTheme;
use App\PublicResults\CompetitionRules;
use Doctrine\DBAL\Connection;

/**
 * Officials of a gameday (`instances`, ex-FeuilleInstances, PDF_GOTENBERG.md § 7.2): competition committee and appeal
 * jury, with blank lines for what is decided on site. `gameday` is required and must belong to the competition and
 * season of the request, whose perimeter is checked before; a gameday out of the filter of the mandate → 403.
 *
 * The appeal jury (RG 12.2) has the seats of AppealJuryRules for the level of the gameday (FEATURE_EVENT_NATURE.md
 * NAT-08, NAT-09), named from its Designations (INST-02); it may be replaced by the `juryN_role` / `juryN_name`
 * options (INST-04), edited in app4 before printing.
 */
final class InstancesDocument implements PdfDocumentProvider, PdfTextOptions
{
    /** Members of the appeal jury: three, four at the French championships (RG 12.2). */
    public const JURY_SIZE = 4;

    /** Designation role and legacy column naming each seat of a national or regional jury (INST-02, NAT-09). */
    private const SEAT_HOLDERS = [
        'ACTIVITY_COMMISSION' => ['DELEGUE_CNA', 'Delegue'],
        'ORGANISER' => ['R1', 'Responsable_R1'],
        'COMPETITORS' => ['REP_EQUIPES', 'Rep_athletes'],
    ];
    private const JURY_MEMBER_ROLE = 'JURY_APPEL';

    public function __construct(
        private readonly Connection $connection,
        private readonly PdfCompetitions $competitions,
        private readonly PdfAccessChecker $access,
        private readonly PdfLabels $labels,
        private readonly DesignationRepository $designations,
        private readonly EventNatures $natures,
    ) {
    }

    public function document(): string
    {
        return PdfCatalog::INSTANCES;
    }

    public function supports(PdfTheme $theme): bool
    {
        return $theme === PdfTheme::Admin;
    }

    public function options(): array
    {
        return [];
    }

    public function textOptions(): array
    {
        $names = [];
        foreach (range(1, self::JURY_SIZE) as $line) {
            array_push($names, "jury{$line}_role", "jury{$line}_name");
        }

        return $names;
    }

    /**
     * Proposed appeal jury of the gameday (INST-02, INST-03), null when the gameday is not found.
     *
     * @return list<array{role: string, name: string}>|null
     *
     * @throws InvalidPdfRequest
     * @throws PdfAccessDenied
     */
    public function proposedJury(PdfRequest $request): ?array
    {
        $gameday = $this->gameday($request);

        return $gameday === null ? null : $this->proposedJuryOf($gameday, $this->labels->forLanguage($request->lang), $request->lang);
    }

    public function content(PdfRequest $request, PdfTheme $theme, ?array $allowedClubs): ?PdfContent
    {
        $code = $request->requireCompetition();
        $gameday = $this->gameday($request);
        $header = $this->competitions->header($request->season, $code);
        if ($gameday === null || $header === null) {
            return null;
        }
        $gamedayId = (int) $gameday['Id'];

        $labels = $this->labels->forLanguage($request->lang);
        $person = static fn (string $column): string => CompetitionRules::personName($gameday[$column]) ?? '';
        $jury = self::requestedJury($request) ?? $this->proposedJuryOf($gameday, $labels, $request->lang);

        return new PdfContent(
            template: 'sections.html.twig',
            title: $labels['instances.title'],
            filename: sprintf('%s_%s_%s_%d_%s.pdf', $this->document(), $code, $request->season, $gamedayId, $request->lang),
            variables: [
                'competition' => $header['competition'],
                'columns' => [],
                'sections' => [
                    [
                        'title' => (string) $gameday['Nom'],
                        'pairs' => [
                            [$labels['instances.dates'], self::period($gameday['Date_debut'], $gameday['Date_fin'])],
                            [$labels['instances.place'], PdfPlace::label($gameday['Lieu'], $gameday['Departement'])],
                            [$labels['instances.competition_manager'], $person('Responsable_insc')],
                        ],
                    ],
                    [
                        'title' => $labels['instances.competition_officials'],
                        'pairs' => [
                            [$labels['instances.r1'], $person('Responsable_R1')],
                            [$labels['instances.delegate'], $person('Delegue')],
                            [$labels['instances.chief_referee'], $person('ChefArbitre')],
                        ],
                    ],
                    [
                        'title' => $labels['instances.appeal_jury'],
                        'pairs' => array_map(static fn (array $member): array => [$member['role'], $member['name']], $jury),
                    ],
                ],
                'internal' => true,
            ],
            images: $header['images'],
        );
    }

    /**
     * The gameday of the request, in the perimeter of the active mandate; null when it is not in the competition and
     * season of the request.
     *
     * @return array<string, mixed>|null
     *
     * @throws InvalidPdfRequest
     * @throws PdfAccessDenied
     */
    private function gameday(PdfRequest $request): ?array
    {
        $code = $request->requireCompetition();
        $gamedayId = $request->gameday ?? throw new InvalidPdfRequest('Parameter "gameday" is required.');
        $gameday = $this->connection->fetchAssociative(
            'SELECT Id, Code_saison, Nom, Date_debut, Date_fin, Lieu, Departement, Responsable_insc, Responsable_R1, Delegue, ChefArbitre, Rep_athletes
             FROM kp_journee WHERE Id = ? AND Code_competition = ? AND Code_saison = ?',
            [$gamedayId, $code, $request->season],
        );
        if ($gameday === false) {
            return null;
        }
        $allowed = $this->access->allowedGamedays();
        if ($allowed !== null && !in_array($gamedayId, $allowed, true)) {
            throw new PdfAccessDenied('Gameday out of the perimeter.');
        }

        return $gameday;
    }

    /**
     * Seats of the jury for the level of the gameday (NAT-08, NAT-09). At the French championships the members are
     * the effective `JURY_APPEL` Designations, in order. Otherwise each seat is named by its Designation (D9), else
     * the legacy column, then comes the first appeal jury member, his quality as his role (INST-02).
     *
     * @param array<string, mixed>  $gameday
     * @param array<string, string> $labels
     *
     * @return list<array{role: string, name: string}>
     */
    private function proposedJuryOf(array $gameday, array $labels, string $lang): array
    {
        $nature = $this->natures->ofGameday((int) $gameday['Id']);
        $level = AppealJuryRules::levelOf($nature?->isFrenchChampionship() === true, $nature?->national === true);
        $seats = AppealJuryRules::forSeason((string) $gameday['Code_saison'])->seats($level);

        $scope = $this->designations->gameday((int) $gameday['Id']);
        $effective = $scope === null ? null : EffectiveDesignations::of($scope, $this->designations->ofSeason($scope->season));
        $holders = static fn (string $role): array => $effective?->holders($role) ?? [];
        $members = $holders(self::JURY_MEMBER_ROLE);
        $names = $this->designations->personLabels(array_values(array_unique(array_map(
            static fn (Designation $designation): int => $designation->matric,
            [...array_merge([], ...array_values(array_map(static fn (array $holder): array => array_slice($holders($holder[0]), 0, 1), self::SEAT_HOLDERS))), ...$members],
        ))));
        $nameOf = static fn (?Designation $designation, ?string $legacy = null): string => CompetitionRules::personName(
            $designation === null ? $legacy : ($names[$designation->matric] ?? null),
        ) ?? '';

        if ($level === AppealJuryRules::FRENCH_CHAMPIONSHIP) {
            return array_map(
                static fn (AppealJurySeat $seat, int $index): array => ['role' => $seat->label($lang), 'name' => $nameOf($members[$index] ?? null)],
                $seats,
                array_keys($seats),
            );
        }

        $jury = [];
        foreach ($seats as $seat) {
            $holder = self::SEAT_HOLDERS[$seat->code] ?? null;
            $jury[] = ['role' => $seat->label($lang), 'name' => $holder === null ? '' : $nameOf($holders($holder[0])[0] ?? null, $gameday[$holder[1]])];
        }
        $member = $members[0] ?? null;
        $jury[] = [
            'role' => $member?->quality !== null && $member->quality !== '' ? $member->quality : $labels['instances.jury_member'],
            'name' => $nameOf($member),
        ];

        return $jury;
    }

    /**
     * Jury given in the query (INST-04): null when none of its options is given; a line without role nor name is
     * not printed.
     *
     * @return list<array{role: string, name: string}>|null
     */
    private static function requestedJury(PdfRequest $request): ?array
    {
        $jury = [];
        $given = false;
        foreach (range(1, self::JURY_SIZE) as $line) {
            $role = $request->option("jury{$line}_role");
            $name = $request->option("jury{$line}_name");
            $given = $given || $role !== null || $name !== null;
            if (trim(($role ?? '') . ($name ?? '')) !== '') {
                $jury[] = ['role' => trim($role ?? ''), 'name' => trim($name ?? '')];
            }
        }

        return $given ? $jury : null;
    }

    private static function period(?string $start, ?string $end): string
    {
        $format = static function (?string $date): string {
            $parsed = $date === null ? false : \DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));

            return $parsed === false ? '' : $parsed->format('d/m/Y');
        };

        return trim($format($start) . ' - ' . $format($end), ' -');
    }
}
