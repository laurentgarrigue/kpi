<?php

namespace App\Tests\Unit\Pdf;

use App\Pdf\GotenbergClient;
use App\Pdf\PdfRenderingFailed;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** FEATURE_MEDAL_SHARING.md § 11.3: a medal card is a JPEG screenshot of an HTML page by Gotenberg's Chromium. */
final class GotenbergScreenshotTest extends TestCase
{
    public function testAScreenshotIsAJpegOfTheExactSizeOfTheFormat(): void
    {
        $sent = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $body = '';
            while (($chunk = ($options['body'])(8192)) !== '') {
                $body .= $chunk;
            }
            $sent = ['method' => $method, 'url' => $url, 'body' => $body];

            return new MockResponse('JPEG');
        });

        $jpeg = (new GotenbergClient($client, 'http://gotenberg:3000/', 'user', 'secret'))
            ->screenshot('<html></html>', ['agencyfb.ttf' => 'font'], 1080, 1920, 3.5);

        self::assertSame('JPEG', $jpeg);
        self::assertSame(['POST', 'http://gotenberg:3000/forms/chromium/screenshot/html'], [$sent['method'], $sent['url']]);
        foreach (['width' => '1080', 'height' => '1920', 'clip' => 'true', 'format' => 'jpeg', 'quality' => '88'] as $field => $value) {
            self::assertMatchesRegularExpression("/name=\"$field\"\\r\\n(?:[^\\r\\n]+\\r\\n)*\\r\\n$value\\r\\n/", $sent['body'], "field $field");
        }
        self::assertStringContainsString('filename="index.html"', $sent['body']);
        self::assertStringContainsString('filename="agencyfb.ttf"', $sent['body']);
    }

    public function testAnErrorOfGotenbergIsARenderingFailure(): void
    {
        $client = new MockHttpClient(new MockResponse('busy', ['http_code' => 503]));

        $this->expectException(PdfRenderingFailed::class);
        (new GotenbergClient($client, 'http://gotenberg:3000', null, null))->screenshot('<html></html>', [], 1200, 630, 3.5);
    }
}
