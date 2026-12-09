<?php

declare(strict_types=1);

namespace ScrapeUnblocker\Tests;

use PHPUnit\Framework\TestCase;
use ScrapeUnblocker\CapturedPage;
use ScrapeUnblocker\Client;
use ScrapeUnblocker\Exception\ApiException;
use ScrapeUnblocker\Exception\AuthenticationException;
use ScrapeUnblocker\Exception\BlockedException;
use ScrapeUnblocker\Exception\BrowserTimeoutException;
use ScrapeUnblocker\Exception\BudgetExceededException;
use ScrapeUnblocker\Exception\CreditLimitExceededException;
use ScrapeUnblocker\Exception\InvalidRequestException;
use ScrapeUnblocker\Exception\NoDataExtractedException;
use ScrapeUnblocker\Exception\NoSubscriptionException;
use ScrapeUnblocker\Exception\NotFoundException;
use ScrapeUnblocker\Exception\PaymentFailedException;
use ScrapeUnblocker\Exception\PaymentRequiredException;
use ScrapeUnblocker\Exception\QuotaExceededException;
use ScrapeUnblocker\Exception\RateLimitException;
use ScrapeUnblocker\Exception\ScrapeUnblockerException;
use ScrapeUnblocker\Exception\ServerException;
use ScrapeUnblocker\Exception\TargetNotFoundException;
use ScrapeUnblocker\Exception\UnsupportedContentException;
use ScrapeUnblocker\Exception\UpstreamOutageException;
use ScrapeUnblocker\Exception\ValidationException;
use ScrapeUnblocker\PageResult;
use ScrapeUnblocker\PageWithHeaders;
use ScrapeUnblocker\ParsedPage;
use ScrapeUnblocker\Screenshot;

final class ClientTest extends TestCase
{
    /** @var list<string> */
    private array $urls = [];

    private function client(array $queue, array $options = []): Client
    {
        $this->urls = [];
        $transport = function (string $url, array $headers) use (&$queue): array {
            $this->urls[] = $url;
            $this->lastHeaders = $headers;
            return array_shift($queue);
        };

        return new Client('test-key', ['transport' => $transport] + $options);
    }

    /** @var list<string> */
    private array $lastHeaders = [];

    public function testThrowsWithoutApiKey(): void
    {
        putenv('SCRAPEUNBLOCKER_KEY');
        $this->expectException(ScrapeUnblockerException::class);
        new Client();
    }

    public function testReadsApiKeyFromEnv(): void
    {
        putenv('SCRAPEUNBLOCKER_KEY=from-env');
        $client = new Client(null, ['transport' => fn () => ['status' => 200, 'body' => 'ok']]);
        $this->assertSame('ok', $client->getPageSource('https://example.com'));
        putenv('SCRAPEUNBLOCKER_KEY');
    }

    public function testGetPageSourceReturnsHtml(): void
    {
        $client = $this->client([['status' => 200, 'body' => '<html>hi</html>']]);
        $html = $client->getPageSource('https://example.com', ['proxy_country' => 'US']);

        $this->assertSame('<html>hi</html>', $html);
        $this->assertStringContainsString('/getPageSource', $this->urls[0]);
        $this->assertStringContainsString('proxy_country=US', $this->urls[0]);
        $this->assertContains('x-scrapeunblocker-key: test-key', $this->lastHeaders);
    }

    public function testOmitsNullParams(): void
    {
        $client = $this->client([['status' => 200, 'body' => 'ok']]);
        $client->getPageSource('https://example.com');
        $this->assertStringNotContainsString('proxy_country', $this->urls[0]);
        $this->assertStringNotContainsString('time_sleep', $this->urls[0]);
    }

    public function testGetPageSourceEncodesStepsAsJson(): void
    {
        $client = $this->client([['status' => 200, 'body' => '<html>done</html>']]);
        $html = $client->getPageSource('https://example.com', [
            'steps' => [
                ['action' => 'type', 'selector' => '#q', 'value' => 'laptops'],
                ['action' => 'click', 'selector' => 'button[type=submit]'],
                ['action' => 'wait_for', 'selector' => '.results'],
            ],
        ]);

        $this->assertSame('<html>done</html>', $html);
        // steps must ride along as a single JSON-encoded query param.
        $query = parse_url($this->urls[0], PHP_URL_QUERY);
        parse_str((string) $query, $parsed);
        $this->assertArrayHasKey('steps', $parsed);
        $decoded = json_decode($parsed['steps'], true);
        $this->assertSame('type', $decoded[0]['action']);
        $this->assertSame('#q', $decoded[0]['selector']);
        $this->assertSame('wait_for', $decoded[2]['action']);
    }

    public function testGetPageSourceOmitsEmptySteps(): void
    {
        $client = $this->client([['status' => 200, 'body' => 'ok']]);
        $client->getPageSource('https://example.com', ['steps' => []]);
        $this->assertStringNotContainsString('steps', $this->urls[0]);
    }

    public function testListElementsReturnsParsedJson(): void
    {
        $payload = ['url' => 'https://example.com', 'count' => 2, 'elements' => ['a', 'b']];
        $client = $this->client([['status' => 200, 'body' => json_encode($payload)]]);
        $out = $client->listElements('https://example.com', [
            'steps' => [['action' => 'scroll', 'value' => 'bottom']],
        ]);

        $this->assertSame($payload, $out);
        $this->assertStringContainsString('/getPageSource', $this->urls[0]);
        $this->assertStringContainsString('list_elements=true', $this->urls[0]);
        $this->assertStringContainsString('steps=', $this->urls[0]);
    }

    public function testStepFailureSurfacesAsValidationException(): void
    {
        $body = json_encode([
            'error' => 'step_failed',
            'step_index' => 1,
            'action' => 'click',
            'reason' => 'selector not found',
            'selector' => 'button#missing',
            'html' => '<html></html>',
        ]);
        $client = $this->client([['status' => 422, 'body' => $body]], ['max_retries' => 0]);

        try {
            $client->getPageSource('https://example.com', [
                'steps' => [['action' => 'click', 'selector' => 'button#missing']],
            ]);
            $this->fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertSame($body, $e->body);
            $this->assertStringContainsString('step_failed', $e->body);
        }
    }

    private const MARKDOWN = "# A Light in the Attic\n\n| Price | £51.77 |\n| --- | --- |\n";

