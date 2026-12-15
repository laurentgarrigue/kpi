<?php

namespace App\MatchMedals;

use App\MatchMedals\Model\Award;
use App\MatchMedals\Model\DataLevel;
use App\MatchMedals\Model\GameRecord;
use App\MatchMedals\Rule\MedalRule;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Applies every rule of the catalogue to one game (§ 6.1). Pure: the caller loads the game and stores the result. */
final class MatchMedalCalculator
{
    /** @var list<MedalRule> */
    private array $rules;

    /**
     * @param iterable<MedalRule> $rules
     * @param list<string>        $sportSpiritWithheld medals never awarded in a « Esprit sportif » competition when the
     *                                                 caller gives no list of its season (§ 13.4, § 13.9)
     */
    public function __construct(
        #[AutowireIterator(MedalRule::TAG)] iterable $rules,
        #[Autowire('%match_medals.sport_spirit_withheld%')] private readonly array $sportSpiritWithheld = [],
    ) {
        $this->rules = [...$rules];
    }

    /**
     * @param list<string>      $retired             codes no longer computed (§ 3.1)
     * @param list<string>|null $sportSpiritWithheld medals withheld in a « Esprit sportif » competition for the season of
     *                                               the game (§ 13.9); null: the list of the file
     */
    public function compute(GameRecord $game, MedalThresholds $thresholds, array $retired = [], ?array $sportSpiritWithheld = null): MatchMedals
    {
        $withheld = [...$retired, ...$this->withheldIn($game->competition, $thresholds, $sportSpiritWithheld)];
        $timeline = MatchTimeline::analyse($game, $thresholds, $withheld);
        $awards = [];
        if ($timeline->isEligible()) {
            foreach ($this->rules as $rule) {
                if ($rule->dataLevel() === DataLevel::Timeline && !$timeline->isReliable()) {
                    continue;
                }
                array_push($awards, ...$rule->award($timeline));
            }
        }

        return new MatchMedals($timeline, array_values(array_filter($awards, static fn (Award $a): bool => $timeline->isAwardable($a->code))));
    }

    /**
     * @param list<string>|null $sportSpiritWithheld list of the season (§ 13.9); null: the list of the file
     *
     * @return list<string> codes a competition does not award with these thresholds (§ 13.4)
     */
    public function withheldIn(string $competition, MedalThresholds $thresholds, ?array $sportSpiritWithheld = null): array
    {
        return in_array($competition, $thresholds->sportSpiritCompetitions, true) ? ($sportSpiritWithheld ?? $this->sportSpiritWithheld) : [];
    }

    /** @return list<string> */
    public function sportSpiritWithheld(): array
    {
        return $this->sportSpiritWithheld;
    }

    /** @param list<Award|null> $awards */
    public static function present(array $awards): array
    {
        return array_values(array_filter($awards));
    }
}
