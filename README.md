# ScrapeUnblocker PHP client

Official PHP client for the [ScrapeUnblocker](https://scrapeunblocker.com?utm_source=packagist&utm_medium=integration&utm_campaign=php-sdk) web scraping API.

Every request is fully JavaScript-rendered in a real browser and routed through premium proxies, so it bypasses Cloudflare, DataDome, PerimeterX, Akamai, Kasada and similar anti-bot systems - from one simple call. You are only billed for successful requests.

- **Highest success rate on the market** (95%+ on live production traffic)
- **Rendered HTML or parsed JSON** - no per-site parsers to maintain
- Zero dependencies (uses the built-in cURL extension), typed exceptions

## Install

```bash
composer require scrapeunblocker/client
```

Requires PHP 8.1+ with the `curl` and `json` extensions.

## Quickstart

```php
<?php
require 'vendor/autoload.php';

use ScrapeUnblocker\Client;

$su = new Client(); // reads SCRAPEUNBLOCKER_KEY, or new Client('YOUR_API_KEY')

// Rendered HTML for any URL
$html = $su->getPageSource('https://example.com');

// Structured JSON instead of HTML (products, listings, search results, ...)
$product = $su->getParsed('https://www.amazon.com/dp/B08N5WRWNW');
echo $product->pageType;      // "product"
print_r($product->data);
```

Get your API key at [app.scrapeunblocker.com](https://app.scrapeunblocker.com?utm_source=packagist&utm_medium=integration&utm_campaign=php-sdk). The free trial does not require a credit card.

## Authentication

Set an environment variable and the client picks it up:

```bash
export SCRAPEUNBLOCKER_KEY="YOUR_API_KEY"
```

```php
$su = new Client(); // reads SCRAPEUNBLOCKER_KEY
```

## Fetch rendered HTML

```php
$html = $su->getPageSource('https://www.nordstrom.com/browse/women/clothing/dresses', [
    'proxy_country' => 'US', // route through a specific country
    'time_sleep' => 3,       // wait extra seconds after load
]);
```

## Markdown for LLMs

Get the rendered page as clean Markdown instead of HTML, ready for an LLM prompt, an agent or a RAG pipeline. Headings, lists, tables, absolute links and images with their alt text are kept; scripts, styles, navigation, footers and forms are dropped. Billed like an HTML call.

```php
$md = $su->getMarkdown('https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html');
echo $md; // "# A Light in the Attic\n\n£51.77\n..."

// Only the main content by default (no navigation, site header, footer or sidebars).
// Pass 'main_content_only' => false to convert the whole page:
$full = $su->getMarkdown('https://example.com', ['main_content_only' => false]);
```

`getMarkdown()` takes the same `proxy_country`, `time_sleep`, `method` / `value` / `method_timeout` and `steps` options as `getPageSource()`. More in the [Markdown guide](https://docs.scrapeunblocker.com/guides/markdown?utm_source=packagist&utm_medium=integration&utm_campaign=php-sdk).

## Browser steps

Drive the page in the real browser after it loads - fill a search box, click a
button, wait for results, scroll to trigger lazy loading - then return the HTML
of the resulting page. Pass an ordered list of steps:

```php
$html = $su->getPageSource('https://example.com/search', [
    'steps' => [
        ['action' => 'type', 'selector' => '#q', 'value' => 'laptops'],
        ['action' => 'press_key', 'value' => 'Enter'],
        ['action' => 'wait_for', 'selector' => '.results'],
        ['action' => 'scroll', 'value' => 'bottom'],
    ],
]);
```

Available actions and their fields:

| Action | Fields |
|---|---|
| `wait_for` | `selector`, `selector_type?`, `timeout_ms?` |
| `wait_for_text` | `value` (the text), `timeout_ms?` |
| `wait` | `value` (milliseconds) |
| `click` | `selector`, `selector_type?`, `timeout_ms?` |
| `type` | `selector`, `selector_type?`, `value`, `clear?`, `timeout_ms?` |
| `select` | `selector`, `selector_type?`, `value`, `timeout_ms?` |
| `press_key` | `value` (`Enter`, `Tab`, `Escape`, `Backspace`, `Delete`, `Space`, `ArrowUp/Down/Left/Right`, `Home`, `End`, `PageUp`, `PageDown`) |
| `scroll` | `value` (`"bottom"` or a pixel count) |

`selector_type` is one of `css` (default), `xPath`, `className`, `tagName`.
Steps run once and are **non-idempotent**. If a step fails, the API answers
`422` and the client raises a `ValidationException` whose `$body` holds
`{ error: "step_failed", step_index, action, reason, selector, html }`.

## List elements

Ask the API to return the page's elements as structured JSON -
`{ url, count, elements: [...] }` - instead of a rendered document. Accepts the
same browser options as `getPageSource()`, including `steps`:

```php
$out = $su->listElements('https://example.com', [
    'steps' => [['action' => 'scroll', 'value' => 'bottom']],
]);
echo $out['count'], PHP_EOL;
print_r($out['elements']);
```

## Get parsed JSON

```php
$result = $su->getParsed('https://www.walmart.com/ip/12345');
echo $result->pageType;   // e.g. "product"
print_r($result->data);   // the fields
var_dump($result->dataExtracted); // false when nothing could be extracted; then $result->html holds the page

// If a parse ever comes back wrong, force a fresh set of rules:
$fresh = $su->getParsed($url, ['refresh_rules' => true, 'rules_hint' => 'price is missing']);
```

## Plugins

Ready-made scrapers for specific sites that return structured JSON. Each
method takes the plugin's main input as its first argument(s) and everything
else in an options array keyed by the API's parameter names (snake_case);
options you leave out are not sent, so the API's own defaults apply. Every
parameter is documented on the
[plugin pages](https://docs.scrapeunblocker.com/plugins/overview?utm_source=packagist&utm_medium=integration&utm_campaign=php-sdk).

```php
$products = $su->targetSearch('coffee maker', ['sort' => 'price_low', 'max_results' => 48]);
$milk = $su->woolworthsProduct('888137');                         // one product, with nutrition
$trends = $su->googleTrends(['coffee', 'tea'], ['geo' => 'US']);  // a list is sent comma-separated
$reviews = $su->trustpilotReviews('www.nike.com', ['stars' => [4, 5]]);
$jobs = $su->careerSiteJobs('https://jobs.ashbyhq.com/ramp', ['keyword' => 'engineer']);
```

<!-- plugin-methods:start -->
| Category | Methods |
| --- | --- |
| Travel | `skyscanner.flights`, `skyscanner.hotels`, `skyscanner.carhire`, `bookingHotels`, `bookingReviews`, `airbnbSearch`, `airbnbRoom`, `airbnbReviews`, `tripadvisorList`, `tripadvisorReviews` |
| Google | `googleLocal`, `googleImages`, `mapsPlaceDetails`, `mapsReviews`, `googleTrends`, `googleShopping`, `googleJobs`, `googleHotels`, `googleHotelsProperty`, `googleNews`, `googleAdsTransparency`, `googleAdsTransparencyAdvertisers`, `googleAiMode`, `googleLens` |
| AI | `gemini`, `chatgpt` |
| Search engines | `bingSearch`, `bingImages`, `duckduckgoSearch`, `yahooSearch`, `yahooImages`, `braveSearch`, `braveImages` |
| E-commerce | `amazonProduct`, `amazonSearch`, `amazonBestsellers`, `amazonReviews`, `amazonOffers`, `amazonSeller`, `walmartSearch`, `walmartProduct`, `targetSearch`, `targetCategory`, `targetProduct`, `bestbuySearch`, `bestbuyProduct`, `homedepotSearch`, `costcoSearch`, `costcoProduct`, `etsySearch`, `etsyProduct`, `sheinSearch`, `zalandoSearch`, `aliexpressSearch`, `aliexpressProduct`, `alibabaSearch`, `alibabaProduct`, `alibaba1688Search`, `alibaba1688Product`, `tiktokShopSearch`, `tiktokShopProduct`, `tiktokShopStore`, `oopbuySearch`, `smythsInventory`, `smythsDetails`, `smythsSearch`, `smythsCategory`, `wishSearch`, `wishProduct`, `taobaoSearch`, `taobaoProduct`, `flipkartSearch`, `flipkartProduct`, `lazadaSearch`, `lazadaProduct`, `allegroSearch`, `allegroProduct`, `falabellaSearch`, `falabellaProduct`, `magazineluizaSearch`, `magazineluizaProduct`, `mediamarktSearch`, `mediamarktProduct`, `cdiscountSearch`, `cdiscountProduct`, `idealoSearch`, `idealoOffers`, `rakutenSearch`, `rakutenProduct`, `indiamartSearch`, `indiamartProduct`, `bedbathandbeyondSearch`, `bedbathandbeyondProduct`, `petcoSearch`, `petcoProduct`, `neobitsProduct`, `lowesSearch`, `lowesProduct`, `menardsSearch`, `menardsProduct`, `graingerSearch`, `graingerProduct` |
| Classifieds & Resale | `ebayProduct`, `ebaySearch`, `vintedSearch`, `leboncoinSearch` |
| Groceries | `woolworthsSearch`, `woolworthsCategory`, `woolworthsSpecials`, `woolworthsProduct`, `colesSearch`, `colesCategory`, `colesSpecials`, `colesProduct`, `aldiAuSearch`, `aldiAuCategory`, `aldiAuSpecials`, `aldiAuProduct`, `krogerSearch`, `krogerProduct`, `instacartSearch`, `instacartProduct`, `publixSearch`, `publixProduct`, `bodegaaurreraSearch`, `bodegaaurreraProduct` |
| Real estate | `zillowSearch`, `zillowDetail`, `redfinSearch`, `redfinDetail`, `rightmoveSearch`, `idealistaSearch`, `idealistaDetail`, `immobilienscout24Search` |
| Vehicles | `mobileDe`, `autoscout24Search` |
| Jobs | `indeedJobs`, `glassdoorJobs`, `glassdoorReviews`, `glassdoorSalaries`, `naukriJobs`, `wellfoundJobs`, `wellfoundJob`, `wellfoundCompany`, `wellfoundCompanySearch`, `careerSiteJobs`, `upworkJobs` |
| Reviews & Companies | `trustpilotReviews`, `g2Reviews`, `g2Search`, `capterraReviews`, `capterraSearch`, `productHunt`, `crunchbaseCompany`, `crunchbaseSearch` |
| Local & Maps | `yelpSearch`, `yelpBusiness`, `yelpReviews`, `naverPlaceSearch`, `naverPlaceDetails` |
| Apps | `googlePlayApp`, `googlePlaySearch`, `appStoreApp`, `appStoreSearch`, `appStoreReviews` |
| Video & Music | `youtubeChannel`, `youtubeSearch`, `youtubeTranscript`, `spotifySearch`, `spotifyArtist`, `spotifyAlbum`, `spotifyTrack`, `spotifyPlaylist` |
| Sports | `sofascoreEvents`, `sofascoreMatch`, `sofascoreSearch`, `sofascoreTeam`, `sofascorePlayer`, `sofascoreTournament` |
| SEO & Ads | `similarwebOverview`, `ahrefs`, `semrushOverview`, `metaAdLibrary` |
<!-- plugin-methods:end -->

Any plugin endpoint can also be called by path - handy for an endpoint added
after your package version:

```php
$data = $su->plugin('/marketplace/target-search', ['query' => 'tv', 'max_results' => 24]);
```

## Google search (SERP)

```php
$serp = $su->serp('web scraping api', ['pages_to_check' => 2, 'proxy_country' => 'US']);
foreach ($serp['organic'] as $r) {
    echo $r['position'], ' ', $r['title'], ' ', $r['url'], ' ', $r['date'], ' ', $r['favicon'], "\n";
}
// The first page's other blocks (empty when Google shows none):
print_r([$serp['peopleAlsoAsk'], $serp['relatedSearchLinks'], $serp['knowledgeGraph'], $serp['topStories']]);
print_r([$serp['videos'], $serp['shortVideos'], $serp['images'], $serp['discussions'], $serp['relatedWebsites']]);
print_r([$serp['localResults'], $serp['hotels'], $serp['shoppingResults'], $serp['sponsoredProducts']]);
```

The first page's blocks: `peopleAlsoAsk`, `relatedSearches`,
`relatedSearchLinks`, `knowledgeGraph`, `topStories`, `videos` (with `views`),
`shortVideos`, `images` (`imageUrl` and the page's `url`), `discussions`
(social posts and forum threads), `localResults`, `relatedWebsites`, `hotels`,
`shoppingResults`, `sponsoredProducts` (shopping ads; `url` is `null` because
an ad links through Google's click tracker) and `spellingCorrection`. Every
block is read the same way whatever language the page is in.

`'language'` sets the language of the Google interface, as a language code:
`'de'`, `'fr'`, `'pt-BR'`, `'zh-TW'` (Google's `hl`); English when omitted.
Google ranks by it too, so `'language' => 'de'` with `'proxy_country' => 'DE'`
returns what a German user sees (German Wikipedia, the brand's German
accounts). The response's `language` says which language was used; a value
that is not a language code throws `ValidationException` (422).

```php
$serp = $su->serp('adidas', ['proxy_country' => 'DE', 'language' => 'de']);
echo $serp['language'], ' ', $serp['proxyCountry'], "\n";
```

Google gives out a results page's real result links a few at a time, the last
ones up to about 40 seconds after the search. By default `serp()` returns
sooner, and a result whose link has not come yet has the site's home page as
its `url` (or a Google redirect link when Google shows no site). Pass
`'full_urls' => true` to wait until (nearly) every result has its real URL:
the call then takes up to about 40 seconds longer and is billed the same. It
also follows the links of video, short video, discussion and related-website
cards to the real page.

```php
$serp = $su->serp('best hiking boots', ['full_urls' => true]);
```

## Google Local (Maps)

```php
$local = $su->googleLocal('coffee shops in chicago', ['proxy_country' => 'US', 'gl' => 'us']);
foreach ($local['results'] as $biz) {
    echo "{$biz['name']} {$biz['rating']} {$biz['address']}\n";
}

// More results: up to 10 pages (~20 businesses each), merged without repeats
$more = $su->googleLocal('coffee shops in chicago', ['proxy_country' => 'US', 'pages' => 3]);
echo "{$more['pagesFetched']} pages billed\n";
```

Each page that returned new businesses is billed as one request (`pagesFetched`); a search can run out of results before `pages`.

## Google Images

```php
$images = $su->googleImages('golden retriever puppy', ['proxy_country' => 'US', 'pages' => 3]);
foreach ($images['results'] as $img) {
    echo "{$img['imageUrl']} {$img['sourceDomain']} {$img['title']}\n";
}

// Only images Google found in the last day (for a daily scan of the same query)
$newImages = $su->googleImages('eiffel tower', ['proxy_country' => 'US', 'time_range' => 'day']);
// Or a fixed window: date_from / date_to (YYYY-MM-DD), each one optional
$october = $su->googleImages('eiffel tower', ['date_from' => '2026-10-01', 'date_to' => '2026-10-07']);
```

`time_range` takes `hour`, `day`, `week`, `month` or `year` and cannot be combined with `date_from` / `date_to`.

## Meta Ad Library

```php
$ads = $su->metaAdLibrary('Nike', ['country' => 'US']);
foreach ($ads['results'] as $ad) {
    echo "{$ad['advertiser']} {$ad['adText']}\n";
}
```

Options: `country`, `active_status` (`active`, `inactive`, `all`), `media_type` (`all`, `image`, `video`, `meme`) and `max_ads`. Omit any of them and the API applies its own defaults.

## Oopbuy goods search

```php
$goods = $su->oopbuySearch('running shoes', ['channel' => '1688', 'sort' => 'best_selling', 'page_size' => 20]);
foreach ($goods['results'] as $item) {
    echo "{$item['title']} {$item['price']} {$item['url']}\n";
}
```

Channels: `1688` (default), `taobao`, `official`. Sort: `default`, `price_asc`, `price_desc`, `best_selling`. `page_size` up to 60. Oopbuy trademark-blocks brand keywords at its own backend: those come back as a successful `200` with `keywordRejected: true` and an empty `results` array, not an error.

## Amazon

Product and search data as an array, priced in the marketplace's own currency:

```php
// One product by ASIN (or ['url' => 'https://www.amazon.de/dp/B0BSHF7WHW'])
$product = $su->amazonProduct(['asin' => 'B0BSHF7WHW', 'marketplace' => 'amazon.com']);
echo $product['title'], ' ', $product['price'], ' ', $product['currency'], PHP_EOL;

// Keyword search
$results = $su->amazonSearch('wireless headphones', ['sort' => 'price_asc']);
foreach ($results['results'] as $item) {
    echo $item['title'], ' ', $item['price'], ' ', $item['currency'], ' ', $item['asin'], PHP_EOL;
}
```

`proxy_country` defaults to the marketplace's home country (`amazon.com` -> US, `amazon.de` -> DE), so prices come back in the right currency with no configuration. `sort` is one of `featured` (default), `price_asc`, `price_desc`, `avg_review`, `newest`.

## eBay search

```php
$items = $su->ebaySearch('iphone 13', [
    'marketplace' => 'ebay.com',
    'condition' => 'used',
    'sort' => 'newly_listed',
]);

if ($items['exactMatches']) {
    foreach ($items['results'] as $item) {
        echo $item['title'], ' ', $item['price'], ' ', $item['currency'], PHP_EOL;
    }
}
```

`marketplace` is any of the 19 regional eBay hosts (`ebay.com` default). `condition` is one of `new`, `open_box`, `refurbished`, `used`, `for_parts`; `sort` is one of `best_match` (default), `newly_listed`, `ending_soon`, `price_asc`, `price_desc`; `page_size` is 60, 120 or 240. `exactMatches` is `false` when eBay found nothing for the keyword and answered with its own loosely-related suggestions instead, so check it before using the listings.

## Cookies and the serving proxy

```php
$page = $su->getPageWithCookies('https://example.com');
echo $page->html;
print_r($page->cookies);
echo $page->proxy;
```

## Status code, final URL and headers

`getPageWithHeaders()` returns the page together with what the target answered:
its own status code, the URL after redirects, its response headers and the
headers that were sent to it.

```php
$page = $su->getPageWithHeaders('https://example.com', ['proxy_country' => 'US']);
echo $page->statusCode;                 // the target's status, e.g. 200
echo $page->finalUrl;                   // after redirects
echo $page->headers['content-type'];
print_r($page->headers['set-cookie']);  // always a list of strings
print_r($page->requestHeaders);         // what was sent to the target
echo $page->proxy;                      // exit country, e.g. 'us'
```

Header names are lowercase; a header sent more than once is joined with `', '`,
except `set-cookie`, which is always a list. A field the render path could not
observe is `null`. Pass `'get_cookies' => true` to get `$page->cookies` in the
same call. A target page that answers 401, 451 or 5xx comes back as a result
with its status on `$page->statusCode`; a 404 or 410 throws
`TargetNotFoundException` (see [below](#the-target-page-does-not-exist-404--410)).

## The page's own API calls (XHR/fetch)

Many sites render from a JSON API the page calls itself, and that API often
refuses direct requests. `getPageWithXhr()` renders the page in a real browser
and returns every XHR/fetch response whose URL contains the fragment you pass,
in the order the page received them. Add `steps` to make the page fire the
call (a search, "load more").

```php
$page = $su->getPageWithXhr('https://quotes.toscrape.com/scroll', '/api/quotes', [
    'steps' => [['action' => 'scroll', 'value' => 'bottom'], ['action' => 'wait', 'value' => 1500]],
]);
foreach ($page->xhr as $call) {
    if ($call->status === 200) {
        echo $call->url, ' ', $call->json()['quotes'][0]['text'], "\n";
    }
}
```

Each `XhrCall` has `url`, `method`, `status`, `contentType`, `body` (text) and
`bodyOmitted` (why there is no body). Up to 20 responses and 10 MB of bodies;
`$page->xhrTruncated` is true when more matched. When the site answers every
matching call with 403 or 429, the request fails like a block and
is not billed.

## Sticky sessions

Pass `'session'` to keep a flow on one IP, the way you would with a sticky
proxy (a site that ties a cart, a login-free session or a rate limit to the
visitor's address). Calls with the same session id leave through the same proxy
IP while the session is in use; it expires after 10 minutes without calls and
belongs to your API key only. The id is 1-64 letters, digits, `_`, `.` or `-`
(anything else is a `ValidationException`). It works with every option of the
page methods: `getPageSource()`, `getMarkdown()`, `listElements()`,
`getParsed()`, `getPageWithCookies()`, `getPageWithHeaders()`,
`getPageWithXhr()` and `screenshot()`.

```php
$first = $su->getPageWithHeaders('https://example.com/cart', ['session' => 'cart-42']);
$second = $su->getPageWithHeaders('https://example.com/checkout', ['session' => 'cart-42']);
if ($second->sessionChanged) {
    echo "the session moved to a new IP\n";
}
```

When the session's IP cannot get the page, the call is answered through another
IP, `sessionChanged` is `true`, and the session moves to the new IP. Up to 4
calls of one session run on its IP at once; more parallel calls are answered
through other IPs (also flagged) without moving the session. A call that names a
different `proxy_country` than the session's gets a new IP in that country
(flagged).

`sessionChanged` is on the result objects of `getParsed()`,
`getPageWithCookies()`, `getPageWithHeaders()`, `getPageWithXhr()` and
`screenshot()`.
`getPageSource()` and `getMarkdown()` return a plain string and `listElements()`
an array, which cannot carry it: use one of those methods when you need to know
whether the IP changed.

## Screenshots

`screenshot()` renders the page in a real browser (desktop window) and returns
an image of it, taken after the page loads and after your `steps`, so steps can
close a cookie banner or open a tab first.

```php
$shot = $su->screenshot('https://books.toscrape.com/');
$shot->save('books.png');
echo $shot->format, ' ', $shot->width, 'x', $shot->height, "\n"; // png 1280x720

$page = $su->screenshot('https://en.wikipedia.org/wiki/Web_scraping', [
    'full_page' => true,  // the whole scrollable page, not just the window
    'format' => 'jpeg',   // 'png' (default, lossless) or 'jpeg' (smaller)
    'steps' => [['action' => 'wait', 'value' => 1000]],
]);
if ($page->clipped) {
    echo "taller than 16,000 px, cut there\n";
}
```

The `Screenshot` has the image bytes on `data` (a binary string),
`contentType`, `format` (`png` or `jpeg`), `width` and `height` in pixels,
`clipped`, `originStatus`, `sessionChanged` and `save($path)`. A PNG over 10 MB
comes back as a JPEG, so read `format` rather than assuming the one you asked
for. It takes `proxy_country`, `steps` and `session` like the other page
methods.

A screenshot is billed like an HTML call. A blocked page throws
`BlockedException` and a page whose screenshot could not be taken throws
`ServerException` (HTTP 502); neither is billed. When the target answers 404 or
410 itself, you still get the image of its not-found page, with `originStatus`
set to that status (billed), instead of a `TargetNotFoundException`. The API
gives a screenshot call up to 90 seconds, which the client's default `timeout`
(180 s) covers; if you lowered it, keep it above 120 s.

## Images

```php
$bytes = $su->getImage('https://example.com/photo.jpg');
file_put_contents('photo.jpg', $bytes);
```

The bytes come back exactly as the image host serves them, in the original format (JPEG, PNG, WebP, AVIF, GIF, SVG, ...); nothing is re-encoded. Pass the image URL itself, not the page it sits on.

## Skyscanner plugins

Flights, hotels and car hire as JSON:

```php
$locations = $su->skyscanner->flightLocations('London');

$flights = $su->skyscanner->flights([
    'origin' => 'London', 'dest' => 'New York',
    'depart_date' => '2026-09-01', 'adults' => 1, 'currency' => 'USD',
]);

$hotels = $su->skyscanner->hotels(['destination' => 'Madrid', 'checkin' => '2026-09-01', 'checkout' => '2026-09-03']);
$cars = $su->skyscanner->carhire(['pickup' => 'Madrid', 'pickup_datetime' => '2026-09-01T10:00', 'dropoff_datetime' => '2026-09-03T10:00']);
```

## Error handling

Non-2xx responses throw typed exceptions, all subclasses of `ScrapeUnblockerException`.

```php
use ScrapeUnblocker\Exception\BlockedException;
use ScrapeUnblocker\Exception\PaymentRequiredException;
use ScrapeUnblocker\Exception\RateLimitException;
use ScrapeUnblocker\Exception\UpstreamOutageException;

try {
    $html = $su->getPageSource('https://example.com');
} catch (BlockedException $e) {
    // 403: the target blocked every bypass path (not billed)
} catch (PaymentRequiredException $e) {
    // 402: quota, credit limit, your monthly budget limit, or a failed payment - fix billing
} catch (RateLimitException $e) {
    // 429: slow down
} catch (UpstreamOutageException $e) {
    // 503: the target site itself is down - retry later
}
```

| Exception | Status | Meaning |
|---|---|---|
| `InvalidRequestException` | 400 | Bad URL, unsupported scheme, or the API key header was not sent |
| `AuthenticationException` | 401 | Key not recognised - typo, stray whitespace, or a rotated key |
| `NoSubscriptionException` | 401 | Key is fine, but the account has no active plan |
| `PaymentRequiredException` | 402 | Billing block - base class for the four below |
| `QuotaExceededException` | 402 | The plan's requests for this period are used up |
| `CreditLimitExceededException` | 402 | Unpaid balance is past the account's credit limit |
| `BudgetExceededException` | 402 | This billing period's spend reached the monthly budget limit you set in your profile |
| `PaymentFailedException` | 402 | A card payment was declined three times |
| `BlockedException` | 403 | Blocked by bot protection on every path |
| `NotFoundException` | 404 | What you asked for does not exist - a plugin lookup found nothing |
| `TargetNotFoundException` | 404 / 410 | The target page itself does not exist; carries `originStatus`, `html`, `destinationUrl` (subclass of `NotFoundException`, billed) |
| `BrowserTimeoutException` | 408 | Our browser run timed out before the page was ready |
| `UnsupportedContentException` | 415 | The URL serves something other than HTML (`getPageSource`, `getMarkdown`) or other than an image (`getImage`) |
| `ValidationException` | 422 | Missing or wrong-typed parameter; `$body` holds the `detail` array |
| `RateLimitException` | 429 | Too many requests |
| `UpstreamOutageException` | 503 | The target origin is down |
| `ServerException` | 5xx | Unexpected server error, including a 504 upstream timeout and a 502 when a page's screenshot could not be taken (not billed) |
| `TimeoutException` | - | This client gave up locally before the API answered |
| `ConnectionException` | - | Could not reach the API |

### The target page does not exist (404 / 410)

When the site you scrape answers 404 or 410 itself, the API passes that status through with an `X-Origin-Status` header, and the client throws `TargetNotFoundException`. It is the target's final answer, so it is never retried, and it is billed like any delivered page. The not-found page is on `->html`:

```php
use ScrapeUnblocker\Exception\TargetNotFoundException;

try {
    $html = $su->getPageSource('https://example.com/removed-listing');
} catch (TargetNotFoundException $e) {
    echo $e->originStatus;   // 404 or 410
    echo $e->html;           // the target's own not-found page (can be empty)
}
```

`TargetNotFoundException` extends `NotFoundException`, so `catch (NotFoundException $e)` catches it too. A 404 without `X-Origin-Status` is the API's own and stays a plain `NotFoundException`.

With `getParsed()` the body is the parsed-data JSON (`{"data": {"page_type": "not_found", ...}}`), so `html` is `null` there; the raw JSON is on `->body`. With `getMarkdown()` the not-found page on `->html` is Markdown. With `getPageWithHeaders()` the page is on `->html` and the whole JSON, the target's headers included, on `->body`.

### No structured data on the page

When `getParsed()` renders the page but can extract no structured data from it, the API still answers 200: the result has `dataExtracted` false, empty `data`, the API's explanation on `detail` and the rendered page on `html`. The call is billed like `getPageSource()`, since you get the page:

```php
$page = $su->getParsed('https://example.com/some-page');
if (!$page->dataExtracted) {
    echo $page->detail;   // the API's explanation
    $html = $page->html;  // the rendered page - parse it yourself
}
```

`NoDataExtractedException` (for the 422 the API used to send here) is deprecated and no longer thrown; it stays in the package so existing `catch` blocks still resolve.

Transient failures (429, 502, 503, 504 and network errors) are retried automatically with exponential backoff. A 401 or 402 is never retried - it clears when the key or the billing state changes, not on another attempt. Neither is billed or counted against your quota, because the request is refused before anything is scraped.

### Billing errors (402)

The four billing blocks share a status code and differ only in their message, so the client throws a dedicated exception for each:

```php
use ScrapeUnblocker\Exception\BudgetExceededException;
use ScrapeUnblocker\Exception\CreditLimitExceededException;
use ScrapeUnblocker\Exception\PaymentFailedException;
use ScrapeUnblocker\Exception\QuotaExceededException;

try {
    $html = $su->getPageSource('https://example.com');
} catch (QuotaExceededException $e) {
    // plan quota (plus any overage allowance) is used up for this period
} catch (CreditLimitExceededException $e) {
    // unpaid balance passed the account credit limit
} catch (BudgetExceededException $e) {
    // this period's spend reached the monthly budget limit you set in your profile
} catch (PaymentFailedException $e) {
    // card declined three times - update the payment method
}
```

When more than one applies, the most serious wins: failed payment outranks credit limit, which outranks quota, which outranks your own budget limit. All four lift by themselves once the billing state changes - access returns within about a minute, and the API key stays the same. One catch worth knowing: subscribing to a new plan does **not** clear `PaymentFailedException`, because the old unpaid invoice stays open until it is paid.

`BudgetExceededException` means you set a monthly budget limit (EUR, excluding VAT) in your [profile](https://app.scrapeunblocker.com/dashboard/profile?utm_source=packagist&utm_medium=integration&utm_campaign=php-sdk) and this billing period's spend has reached it. Spend is counted the way your invoice is: the plan's fixed monthly fee, if any, plus the requests billed on top of it; requests paid from coupon credit do not count. The key works again at the start of the next billing period, or within about a minute after you raise or remove the limit.

Full details for every status code: [docs.scrapeunblocker.com/errors](https://docs.scrapeunblocker.com/errors).

## Configuration

```php
new Client('YOUR_API_KEY', [
    'base_url' => 'https://api.scrapeunblocker.com',
    'timeout' => 180,     // seconds; protected pages can be slow
    'max_retries' => 2,
]);
```

## Links

- Documentation: [docs.scrapeunblocker.com](https://docs.scrapeunblocker.com?utm_source=packagist&utm_medium=integration&utm_campaign=php-sdk)
- Website: [scrapeunblocker.com](https://scrapeunblocker.com?utm_source=packagist&utm_medium=integration&utm_campaign=php-sdk)
- Dashboard: [app.scrapeunblocker.com](https://app.scrapeunblocker.com?utm_source=packagist&utm_medium=integration&utm_campaign=php-sdk)

## License

MIT
