<?php

namespace App\MatchMedals\Share;

use App\AgeCategory\AgeCategoryRule;

/**
 * Name of a medal holder on the cards and the sharing pages (FEATURE_MEDAL_SHARING.md § 10): full name for an adult,
 * first name + initial for a minor. Minor = age reached in the season under 18 (rule of the age categories); an
 * unknown or implausible birth date counts as a minor. Computed by api2 only, never by the applications.
 */
final class MedalHolderName
{
    public const ADULT_AGE = 18;

    public static function display(string $firstName, string $lastName, ?string $birthDate, string $season): string
    {
        $first = self::titleCase($firstName);
        $last = self::titleCase($lastName);
        if ($last === '') {
            return $first;
        }

        return self::isAdult($birthDate, $season) ? "$first $last" : $first.' '.mb_substr($last, 0, 1).'.';
    }

    private static function isAdult(?string $birthDate, string $season): bool
    {
        return $birthDate !== null
            && AgeCategoryRule::isPlausibleBirthDate($birthDate, $season)
            && AgeCategoryRule::ageIn($birthDate, $season) >= self::ADULT_AGE;
    }

    private static function titleCase(string $name): string
    {
        return mb_convert_case(mb_strtolower(trim($name)), MB_CASE_TITLE, 'UTF-8');
    }
}
