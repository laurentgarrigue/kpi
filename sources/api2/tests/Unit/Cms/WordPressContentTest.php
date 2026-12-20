<?php

namespace App\Tests\Unit\Cms;

use App\Cms\Import\WordPressContent;
use PHPUnit\Framework\TestCase;

/** CMS-09 : conversion du contenu WordPress repris. */
final class WordPressContentTest extends TestCase
{
    public function testCms09SplitsWpMultilangTexts(): void
    {
        self::assertSame(['fr' => 'Bonjour', 'en' => 'Hello'], WordPressContent::splitLanguages('[:fr]Bonjour[:en]Hello[:]'));
        self::assertSame(['fr' => 'Seulement', 'en' => ''], WordPressContent::splitLanguages('Seulement'));
        self::assertSame(['fr' => '<p>a</p>', 'en' => ''], WordPressContent::splitLanguages('[:fr]<p>a</p>[:]'));
    }

    public function testCms09AddsParagraphsLikeTheClassicEditor(): void
    {
        self::assertSame("<p>Premier<br>\nligne 2</p>\n<p>Second</p>", WordPressContent::autop("Premier\nligne 2\n\nSecond"));
        self::assertSame("<p>Texte</p>\n<ul>\n<li>a</li>\n</ul>\n<p>Fin</p>", WordPressContent::autop("Texte\n<ul><li>a</li></ul>\nFin"), 'les blocs ne sont pas enveloppés');
        self::assertSame('<h2>Titre</h2>', WordPressContent::autop('<h2>Titre</h2>'));
    }

    public function testCms09ReportsShortcodesAndReadsGalleries(): void
    {
        self::assertSame(['gallery', 'ninja_form'], WordPressContent::shortcodes('a [gallery ids="1,2"] b [ninja_form id=19] [gallery]'));
        self::assertSame([12, 13, 14], WordPressContent::galleryIds('[gallery columns="3" ids="12, 13,14"]'));
    }

    public function testCms09BuildsWordPressPermalinks(): void
    {
        $post = ['ID' => 123, 'post_name' => 'finale', 'post_date' => '2024-06-02 10:00:00'];

        self::assertSame('/2024/06/finale/', WordPressContent::permalink('/%year%/%monthnum%/%postname%/', $post));
        self::assertSame('/finale/', WordPressContent::permalink('/%postname%/', $post));
        self::assertSame('/?p=123', WordPressContent::permalink('', $post));
    }

    public function testQP48MapsNinjaFormsFieldTypes(): void
    {
        self::assertSame('text', WordPressContent::ninjaFieldType('textbox'));
        self::assertSame('select', WordPressContent::ninjaFieldType('listselect'));
        self::assertSame('checkbox', WordPressContent::ninjaFieldType('listcheckbox'));
        self::assertNull(WordPressContent::ninjaFieldType('submit'));
        self::assertNull(WordPressContent::ninjaFieldType('html'));
    }

    public function testCms09UploadsAreFoundWhateverTheWordPressDirectory(): void
    {
        $pattern = WordPressContent::uploadsPattern('https://www.kayak-polo.info');
        $html = '<img src="https://www.kayak-polo.info/wordpress/wp-content/uploads/2024/06/a.jpg"> '
            . '<img src="//kayak-polo.info/wp-content/uploads/2024/06/b.jpg"> <a href="/wordpress/wp-content/uploads/c.pdf">c</a> '
            . '<img src="https://autre.example/wp-content/uploads/d.jpg"> <a href="/media/content/e.jpg">e</a>';
        preg_match_all($pattern, $html, $matches);

        self::assertSame(['2024/06/a.jpg', '2024/06/b.jpg', 'c.pdf'], $matches[1], 'autre site et médiathèque ignorés');
    }