    /**
     * @return array<string,string>
     */
    private function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }

    public function testGetMarkdownSendsMarkdownAndReturnsTheText(): void
    {
        $client = $this->client([[
            'status' => 200,
            'body' => self::MARKDOWN,
            'headers' => ['content-type' => 'text/markdown; charset=utf-8'],
        ]]);
        $out = $client->getMarkdown('https://example.com/book', ['proxy_country' => 'US']);

        $this->assertSame(self::MARKDOWN, $out);
        $this->assertSame('/getPageSource', parse_url($this->urls[0], PHP_URL_PATH));
        $query = $this->query($this->urls[0]);
        $this->assertSame('https://example.com/book', $query['url']);
        $this->assertSame('true', $query['markdown']);
        $this->assertSame('US', $query['proxy_country']);
        // The API keeps only the main content by default, so true is never sent.
        $this->assertArrayNotHasKey('main_content_only', $query);
        // The other response formats cannot be combined with markdown.
        foreach (['parsed_data', 'get_cookies', 'list_elements'] as $other) {
            $this->assertArrayNotHasKey($other, $query);
        }
        $this->assertContains('x-scrapeunblocker-key: test-key', $this->lastHeaders);
    }

    public function testGetMarkdownSendsMainContentOnlyFalseOnlyWhenFalse(): void
    {
        $client = $this->client([
            ['status' => 200, 'body' => '# x'],
            ['status' => 200, 'body' => '# x'],
        ]);
        $client->getMarkdown('https://example.com', ['main_content_only' => false]);
        $client->getMarkdown('https://example.com', ['main_content_only' => true]);
        $first = $this->query($this->urls[0]);
        $second = $this->query($this->urls[1]);

        $this->assertSame('true', $first['markdown']);
        $this->assertSame('false', $first['main_content_only']);
        $this->assertArrayNotHasKey('main_content_only', $second);
    }

    public function testGetMarkdownPassesRenderOptionsAndSteps(): void
    {
        $client = $this->client([['status' => 200, 'body' => '# x']]);
        $steps = [['action' => 'click', 'selector' => '#more']];
        $client->getMarkdown('https://example.com', [
            'time_sleep' => 2,
            'method' => 'css',
            'value' => '.content',
            'method_timeout' => 10,
            'steps' => $steps,
        ]);
        $query = $this->query($this->urls[0]);

        $this->assertSame('2', $query['time_sleep']);
        $this->assertSame('css', $query['method']);
        $this->assertSame('.content', $query['value']);
        $this->assertSame('10', $query['method_timeout']);
        $this->assertSame($steps, json_decode($query['steps'], true));
    }

    public function testGetMarkdownTargetNotFoundCarriesTheMarkdownPage(): void
    {
        $client = $this->client([[
            'status' => 404,
            'body' => '# Not Found',
            'headers' => ['X-Origin-Status' => '404'],
        ]]);
        try {
            $client->getMarkdown('https://example.com/gone');
            $this->fail('expected TargetNotFoundException');
        } catch (TargetNotFoundException $e) {
            $this->assertSame(404, $e->originStatus);
            $this->assertSame('# Not Found', $e->html);
            $this->assertCount(1, $this->urls);
        }
    }

    public function testGetParsedReturnsParsedPage(): void
    {
        $payload = ['data' => ['page_type' => 'product', 'source' => 'schema.org', 'data' => ['price' => 10]]];
        $client = $this->client([['status' => 200, 'body' => json_encode($payload)]]);
        $result = $client->getParsed('https://example.com/p/1', ['refresh_rules' => true, 'rules_hint' => 'price missing']);

        $this->assertInstanceOf(ParsedPage::class, $result);
        $this->assertSame('product', $result->pageType);
        $this->assertSame(['price' => 10], $result->data);
        $this->assertTrue($result->dataExtracted);
        $this->assertNull($result->html);
        $this->assertNull($result->detail);
        $this->assertStringContainsString('parsed_data=true', $this->urls[0]);
        $this->assertStringContainsString('refresh_rules=true', $this->urls[0]);
    }

    public function testSerpTargetsSerpApi(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['organic' => []])]]);
        $out = $client->serp('hello world', ['pages_to_check' => 2]);

        $this->assertSame(['organic' => []], $out);
        $this->assertStringContainsString('/serpApi', $this->urls[0]);
        $this->assertStringContainsString('pages_to_check=2', $this->urls[0]);
        $this->assertStringNotContainsString('full_urls', $this->urls[0]);
        $this->assertStringNotContainsString('language', $this->urls[0]);
    }

    public function testSerpSendsLanguageOnlyWhenSet(): void
    {
        $client = $this->client([
            ['status' => 200, 'body' => json_encode(['organic' => [], 'language' => 'de'])],
            ['status' => 200, 'body' => json_encode(['organic' => []])],
        ]);
        $out = $client->serp('hello world', ['proxy_country' => 'DE', 'language' => 'de']);
        $client->serp('hello world');

        $this->assertSame('de', $out['language']);
        parse_str((string) parse_url($this->urls[0], PHP_URL_QUERY), $first);
        parse_str((string) parse_url($this->urls[1], PHP_URL_QUERY), $second);
        $this->assertSame('de', $first['language'] ?? null);
        $this->assertSame('DE', $first['proxy_country'] ?? null);
        $this->assertArrayNotHasKey('language', $second);
    }

    public function testSerpSendsFullUrlsOnlyWhenTrue(): void
    {
        $body = json_encode(['organic' => []]);
        $client = $this->client([['status' => 200, 'body' => $body], ['status' => 200, 'body' => $body]]);
        $client->serp('hello world', ['full_urls' => true]);
        $client->serp('hello world', ['full_urls' => false]);

        parse_str((string) parse_url($this->urls[0], PHP_URL_QUERY), $first);
        parse_str((string) parse_url($this->urls[1], PHP_URL_QUERY), $second);
        $this->assertSame('true', $first['full_urls'] ?? null);
        $this->assertArrayNotHasKey('full_urls', $second);
    }

    public function testGoogleLocalTargetsMapsEndpoint(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['results' => []])]]);
        $out = $client->googleLocal('coffee shops in chicago', ['proxy_country' => 'US', 'gl' => 'us']);

        $this->assertSame(['results' => []], $out);
        $this->assertStringContainsString('/maps/google-local', $this->urls[0]);
        $this->assertStringContainsString('keyword=coffee', $this->urls[0]);
        $this->assertStringContainsString('proxy_country=US', $this->urls[0]);
        $this->assertStringContainsString('gl=us', $this->urls[0]);
        $this->assertStringNotContainsString('pages=', $this->urls[0]);
    }

    public function testGoogleLocalSendsPages(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['results' => [], 'pagesFetched' => 3])]]);
        $out = $client->googleLocal('coffee shops in chicago', ['proxy_country' => 'US', 'pages' => 3]);

        $this->assertSame(3, $out['pagesFetched']);
        $this->assertStringContainsString('pages=3', $this->urls[0]);
        $this->assertStringContainsString('proxy_country=US', $this->urls[0]);
        $this->assertStringNotContainsString('gl=', $this->urls[0]);
    }

    public function testGoogleLensSendsTabAndFullUrls(): void
    {
        $client = $this->client([
            ['status' => 200, 'body' => json_encode(['exactMatches' => [], 'totalMatches' => 0])],
            ['status' => 200, 'body' => json_encode(['visualMatches' => []])],
        ]);
        $out = $client->googleLens('https://example.com/photo.jpg', ['tab' => 'exact', 'full_urls' => true]);
        $client->googleLens('https://example.com/photo.jpg');

        $this->assertSame([], $out['exactMatches']);
        $this->assertStringContainsString('/images/google-lens?', $this->urls[0]);
        $this->assertStringContainsString('tab=exact', $this->urls[0]);
        $this->assertStringContainsString('full_urls=true', $this->urls[0]);
        $this->assertStringNotContainsString('tab=', $this->urls[1]);
        $this->assertStringNotContainsString('full_urls=', $this->urls[1]);
    }

    public function testGoogleImagesTargetsImagesEndpoint(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['results' => []])]]);
        $out = $client->googleImages('golden retriever puppy', ['proxy_country' => 'US', 'gl' => 'us']);

        $this->assertSame(['results' => []], $out);
        $this->assertStringContainsString('/images/google-search', $this->urls[0]);
        $this->assertStringContainsString('q=golden', $this->urls[0]);
        $this->assertStringContainsString('proxy_country=US', $this->urls[0]);
        $this->assertStringContainsString('gl=us', $this->urls[0]);
        $this->assertStringNotContainsString('max_results=', $this->urls[0]);
    }

    public function testGoogleImagesSendsPages(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['results' => [], 'pagesFetched' => 3])]]);
        $out = $client->googleImages('golden retriever puppy', ['proxy_country' => 'DE', 'pages' => 3]);

        $this->assertSame(3, $out['pagesFetched']);
        $this->assertStringContainsString('pages=3', $this->urls[0]);
        $this->assertStringContainsString('proxy_country=DE', $this->urls[0]);
        $this->assertStringNotContainsString('gl=', $this->urls[0]);
    }

    public function testGoogleImagesSendsTimeRange(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['results' => []])]]);
        $client->googleImages('eiffel tower', ['proxy_country' => 'US', 'time_range' => 'day']);

        $this->assertStringContainsString('time_range=day', $this->urls[0]);
        $this->assertStringNotContainsString('date_from=', $this->urls[0]);
        $this->assertStringNotContainsString('date_to=', $this->urls[0]);
    }

    public function testGoogleImagesSendsDateWindow(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['results' => []])]]);
        $client->googleImages('eiffel tower', ['date_from' => '2026-10-01', 'date_to' => '2026-10-07']);

        $this->assertStringContainsString('date_from=2026-10-01', $this->urls[0]);
        $this->assertStringContainsString('date_to=2026-10-07', $this->urls[0]);
        $this->assertStringNotContainsString('time_range=', $this->urls[0]);
    }

    public function testMetaAdLibraryTargetsAdsEndpoint(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['results' => []])]]);
        $out = $client->metaAdLibrary('Nike', ['country' => 'US']);

        $this->assertSame(['results' => []], $out);
        $this->assertStringContainsString('/ads/meta-ad-library', $this->urls[0]);
        $this->assertStringContainsString('advertiser=Nike', $this->urls[0]);
        $this->assertStringContainsString('country=US', $this->urls[0]);
    }

    public function testOopbuySearchTargetsGoodsEndpoint(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['results' => []])]]);
        $out = $client->oopbuySearch('running shoes', ['channel' => 'taobao', 'page' => 2, 'page_size' => 40, 'sort' => 'price_asc']);

        $this->assertSame(['results' => []], $out);
        $this->assertStringContainsString('/goods/oopbuy-search', $this->urls[0]);
        $this->assertStringContainsString('keyword=running', $this->urls[0]);
        $this->assertStringContainsString('channel=taobao', $this->urls[0]);
        $this->assertStringContainsString('page=2', $this->urls[0]);
        $this->assertStringContainsString('page_size=40', $this->urls[0]);
        $this->assertStringContainsString('sort=price_asc', $this->urls[0]);
    }

    public function testEbaySearchTargetsMarketplaceEndpoint(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['results' => [], 'exactMatches' => true])]]);
        $out = $client->ebaySearch('iphone 13', [
            'marketplace' => 'ebay.de',
            'condition' => 'used',
            'sort' => 'newly_listed',
            'min_price' => 100,
            'max_price' => 300,
        ]);

        $this->assertSame(['results' => [], 'exactMatches' => true], $out);
        $this->assertStringContainsString('/marketplace/ebay-search', $this->urls[0]);
        $this->assertStringContainsString('keyword=iphone', $this->urls[0]);
        $this->assertStringContainsString('marketplace=ebay.de', $this->urls[0]);
        $this->assertStringContainsString('condition=used', $this->urls[0]);
        $this->assertStringContainsString('sort=newly_listed', $this->urls[0]);
        $this->assertStringContainsString('min_price=100', $this->urls[0]);
        $this->assertStringContainsString('max_price=300', $this->urls[0]);
        // Unset optional filters must not be sent at all.
        $this->assertStringNotContainsString('seller=', $this->urls[0]);
        $this->assertStringNotContainsString('free_shipping=', $this->urls[0]);
    }

    public function testAmazonProductTargetsMarketplaceEndpoint(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['asin' => 'B0BSHF7WHW', 'price' => 49.99])]]);
        $out = $client->amazonProduct(['asin' => 'B0BSHF7WHW', 'marketplace' => 'amazon.com']);

        $this->assertSame(['asin' => 'B0BSHF7WHW', 'price' => 49.99], $out);
        $this->assertStringContainsString('/marketplace/amazon-product', $this->urls[0]);
        $this->assertStringContainsString('asin=B0BSHF7WHW', $this->urls[0]);
        $this->assertStringContainsString('marketplace=amazon.com', $this->urls[0]);
        // Unset optional params must not be sent at all.
        $this->assertStringNotContainsString('url=', $this->urls[0]);
        $this->assertStringNotContainsString('proxy_country=', $this->urls[0]);
    }

    public function testAmazonSearchTargetsMarketplaceEndpoint(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['results' => [], 'resultsCollected' => 0])]]);
        $out = $client->amazonSearch('wireless headphones', [
            'marketplace' => 'amazon.de',
            'sort' => 'price_asc',
            'min_price' => 50,
            'max_price' => 200,
        ]);

        $this->assertSame(['results' => [], 'resultsCollected' => 0], $out);
        $this->assertStringContainsString('/marketplace/amazon-search', $this->urls[0]);
        $this->assertStringContainsString('keyword=wireless', $this->urls[0]);
        $this->assertStringContainsString('marketplace=amazon.de', $this->urls[0]);
        $this->assertStringContainsString('sort=price_asc', $this->urls[0]);
        $this->assertStringContainsString('min_price=50', $this->urls[0]);
        $this->assertStringContainsString('max_price=200', $this->urls[0]);
    }

    public function testGetImageReturnsBytes(): void
    {
        $client = $this->client([['status' => 200, 'body' => "\x89PNG"]]);
        $this->assertSame("\x89PNG", $client->getImage('https://example.com/x.png'));
    }

    public function testGetImageDeadImageThrowsTargetNotFound(): void
    {
        $client = $this->client([['status' => 404, 'body' => '', 'headers' => ['X-Origin-Status' => '404']]]);
        try {
            $client->getImage('https://example.com/gone.jpg');
            $this->fail('expected TargetNotFoundException');
        } catch (TargetNotFoundException $e) {
            $this->assertSame(404, $e->originStatus);
        }
    }

    public function testGetImagePageUrlThrowsUnsupportedContent(): void
    {
        $client = $this->client([['status' => 415, 'body' => 'The URL returned text/html, not an image.']]);
        $this->expectException(UnsupportedContentException::class);
        $client->getImage('https://example.com/product/1');
    }

    public function testSkyscannerFlights(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['itineraries' => []])]]);
        $out = $client->skyscanner->flights(['origin' => 'London', 'dest' => 'Paris']);

        $this->assertSame(['itineraries' => []], $out);
        $this->assertStringContainsString('/flights/skyscanner-quotes', $this->urls[0]);
        $this->assertStringContainsString('origin=London', $this->urls[0]);
    }

    public function testSouthwestFlights(): void
    {
        $client = $this->client([['status' => 200, 'body' => json_encode(['fares' => []])]]);
        $out = $client->southwest->flights(['origin' => 'DAL', 'dest' => 'HOU']);

        $this->assertSame(['fares' => []], $out);
        $this->assertStringContainsString('/flights/southwest-quotes', $this->urls[0]);
        $this->assertStringContainsString('origin=DAL', $this->urls[0]);
    }

    /**
     * @dataProvider errorProvider
     */
    public function testErrorMapping(int $status, string $exceptionClass): void
    {
        $client = $this->client([['status' => $status, 'body' => 'nope']], ['max_retries' => 0]);
        $this->expectException($exceptionClass);
        $client->getPageSource('https://example.com');
    }

    public static function errorProvider(): array
    {
        return [
            [400, InvalidRequestException::class],
            [401, AuthenticationException::class],
            [402, PaymentRequiredException::class],
            [403, BlockedException::class],
            [404, NotFoundException::class],
            [408, BrowserTimeoutException::class],
            [415, UnsupportedContentException::class],
            [422, ValidationException::class],
            [429, RateLimitException::class],
            [503, UpstreamOutageException::class],
            [418, ApiException::class],
        ];
    }

    /**
     * @dataProvider billingBodyProvider
     */
    public function testBillingErrorSubclassFromBody(string $body, string $exceptionClass): void
    {
        $client = $this->client([['status' => 402, 'body' => $body]], ['max_retries' => 0]);

        try {
            $client->getPageSource('https://example.com');
            $this->fail('Expected a billing exception');
        } catch (PaymentRequiredException $e) {
            $this->assertInstanceOf($exceptionClass, $e);
            $this->assertSame(402, $e->statusCode);
            $this->assertSame($body, $e->body);
        }
    }

    public static function billingBodyProvider(): array
    {
        return [
            ["Quota exceeded\n", QuotaExceededException::class],
            ["Credit limit exceeded\n", CreditLimitExceededException::class],
            ["User set budget exceeded\n", BudgetExceededException::class],
            ["Payment failed - update payment method\n", PaymentFailedException::class],
            ['something new we do not know yet', PaymentRequiredException::class],
        ];
    }

    /**
     * @dataProvider authBodyProvider
     */
    public function testAuthErrorSubclassFromBody(string $body, string $exceptionClass): void
    {
        $client = $this->client([['status' => 401, 'body' => $body]], ['max_retries' => 0]);

        try {
            $client->getPageSource('https://example.com');
            $this->fail('Expected an authentication exception');
        } catch (AuthenticationException $e) {
            $this->assertInstanceOf($exceptionClass, $e);
            $this->assertSame(401, $e->statusCode);
        }
    }

    public static function authBodyProvider(): array
    {
        return [
            ["No valid subscription\n", NoSubscriptionException::class],
            ["Unauthorized\n", AuthenticationException::class],
        ];
    }

    /** @return list<array{int}> */
    public static function targetStatuses(): array
    {
        return [[404], [410]];
    }

    /**
     * @dataProvider targetStatuses
     */
    public function testTargetNotFoundThrowsWithThePage(int $status): void
    {
        $client = $this->client([[
            'status' => $status,
            'body' => '<html><h1>Not Found</h1></html>',
            'headers' => ['X-Origin-Status' => (string) $status, 'X-Destination-URL' => 'https://example.com/gone'],
        ]]);
        try {
            $client->getPageSource('https://example.com/gone');
            $this->fail('expected TargetNotFoundException');
        } catch (TargetNotFoundException $e) {
            $this->assertInstanceOf(NotFoundException::class, $e);
            $this->assertSame($status, $e->statusCode);
            $this->assertSame($status, $e->originStatus);
            $this->assertSame('<html><h1>Not Found</h1></html>', $e->html);
            $this->assertSame('https://example.com/gone', $e->destinationUrl);
            $this->assertStringContainsString('billed', $e->getMessage());
            // Never retried: the target's answer will not change.
            $this->assertCount(1, $this->urls);
        }
    }

    public function testTargetNotFoundWithCookiesExposesTheHtml(): void
    {
        $body = json_encode(['html' => '<html>gone</html>', 'cookies' => [], 'proxy_address' => 'direct']);
        $client = $this->client([['status' => 404, 'body' => $body, 'headers' => ['x-origin-status' => '404']]]);
        try {
            $client->getPageWithCookies('https://example.com/gone');
            $this->fail('expected TargetNotFoundException');
        } catch (TargetNotFoundException $e) {
            $this->assertSame('<html>gone</html>', $e->html);
            $this->assertSame($body, $e->body);
        }
    }

    public function testTargetNotFoundWithParsedDataHasNoHtml(): void
    {
        $body = json_encode(['data' => ['page_type' => 'not_found', 'data' => new \stdClass()]]);
        $client = $this->client([['status' => 404, 'body' => $body, 'headers' => ['X-Origin-Status' => '404']]]);
        try {
            $client->getParsed('https://example.com/gone');
            $this->fail('expected TargetNotFoundException');
        } catch (TargetNotFoundException $e) {
            // The body is parsed-data JSON, not the target's page.
            $this->assertNull($e->html);
            $this->assertSame($body, $e->body);
            $this->assertSame(404, $e->originStatus);
        }
    }

    public function testNoStructuredDataReturnsThePageWithDataExtractedFalse(): void
    {
        $payload = [
            'data' => ['page_type' => 'unknown', 'data' => []],
            'data_extracted' => false,
            'detail' => 'The page was rendered, but no structured data could be extracted from it. '
                . 'The rendered HTML is in `html`.',
            'html' => '<html><body>hello</body></html>',
        ];
        $client = $this->client([['status' => 200, 'body' => json_encode($payload)]]);
        $result = $client->getParsed('https://example.com');

        $this->assertFalse($result->dataExtracted);
        $this->assertSame('unknown', $result->pageType);
        $this->assertSame([], $result->data);
        $this->assertSame('<html><body>hello</body></html>', $result->html);
        $this->assertStringStartsWith('The page was rendered', (string) $result->detail);
        $this->assertCount(1, $this->urls);
    }

    public function testLegacyNoDataExtracted422StillMapsToTypedException(): void
    {
        $body = json_encode([
            'error' => 'no_data_extracted',
            'detail' => 'The page was rendered, but no structured data could be extracted from it. '
                . 'Not billed. Call without parsed_data to get the HTML.',
        ]);
        $client = $this->client([['status' => 422, 'body' => $body]]);
        try {
            $client->getParsed('https://example.com');
            $this->fail('expected NoDataExtractedException');
        } catch (NoDataExtractedException $e) {
            $this->assertInstanceOf(ValidationException::class, $e);
            $this->assertSame(422, $e->statusCode);
            $this->assertStringContainsString('Not billed', $e->getMessage());
            $this->assertStringStartsWith('The page was rendered', (string) $e->detail);
            // Never retried: the same page yields the same result.
            $this->assertCount(1, $this->urls);
        }
    }

    public function testLegacyNoDataExtractedWithoutDetailStillSaysNotBilled(): void
    {
        $client = $this->client([['status' => 422, 'body' => json_encode(['error' => 'no_data_extracted'])]]);
        try {
            $client->getParsed('https://example.com');
            $this->fail('expected NoDataExtractedException');
        } catch (NoDataExtractedException $e) {
            $this->assertStringContainsString('Not billed', $e->getMessage());
            $this->assertNull($e->detail);
        }
    }

    public function testPlain422StaysValidationException(): void
    {
        $client = $this->client([['status' => 422, 'body' => json_encode(['detail' => [['loc' => ['query', 'url']]]])]]);
        try {
            $client->getPageSource('https://example.com');
            $this->fail('expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertNotInstanceOf(NoDataExtractedException::class, $e);
        }
    }

    public function testApi404WithoutOriginStatusStaysNotFound(): void
    {
        $client = $this->client([['status' => 404, 'body' => 'nope']]);
        try {
            $client->getPageSource('https://example.com');
            $this->fail('expected NotFoundException');
        } catch (NotFoundException $e) {
            $this->assertNotInstanceOf(TargetNotFoundException::class, $e);
        }
    }

    public function testLegacy200WithOriginStatusReturnsThePage(): void
    {
        $client = $this->client([['status' => 200, 'body' => '<html>gone</html>', 'headers' => ['x-origin-status' => '404']]]);
        $this->assertSame('<html>gone</html>', $client->getPageSource('https://example.com/gone'));
    }

    /**
     * These clear when the key or billing state changes, never on a retry.
     *
     * @dataProvider nonRetryableProvider
     */
    public function testAuthAndBillingErrorsAreNotRetried(int $status): void
    {
        $client = $this->client([['status' => $status, 'body' => 'Quota exceeded']], ['max_retries' => 3]);

        try {
            $client->getPageSource('https://example.com');
            $this->fail('Expected an API exception');
        } catch (ApiException) {
            $this->assertCount(1, $this->urls);
        }
    }

    public static function nonRetryableProvider(): array
    {
        return [[401], [402]];
    }

    public function testRetriesThenSucceeds(): void
    {
        $client = $this->client([
            ['status' => 503, 'body' => 'outage'],
            ['status' => 200, 'body' => 'recovered'],
        ], ['max_retries' => 2]);

        $this->assertSame('recovered', $client->getPageSource('https://example.com'));
        $this->assertCount(2, $this->urls);
    }
    public function testTikTokPluginEndpoints(): void
    {
        $client = $this->client([
            ['status' => 200, 'body' => json_encode(['username' => 'nasa', 'videos' => []])],
            ['status' => 200, 'body' => json_encode(['id' => '7665075736742530317'])],
            ['status' => 200, 'body' => json_encode(['hashtag' => 'nasa', 'videos' => []])],
        ]);
        $profile = $client->tiktokProfile('nasa', ['max_videos' => 5, 'video_details' => false]);
        $video = $client->tiktokVideo('7665075736742530317', ['include_transcript' => true, 'transcript_language' => 'eng']);
        $tag = $client->tiktokHashtag('#nasa', ['max_videos' => 0]);

        $this->assertSame('nasa', $profile['username']);
        $this->assertSame('7665075736742530317', $video['id']);
        $this->assertSame('nasa', $tag['hashtag']);
        $this->assertStringContainsString('/social/tiktok-profile', $this->urls[0]);
        $this->assertStringContainsString('username=nasa', $this->urls[0]);
        $this->assertStringContainsString('max_videos=5', $this->urls[0]);
        $this->assertStringContainsString('video_details=false', $this->urls[0]);
        $this->assertStringContainsString('/social/tiktok-video', $this->urls[1]);
        $this->assertStringContainsString('include_transcript=true', $this->urls[1]);
        $this->assertStringContainsString('transcript_language=eng', $this->urls[1]);
        $this->assertStringContainsString('/social/tiktok-hashtag', $this->urls[2]);
        $this->assertStringContainsString('hashtag=%23nasa', $this->urls[2]);
        $this->assertStringContainsString('max_videos=0', $this->urls[2]);
        $this->assertStringNotContainsString('video_details=', $this->urls[2]);
    }

    public function testTikTokSearchAndComments(): void
    {
        $client = $this->client([
            ['status' => 200, 'body' => json_encode(['query' => 'space', 'results' => []])],
            ['status' => 200, 'body' => json_encode(['videoId' => '1', 'comments' => []])],
        ]);
        $this->assertSame('space', $client->tiktokSearch('space', ['max_results' => 30, 'proxy_country' => 'US'])['query']);
        $this->assertSame('1', $client->tiktokComments('7665075736742530317', ['max_comments' => 100])['videoId']);
        $this->assertStringContainsString('/social/tiktok-search', $this->urls[0]);
        $this->assertStringContainsString('query=space', $this->urls[0]);
        $this->assertStringContainsString('max_results=30', $this->urls[0]);
        $this->assertStringContainsString('/social/tiktok-comments', $this->urls[1]);
        $this->assertStringContainsString('max_comments=100', $this->urls[1]);
    }

    public function testTemuMethodsKeptForCompatibility(): void
    {
        $client = $this->client([
            ['status' => 200, 'body' => json_encode(['urls' => []])],
            ['status' => 200, 'body' => json_encode(['name' => 'Toy'])],
        ]);
        $productUrl = 'https://www.temu.com/xyz-g-601099512345678.html';
        $this->assertSame(['urls' => []], $client->temuSearch('kids toys', ['limit' => 10, 'sort' => 'best_selling']));
        $this->assertSame(['name' => 'Toy'], $client->temuProduct($productUrl));
        $this->assertStringStartsWith('https://api.scrapeunblocker.com/goods/temu-search?', $this->urls[0]);
        $this->assertSame(['keyword' => 'kids toys', 'limit' => '10', 'sort' => 'best_selling'], $this->query($this->urls[0]));
        $this->assertStringStartsWith('https://api.scrapeunblocker.com/goods/temu-product?', $this->urls[1]);
        $this->assertSame(['url' => $productUrl], $this->query($this->urls[1]));
    }


    public function testGetPageWithXhrReturnsTheCapturedCalls(): void
    {
        $payload = [
            'html' => '<html>results</html>',
            'xhr' => [
                ['url' => 'https://api.example.com/v2/items?page=1', 'method' => 'GET', 'status' => 200,
                    'content_type' => 'application/json', 'body' => '{"items":[1,2]}'],
                ['url' => 'https://api.example.com/v2/items?page=2', 'method' => 'GET', 'status' => 403,
                    'content_type' => null, 'body' => null, 'body_omitted' => 'binary'],
            ],
            'xhr_truncated' => false,
            'proxy' => 'us',
        ];
        $client = $this->client([['status' => 200, 'body' => json_encode($payload)]]);
        $steps = [['action' => 'click', 'selector' => '#more']];
        $page = $client->getPageWithXhr('https://example.com/search', '/v2/items', [
            'steps' => $steps,
            'proxy_country' => 'us',
        ]);

        $this->assertSame('<html>results</html>', $page->html);
        $this->assertSame('us', $page->proxy);
        $this->assertFalse($page->xhrTruncated);
        $this->assertCount(2, $page->xhr);
        $this->assertSame(['items' => [1, 2]], $page->xhr[0]->json());
        $this->assertSame('application/json', $page->xhr[0]->contentType);
        $this->assertNull($page->xhr[1]->body);
        $this->assertSame('binary', $page->xhr[1]->bodyOmitted);
        parse_str((string) parse_url($this->urls[0], PHP_URL_QUERY), $query);
        $this->assertSame('/v2/items', $query['capture_xhr']);
        $this->assertSame($steps, json_decode($query['steps'], true));
        $this->assertArrayNotHasKey('get_cookies', $query);
        $this->expectException(\JsonException::class);
        $page->xhr[1]->json();
    }

    /**
     * @return array<string,mixed>
     */
    private function headersPage(array $overrides = []): array
    {
        return $overrides + [
            'html' => '<!DOCTYPE html><html>hi</html>',
            'status_code' => 200,
            'final_url' => 'https://www.example.com/',
            'headers' => [
                'content-type' => 'text/html',
                'set-cookie' => ['a=1; Path=/', 'b=2'],
                'vary' => 'Accept, Cookie',
            ],
            'request_headers' => ['user-agent' => 'Mozilla/5.0', 'accept' => 'text/html'],
            'proxy' => 'us',
        ];
    }

    public function testGetPageWithHeadersReturnsStatusUrlAndHeaders(): void
    {
        $payload = $this->headersPage();
        $client = $this->client([['status' => 200, 'body' => json_encode($payload)]]);
        $page = $client->getPageWithHeaders('https://example.com', ['proxy_country' => 'US', 'time_sleep' => 2]);

        $this->assertInstanceOf(PageWithHeaders::class, $page);
        $this->assertSame('<!DOCTYPE html><html>hi</html>', $page->html);
        $this->assertSame(200, $page->statusCode);
        $this->assertSame('https://www.example.com/', $page->finalUrl);
        $this->assertSame('text/html', $page->headers['content-type']);
        $this->assertSame(['a=1; Path=/', 'b=2'], $page->headers['set-cookie']);
        $this->assertSame('Accept, Cookie', $page->headers['vary']);
        $this->assertSame(['user-agent' => 'Mozilla/5.0', 'accept' => 'text/html'], $page->requestHeaders);
        $this->assertSame('us', $page->proxy);
        $this->assertNull($page->cookies);
        $this->assertSame($payload, $page->raw);
        $this->assertSame('/getPageSource', parse_url($this->urls[0], PHP_URL_PATH));
        $query = $this->query($this->urls[0]);
        $this->assertSame('https://example.com', $query['url']);
        $this->assertSame('true', $query['get_headers']);
        $this->assertSame('US', $query['proxy_country']);
        $this->assertSame('2', $query['time_sleep']);
        foreach (['get_cookies', 'parsed_data', 'markdown', 'list_elements', 'capture_xhr'] as $other) {
            $this->assertArrayNotHasKey($other, $query);
        }
    }

    public function testGetPageWithHeadersSendsGetCookiesOnlyWhenAsked(): void
    {
        $cookies = [['name' => 'a', 'value' => '1', 'domain' => '.example.com']];
        $client = $this->client([['status' => 200, 'body' => json_encode($this->headersPage(['cookies' => $cookies]))]]);
        $page = $client->getPageWithHeaders('https://example.com', ['get_cookies' => true]);

        $this->assertSame($cookies, $page->cookies);
        $this->assertSame(['a=1; Path=/', 'b=2'], $page->headers['set-cookie']);
        $query = $this->query($this->urls[0]);
        $this->assertSame('true', $query['get_headers']);
        $this->assertSame('true', $query['get_cookies']);
    }

    public function testGetPageWithHeadersKeepsUnobservedFieldsNull(): void
    {
        $payload = ['html' => '<html>hi</html>', 'status_code' => null, 'final_url' => null, 'headers' => null,
            'request_headers' => null, 'proxy' => null];
        $client = $this->client([['status' => 200, 'body' => json_encode($payload)]]);
        $page = $client->getPageWithHeaders('https://example.com');

        $this->assertSame('<html>hi</html>', $page->html);
        $this->assertNull($page->statusCode);
        $this->assertNull($page->finalUrl);
        $this->assertNull($page->headers);
        $this->assertNull($page->requestHeaders);
        $this->assertNull($page->proxy);
    }

    public function testGetPageWithHeadersReturnsTheTargetsOwnErrorPage(): void
    {
        // A target's 401/451/5xx page is delivered as HTTP 200; its status is in the JSON.
        $client = $this->client([['status' => 200, 'body' => json_encode($this->headersPage(['status_code' => 503]))]]);
        $page = $client->getPageWithHeaders('https://example.com');

        $this->assertSame(503, $page->statusCode);
        $this->assertSame('<!DOCTYPE html><html>hi</html>', $page->html);
    }

    public function testTargetNotFoundWithHeadersExposesTheHtml(): void
    {
        $body = json_encode($this->headersPage(['html' => '<html>gone</html>', 'status_code' => 404]));
        $client = $this->client([['status' => 404, 'body' => $body, 'headers' => ['x-origin-status' => '404']]]);
        try {
            $client->getPageWithHeaders('https://example.com/gone');
            $this->fail('expected TargetNotFoundException');
        } catch (TargetNotFoundException $e) {
            $this->assertSame(404, $e->originStatus);
            $this->assertSame('<html>gone</html>', $e->html);
            // The target's headers stay reachable through the raw JSON body.
            $this->assertSame(['a=1; Path=/', 'b=2'], json_decode((string) $e->body, true)['headers']['set-cookie']);
            $this->assertCount(1, $this->urls);
        }
    }

    /**
     * Every method that calls /getPageSource, with the arguments it needs and a body it can decode.
     *
     * @return array<string,array{callable(Client,array):mixed,string}>
     */
    private function sessionCalls(): array
    {
        return [
            'getPageSource' => [fn (Client $c, array $o) => $c->getPageSource('https://example.com', $o), '<html>hi</html>'],
            'getMarkdown' => [fn (Client $c, array $o) => $c->getMarkdown('https://example.com', $o), '# hi'],
            'listElements' => [
                fn (Client $c, array $o) => $c->listElements('https://example.com', $o),
                json_encode(['url' => 'https://example.com', 'count' => 0, 'elements' => []]),
            ],
            'getParsed' => [
                fn (Client $c, array $o) => $c->getParsed('https://example.com', $o),
                json_encode(['data' => ['page_type' => 'product', 'source' => 'schema.org', 'data' => []]]),
            ],
            'getPageWithCookies' => [
                fn (Client $c, array $o) => $c->getPageWithCookies('https://example.com', $o),
                json_encode(['html' => '<html>hi</html>', 'cookies' => [], 'proxy' => 'us']),
            ],
            'getPageWithHeaders' => [
                fn (Client $c, array $o) => $c->getPageWithHeaders('https://example.com', $o),
                json_encode($this->headersPage()),
            ],
            'getPageWithXhr' => [
                fn (Client $c, array $o) => $c->getPageWithXhr('https://example.com', '/api', $o),
                json_encode(['html' => '<html>hi</html>', 'xhr' => [], 'proxy' => 'us']),
            ],
        ];
    }

    private const PNG = "\x89PNG\r\n\x1a\n\x01\x02\x03";
    private const JPEG = "\xff\xd8\xff\xe0\x04\x05\x06";

    public function testScreenshotReturnsThePngAndSendsOnlyScreenshotByDefault(): void
    {
        $client = $this->client([[
            'status' => 200,
            'body' => self::PNG,
            'headers' => ['Content-Type' => 'image/png', 'X-Screenshot-Width' => '1280', 'X-Screenshot-Height' => '720'],
        ]]);
        $shot = $client->screenshot('https://example.com');

        $this->assertInstanceOf(Screenshot::class, $shot);
        $this->assertSame(self::PNG, $shot->data);
        $this->assertSame('image/png', $shot->contentType);
        $this->assertSame('png', $shot->format);
        $this->assertSame(1280, $shot->width);
        $this->assertSame(720, $shot->height);
        $this->assertFalse($shot->clipped);
        $this->assertNull($shot->originStatus);
        $this->assertFalse($shot->sessionChanged);
        $this->assertStringContainsString('/getPageSource?', $this->urls[0]);
        $query = $this->query($this->urls[0]);
        ksort($query);
        $this->assertSame(['screenshot' => 'true', 'url' => 'https://example.com'], $query);
    }

    public function testScreenshotSendsFullPageFormatCountryStepsAndSession(): void
    {
        $client = $this->client([[
            'status' => 200,
            'body' => self::JPEG,
            'headers' => [
                'Content-Type' => 'image/jpeg',
                'X-Screenshot-Width' => '1280',
                'X-Screenshot-Height' => '16000',
                'X-Screenshot-Clipped' => 'true',
                'X-Session-Changed' => 'true',
            ],
        ]]);
        $steps = [['action' => 'click', 'selector' => '#accept-cookies'], ['action' => 'wait', 'value' => 500]];
        $shot = $client->screenshot('https://example.com/long', [
            'full_page' => true,
            'format' => 'jpg',
            'proxy_country' => 'DE',
            'steps' => $steps,
            'session' => 'shots-1',
        ]);

        $this->assertSame('jpeg', $shot->format);
        $this->assertSame(self::JPEG, $shot->data);
        $this->assertSame(16000, $shot->height);
        $this->assertTrue($shot->clipped);
        $this->assertTrue($shot->sessionChanged);
        $query = $this->query($this->urls[0]);
        $this->assertSame('true', $query['screenshot']);
        $this->assertSame('true', $query['screenshot_full_page']);
        $this->assertSame('jpeg', $query['screenshot_format']);
        $this->assertSame('DE', $query['proxy_country']);
        $this->assertSame($steps, json_decode($query['steps'], true));
        $this->assertSame('shots-1', $query['session']);
    }

    public function testScreenshotFormatComesFromTheContentType(): void
    {
        // A PNG over 10 MB comes back as a JPEG.
        $client = $this->client([['status' => 200, 'body' => self::JPEG, 'headers' => ['content-type' => 'image/jpeg']]]);
        $shot = $client->screenshot('https://example.com', ['full_page' => true]);

        $this->assertSame('jpeg', $shot->format);
        $this->assertNull($shot->width);
        $this->assertNull($shot->height);
    }

    public function testScreenshotRejectsAnUnknownFormatBeforeTheCall(): void
    {
        $client = $this->client([]);
        try {
            $client->screenshot('https://example.com', ['format' => 'gif']);
            $this->fail('expected ScrapeUnblockerException');
        } catch (ScrapeUnblockerException $e) {
            $this->assertNotInstanceOf(ApiException::class, $e);
            $this->assertSame([], $this->urls);
        }
    }

    /**
     * @dataProvider targetStatuses
     */
    public function testScreenshotReturnsTheTargetsOwnNotFoundPageAsAnImage(int $status): void
    {
        $client = $this->client([[
            'status' => $status,
            'body' => self::PNG,
            'headers' => ['Content-Type' => 'image/png', 'X-Origin-Status' => (string) $status],
        ]]);
        $shot = $client->screenshot('https://example.com/gone');

        $this->assertSame($status, $shot->originStatus);
        $this->assertSame('png', $shot->format);
        $this->assertSame(self::PNG, $shot->data);
        $this->assertCount(1, $this->urls);
    }

    public function testScreenshotKeepsANotFoundThatIsNotAnImageAnError(): void
    {
        $client = $this->client([['status' => 404, 'body' => 'Not Found']]);
        $this->expectException(NotFoundException::class);
        $client->screenshot('https://example.com');
    }

    public function testScreenshot502ThrowsServerExceptionNotImageBytes(): void
    {
        $body = 'The page loaded, but its screenshot could not be taken. Not billed.';
        $client = $this->client(
            [['status' => 502, 'body' => $body, 'headers' => ['Content-Type' => 'text/plain']]],
            ['max_retries' => 0],
        );
        try {
            $client->screenshot('https://example.com');
            $this->fail('expected ServerException');
        } catch (ServerException $e) {
            $this->assertSame(502, $e->statusCode);
            $this->assertSame($body, $e->body);
        }
    }

    public function testScreenshot422SurfacesAsValidationException(): void
    {
        $body = json_encode(['error' => 'step_failed', 'step_index' => 0, 'action' => 'click', 'reason' => 'selector not found']);
        $client = $this->client([['status' => 422, 'body' => $body]]);
        try {
            $client->screenshot('https://example.com', ['steps' => [['action' => 'click', 'selector' => '#missing']]]);
            $this->fail('expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame('step_failed', json_decode((string) $e->body, true)['error']);
        }
    }

    public function testScreenshot403ThrowsBlocked(): void
    {
        $client = $this->client([['status' => 403, 'body' => 'Blocked']]);
        $this->expectException(BlockedException::class);
        $client->screenshot('https://example.com');
    }

    public function testScreenshotRefusesA200ThatIsNotAnImage(): void
    {
        $client = $this->client([['status' => 200, 'body' => '<html>hi</html>', 'headers' => ['Content-Type' => 'text/html']]]);
        $this->expectException(ScrapeUnblockerException::class);
        $client->screenshot('https://example.com');
    }

    public function testScreenshotSaveWritesTheFile(): void
    {
        $client = $this->client([['status' => 200, 'body' => self::PNG, 'headers' => ['Content-Type' => 'image/png']]]);
        $shot = $client->screenshot('https://example.com');
        $path = tempnam(sys_get_temp_dir(), 'su-shot-');
        try {
            $shot->save($path);
            $this->assertSame(self::PNG, file_get_contents($path));
        } finally {
            @unlink($path);
        }
    }

    public function testScreenshotSaveThrowsWhenTheFileCannotBeWritten(): void
    {
        $shot = new Screenshot(self::PNG, 'image/png', 'png', null, null, false, null);
        $this->expectException(ScrapeUnblockerException::class);
        $shot->save(sys_get_temp_dir() . '/no-such-dir-' . bin2hex(random_bytes(4)) . '/page.png');
    }

    public function testSessionIsSentOnlyWhenGiven(): void
    {
        foreach ($this->sessionCalls() as $name => [$call, $body]) {
            $client = $this->client([['status' => 200, 'body' => $body], ['status' => 200, 'body' => $body]]);
            $call($client, ['session' => 'cart-42.a_b']);
            $call($client, []);

            $this->assertSame('cart-42.a_b', $this->query($this->urls[0])['session'] ?? null, "{$name} sends session");
            $this->assertArrayNotHasKey('session', $this->query($this->urls[1]), "{$name} omits session when not given");
        }
    }

    public function testSessionCombinesWithOtherOptions(): void
    {
        $client = $this->client([['status' => 200, 'body' => '<html>hi</html>']]);
        $client->getPageSource('https://example.com', [
            'session' => 's1',
            'proxy_country' => 'DE',
            'steps' => [['action' => 'wait', 'value' => 500]],
        ]);
        $query = $this->query($this->urls[0]);

        $this->assertSame('s1', $query['session']);
        $this->assertSame('DE', $query['proxy_country']);
        $this->assertArrayHasKey('steps', $query);
    }

    public function testSessionChangedComesFromTheHeader(): void
    {
        $calls = array_intersect_key(
            $this->sessionCalls(),
            array_flip(['getParsed', 'getPageWithCookies', 'getPageWithHeaders', 'getPageWithXhr']),
        );
        foreach ($calls as $name => [$call, $body]) {
            $client = $this->client([
                ['status' => 200, 'body' => $body, 'headers' => ['X-Session-Changed' => 'true']],
                ['status' => 200, 'body' => $body],
                ['status' => 200, 'body' => $body, 'headers' => ['x-session-changed' => ['false']]],
            ]);
            $changed = $call($client, ['session' => 's1']);
            $kept = $call($client, ['session' => 's1']);
            $other = $call($client, ['session' => 's1']);

            $this->assertTrue($changed->sessionChanged, "{$name} reads X-Session-Changed: true");
            $this->assertFalse($kept->sessionChanged, "{$name} is false without the header");
            $this->assertFalse($other->sessionChanged, "{$name} is false for any value but true");
        }
    }

    public function testSessionChangedDefaultsToFalseOnResultObjects(): void
    {
        $this->assertFalse(PageResult::fromArray(['html' => 'x'])->sessionChanged);
        $this->assertFalse(ParsedPage::fromArray(['data' => []])->sessionChanged);
        $this->assertFalse(PageWithHeaders::fromArray(['html' => 'x'])->sessionChanged);
        $this->assertFalse(CapturedPage::fromArray(['html' => 'x'])->sessionChanged);
        $this->assertFalse((new Screenshot('', 'image/png', 'png', null, null, false, null))->sessionChanged);
    }
}
