<?php

namespace App\Tests\Unit\Cms;

use App\Cms\MediaKeywords;
use App\Cms\ValidationErrors;
use PHPUnit\Framework\TestCase;

/** ADM-CMS-27 : mots clés d'un média ramenés en minuscules, espaces réduits, sans doublon ni vide. */
final class MediaKeywordsTest extends TestCase
{
    public function testAdmCms27KeywordsAreNormalized(): void
    {
        $errors = new ValidationErrors();

        self::assertSame(
            ['féminines', 'jeunes', 'situation de jeu'],
            MediaKeywords::normalize(['  Jeunes ', 'Situation   de JEU', '', 'jeunes', 'FÉMININES'], 'keywords', $errors),
        );
        self::assertSame([], $errors->all());
    }

    public function testAdmCms27AStringIsSplitOnCommas(): void
    {
        self::assertSame(['arbitres', 'national'], MediaKeywords::normalize('National, arbitres,', 'keywords', new ValidationErrors()));
        self::assertSame([], MediaKeywords::normalize(null, 'keywords', new ValidationErrors()));
    }

    public function testAdmCms27TooLongOrTooManyKeywordsAreRefused(): void
    {
        $long = new ValidationErrors();
        MediaKeywords::normalize([str_repeat('a', 51)], 'keywords', $long);
        self::assertSame(['keywords' => 'too_long'], $long->all());

        $many = new ValidationErrors();
        MediaKeywords::normalize(array_map(static fn (int $n): string => "mot $n", range(1, 21)), 'keywords_add', $many);
        self::assertSame(['keywords_add' => 'too_many'], $many->all());
    }
}