    public function testCms09WordPressCategoriesAreMatchedByMapThenByName(): void
    {
        $ours = [
            ['slug' => 'equipes-de-france', 'label_fr' => 'Équipes de France'],
            ['slug' => 'competitions-nationales', 'label_fr' => 'Compétitions nationales'],
            ['slug' => 'reglements-vie-federale', 'label_fr' => 'Règlements et vie fédérale'],
        ];

        self::assertSame('equipes-de-france', WordPressContent::categoryFor(['name' => 'Equipes de France', 'slug' => 'edf'], $ours, []));
        self::assertSame('competitions-nationales', WordPressContent::categoryFor(['name' => '[:fr]Nationales[:en]National[:]', 'slug' => 'competitions-nationales'], $ours, []), 'par le slug WordPress');
        self::assertSame('reglements-vie-federale', WordPressContent::categoryFor(['name' => 'Divers', 'slug' => 'divers'], $ours, ['divers' => 'reglements-vie-federale']));
        self::assertNull(WordPressContent::categoryFor(['name' => 'Divers', 'slug' => 'divers'], $ours, []));
        self::assertTrue(WordPressContent::isDefaultCategory(['name' => 'Non classé', 'slug' => 'non-classe']));
        self::assertTrue(WordPressContent::isDefaultCategory(['name' => 'Uncategorized', 'slug' => 'uncategorized']));
    }

    public function testCms15TakesTheFirstImageOutOfTheBody(): void
    {
        self::assertSame(
            ['/media/content/a.jpg', '<p>Texte <a href="/x">lien</a></p><p>Fin</p>'],
            WordPressContent::extractImage('<p>Texte <img src="/media/content/a.jpg" alt="A"> <a href="/x">lien</a></p><p>Fin</p>'),
            'le paragraphe garde son texte',
        );
        self::assertSame(
            ['/media/content/a.jpg', '<h2>Titre</h2><p><img src="/media/content/b.jpg" alt=""></p>'],
            WordPressContent::extractImage('<h2>Titre</h2><figure><a href="/media/content/a.jpg"><img src="/media/content/a.jpg" alt=""></a><figcaption>Légende</figcaption></figure><p><img src="/media/content/b.jpg" alt=""></p>'),
            'lien et légende partent avec l\'image ; la seconde reste',
        );
        self::assertSame(['/media/content/a.jpg', '<p>Fin</p>'], WordPressContent::extractImage("<p>\n<img src=\"/media/content/a.jpg\"><br>\n</p><p>Fin</p>"), 'paragraphe vidé retiré');
        self::assertSame([null, '<p>Sans image</p>'], WordPressContent::extractImage('<p>Sans image</p>'));
    }

    public function testCms15RemovesTheSameImageFromTheOtherLanguage(): void
    {
        self::assertSame(
            ['/media/content/a.jpg', '<p><img src="/media/content/b.jpg"></p>'],
            WordPressContent::extractImage('<p><img src="/media/content/b.jpg"></p><p><img src="/media/content/a.jpg"></p>', '/media/content/a.jpg'),
        );
        self::assertSame([null, '<p><img src="/media/content/b.jpg"></p>'], WordPressContent::extractImage('<p><img src="/media/content/b.jpg"></p>', '/media/content/a.jpg'));
    }

    public function testUploadsUrlFollowsTheWordPressSettings(): void
    {
        self::assertSame('https://cdn.example.org/media/', WordPressContent::uploadsUrl(['upload_url_path' => 'https://cdn.example.org/media', 'siteurl' => 'https://x.org'], 'https://y.org'));
        self::assertSame('https://www.kayak-polo.info/wordpress/wp-content/uploads/', WordPressContent::uploadsUrl(['siteurl' => 'https://www.kayak-polo.info/wordpress/', 'upload_url_path' => ' '], 'https://y.org'));
        self::assertSame('https://y.org/wp-content/uploads/', WordPressContent::uploadsUrl([], 'https://y.org/'), 'sans réglage : adresse du site');
    }
}
