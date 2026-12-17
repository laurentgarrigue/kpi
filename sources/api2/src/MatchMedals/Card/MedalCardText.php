<?php

namespace App\MatchMedals\Card;

/** Texts of a medal card (FEATURE_MEDAL_SHARING.md § 4.1, § 6, § 8), in French or English. */
final class MedalCardText
{
    public const LANGUAGES = ['fr', 'en'];
    /** Where the card is shared from: mtm_keyword of the visits it brings (§ 8). */
    public const ORIGINS = ['app2', 'app3', 'dernieres'];

    private const HASHTAGS = ['fr' => '#KPI #médaillesKPI #kayakpolo', 'en' => '#KPI #KPImedals #canoepolo'];
    private const BADGES = [
        'fr' => ['player' => 'Médaille de joueur', 'player_female' => 'Médaille de joueuse', 'team' => 'Médaille d’équipe', 'referee' => 'Médaille d’arbitre'],
        'en' => ['player' => 'Player medal', 'player_female' => 'Player medal', 'team' => 'Team medal', 'referee' => 'Referee medal'],
    ];
    private const SHORT_PATH = '/m/';

    public static function hashtags(string $lang): string
    {
        return self::HASHTAGS[$lang];
    }

    public static function badge(string $badge, string $lang): string
    {
        return self::BADGES[$lang][$badge];
    }

    /** Address of the QR code: the short one, with where the card was shared from and its language (§ 8, SHARE-07). */
    public static function qrUrl(string $siteUrl, string $token, string $lang, string $origin): string
    {
        return rtrim($siteUrl, '/').self::SHORT_PATH.$token.'?q='.$origin.($lang === 'en' ? '&lang=en' : '');
    }

    /** Address written on the card: short, without scheme, « www. » nor parameter (SHARE-07). */
    public static function printedUrl(string $siteUrl, string $token): string
    {
        $host = (string) parse_url($siteUrl, PHP_URL_HOST);

        return preg_replace('/^www\./', '', $host).self::SHORT_PATH.$token;
    }

    public static function date(string $date, string $lang): string
    {
        $day = new \DateTimeImmutable($date);
        $formatted = (new \IntlDateFormatter($lang, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', null, 'd MMMM y'))->format($day);

        // French writes the first day of a month as an ordinal: « 1er mai »
        return $lang === 'fr' && $day->format('j') === '1' ? '1er'.substr((string) $formatted, 1) : (string) $formatted;
    }

    /**
     * Name of the medal, and in French its English name below unless it is the same (§ 4.1).
     *
     * @param array{name_fr: string, name_en: string} $medal
     *
     * @return array{0: string, 1: string|null}
     */
    public static function names(array $medal, string $lang): array
    {
        if ($lang === 'en') {
            return [$medal['name_en'], null];
        }

        return [$medal['name_fr'], $medal['name_en'] === $medal['name_fr'] ? null : $medal['name_en']];
    }

    /** Alternative text of the image (§ 6.1). */
    public static function alt(string $name, string $holder, string $competition, string $date, string $lang): string
    {
        return sprintf('%s — %s, %s, %s', $name, $holder, $competition, self::date($date, $lang));
    }

    /** Initials of a team without logo, on its crest (§ 4.1): its capitalised words, else its first words; two at most. */
    public static function initials(string $teamName): string
    {
        $words = preg_split('/[\s\-]+/u', trim($teamName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_values(array_filter($words, static fn (string $w): bool => preg_match('/^\p{Lu}/u', $w) === 1));
        $chosen = $letters === [] ? array_filter($words, static fn (string $w): bool => preg_match('/^\p{L}/u', $w) === 1) : $letters;

        return mb_strtoupper(implode('', array_map(static fn (string $w): string => mb_substr($w, 0, 1), array_slice(array_values($chosen), 0, 2))));
    }
}
