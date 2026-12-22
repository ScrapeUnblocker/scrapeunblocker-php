# Changelog

## 0.28.0 (2026-12-22)

- Removed `wishSearch` and `wishProduct`: Wish closed the wish.com store they read, so the API deactivated the plugin on 2026-12-22, and `/marketplace/wish-search` and `/marketplace/wish-product` now answer 410 Gone (not billed).

Breaking only for code that called these two methods; they no longer return data on any version.

## 0.27.1 (2026-12-20)

- `trustpilotReviews` documentation: without a login Trustpilot shows 10 pages (200 reviews) of each filter combination. A `page` above 10 is answered with a `400` (not billed) that says how to reach more reviews - split the list by `stars`, `search` or `language` - and the response's `pagination.reachablePages` tells how many of `totalPages` can be fetched. Each page fetched is billed as one request (`pagesFetched`). No code changes.

No breaking changes.

## 0.27.0 (2026-12-09)

- `googleLens` takes two new options. `'tab'` picks which Lens results come back: `visual` (default) - the visual matches, as before; `exact` - Lens's Exact matches: the pages that use this same image (any size or crop), returned in `exactMatches`, each with `title`, `url`, `domain`, `source`, `date` when Google shows one, the image's `width` and `height` on that page, `thumbnailUrl` and `position`, with `totalMatches` for how many the tab lists. An image no other page uses returns an empty `exactMatches`. `'full_urls' => true` (with `'tab' => 'exact'`) waits up to about 40 seconds longer for the matches' real page URLs; without it, a match whose link has not come yet has a Google redirect link as its `url` and `domain` `null`. Billed the same. Both are only sent when set, so other requests are unchanged.

No breaking changes.

## 0.26.0 (2026-12-09)

- `serp()` takes the new `'language'` option: the language of the Google interface as a language code (`'de'`, `'fr'`, `'pt-BR'`, `'zh-TW'`, Google's `hl`); English when omitted. Google ranks by it too, so `'language' => 'de'` with `'proxy_country' => 'DE'` returns what a German user sees. The response has a new top-level `language` field with the language actually used. A value that is not a language code throws `ValidationException` (422). The parameter is only sent when set, so other requests are unchanged.
- The `serp()` doc comment and README list the new first-page blocks the API returns: `shortVideos`, `images`, `discussions` (social posts and forum threads), `relatedWebsites`, `hotels` and `sponsoredProducts` (shopping ads, `url` is `null`), plus `views` on `videos`. Each is `[]` when Google shows none, and every block is read the same way whatever language the page is in. `'full_urls' => true` now also follows the links of video, short video, discussion and related-website cards to the real page.

No breaking changes.

## 0.25.0 (2026-12-08)

- `googleLocal` takes `pages` (1-10, default 1): how many result pages to fetch, about 20 businesses each, merged into one `results` list without repeats. Each page that returned new businesses is billed as one request; `pagesFetched` in the response shows how many were. A search can run out of results before `pages`.

No breaking changes.

## 0.24.0 (2026-12-08)

- New `screenshot($url, ['full_page' => ..., 'format' => ..., 'proxy_country' => ..., 'steps' => ..., 'session' => ...])` for the API's `screenshot` parameter: the page is rendered in a real browser (desktop window) and photographed after it loads and after your `steps`. It returns a `Screenshot` with the image bytes on `data` (a binary string), `contentType`, `format` (`png` or `jpeg`, read from the Content-Type), `width` and `height` (`X-Screenshot-Width` / `-Height`, `null` when not sent), `clipped` (a full page taller than 16,000 px was cut there), `originStatus`, `sessionChanged` and `save($path)`, which writes the file. `'full_page' => true` captures the whole scrollable page instead of the visible window; `'format'` is `png` (default) or `jpeg` (`jpg` is read as `jpeg`, anything else throws before the call is sent), and a PNG over 10 MB comes back as a JPEG. Billed like an HTML call. A blocked page throws `BlockedException` and a page whose screenshot could not be taken throws `ServerException` (HTTP 502), neither billed; bad parameters or a failed step throw `ValidationException` (422). When the target itself answers 404 or 410, the image of its not-found page is returned with `originStatus` set (billed) instead of throwing `TargetNotFoundException`. The API gives a screenshot call up to 90 seconds; the client's default 180 s timeout covers it.

No breaking changes.

## 0.23.0 (2026-12-08)

- Removed `shopeeSearch` and `shopeeProduct`: the API deactivated the Shopee plugin on 2026-12-08, and `/marketplace/shopee-search` and `/marketplace/shopee-product` now answer 410 Gone (not billed).

Breaking only for code that called these two methods; they no longer return data on any version.

## 0.22.0 (2026-11-23)

- Sticky sessions: `getPageSource()`, `getMarkdown()`, `listElements()`, `getParsed()`, `getPageWithCookies()`, `getPageWithHeaders()` and `getPageWithXhr()` take a new `'session'` option for the API's `session` parameter. Calls with the same id (1-64 letters, digits, `_`, `.`, `-`) leave through the same proxy IP while the session is in use (it expires after 10 minutes without calls). The parameter is only sent when given.
- `ParsedPage`, `PageResult`, `PageWithHeaders` and `CapturedPage` have a `sessionChanged` property: `true` when the API answered with `X-Session-Changed: true`, i.e. the call was answered through another IP than the session's. `getPageSource()`, `getMarkdown()` and `listElements()` still return a string / array; use a result-object method when you need the flag.

No breaking changes.

## 0.21.0 (2026-11-23)

- New `getPageWithHeaders($url, ['get_cookies' => ..., 'proxy_country' => ..., 'time_sleep' => ...])` for the API's `get_headers` parameter. It returns a `PageWithHeaders` with `html`, the target's own `statusCode`, the `finalUrl` after redirects, the target's response `headers` (lowercase names; `set-cookie` is always a list), the `requestHeaders` sent to the target, the exit `proxy` country, `cookies` when `'get_cookies' => true` is passed, and `raw`. A field the render path could not observe is `null`. A target that answers 404 or 410 throws `TargetNotFoundException`, as the other page methods do.

No breaking changes.

## 0.20.0 (2026-11-18)

- New `getPageWithXhr($url, $captureXhr, ['steps' => ..., 'proxy_country' => ...])` for the API's `capture_xhr` parameter: the page is rendered in a real browser and every XHR/fetch response whose URL contains the fragment comes back as a `CapturedPage` (`html`, `xhr` - `XhrCall` objects with `url`, `method`, `status`, `contentType`, `body`, `bodyOmitted` and a `json()` helper -, `xhrTruncated`, `proxy`). Useful when a site renders from a JSON API that refuses direct requests.

No breaking changes.

## 0.19.0 (2026-11-11)

- `serp()` takes the new `full_urls` option. Google gives out a results page's real links a few at a time, the last ones up to about 40 seconds after the search; by default the call returns sooner and a result whose link has not come yet has the site's home page as its `url` (or a Google redirect link). `'full_urls' => true` waits until every result has its real URL, so the call takes up to about 40 seconds longer. Billed the same. The parameter is only sent when true, so other requests are unchanged.

No breaking changes.

## 0.18.6 (2026-11-09)

- Plugin method docs list the new response fields: Walmart product and search, Amazon product, Trustpilot reviews, Zillow property detail and Google Shopping. Taobao item methods document the catalogue key (`itemKey`). Requests are unchanged.

No breaking changes.

## 0.18.5 (2026-11-05)

- `shopeeProduct()` documents the new `originalPriceStatus` field, which says what a null `originalPrice` means: `found` (it is set), `no_discount` (no discount, so no list price), `pix` (a Pix price, whose list price Shopee does not show), `not_shown` (only the product page gives a discount; Shopee's listings show none) or `lookup_failed` (a retry can find it). No code change: the method returns the API's JSON as it is.

No breaking changes.

## 0.18.3 (2026-11-03)

- `crunchbaseCompany()` documents the fields the API now fills from the company's own homepage when Crunchbase leaves them empty: `seoDescription`, `coverImage`, `employeeCount`, `linkedinId`, `headquarters.street` / `postalCode`, the `instagram`, `youtube` and `github` social links, and `fromWebsite` naming the keys that came from the homepage.
- `metaAdLibrary()` documents the full ad record: `ad_library_url`, `collation_count`, `contains_sensitive_content`, `contains_digital_created_media`, `total_active_time`, `impressions`, `spend`, `targeted_or_reached_countries`, the Page's `page_profile_picture_url`, `page_categories` and `page_is_deleted`, `images`, `videos`, `cards`, `extra_texts`, `extra_links`, and the echoed `query` and `search_url`; `country` accepts `ALL`.
- `wellfoundJobs()` takes the new `title_match` option (API default true: a role search returns jobs that are that role, with `titleMatches` counting the title matches; false keeps Wellfound's listing as it is) and documents the free top-up of a thin role page.

No breaking changes.

## 0.18.2 (2026-11-03)

- `serp` documents the new Google SERP fields: organic results and ads with `favicon` and `sitelinks`, organic results with `rating`, `richSnippet` (the facts line under the snippet) and `thumbnail`, and `relatedSearchLinks` (each related search with its Google search URL).
- `bingSearch` documents the richer Bing results: organic `source`, `favicon`, `date`, `sitelinks`, `rating`, `richSnippet`, `thumbnail`; ads with `advertiser`, `favicon`, `sitelinks` and the advertiser's real landing URL; `relatedSearchLinks`, `aiOverview` (Bing's AI summary) and `spellingCorrection`. No code change: both methods return the API's JSON as it is.

No breaking changes.

## 0.18.1 (2026-11-02)

- `serp()` documents the richer Google SERP the API now returns: every organic result (also those without a snippet) with its real URL, `displayedUrl`, `domain`, `source` (site name) and `date`; ads with `displayedUrl`, `domain` and `advertiser`; and the first page's other blocks - `peopleAlsoAsk`, `relatedSearches`, `knowledgeGraph`, `topStories`, `videos`, `localResults`, `shoppingResults` and `spellingCorrection`. No code change: the method returns the API's JSON as it is.

No breaking changes.

## 0.18.0 (2026-11-02)

- 6 new plugin methods on `Client` for SofaScore (live scores, fixtures, results and stats for 26 sports): `sofascoreEvents(array $options = [])` (a sport's matches on a day in your time zone, or the `live` option for those in progress; `sport` defaults to football), `sofascoreMatch(string $match, ...)` (one match with the `include` sections: statistics, lineups, incidents, head-to-head, odds, momentum, shot map and more), `sofascoreSearch(string $query, ...)`, `sofascoreTeam(string $team, ...)`, `sofascorePlayer(string $player, ...)` and `sofascoreTournament(string $tournament, ...)`. Teams, players and competitions take an id, a sofascore.com link or a name. `include` takes a comma-separated string or an array.

No breaking changes.

## 0.17.1 (2026-10-30)

- 2 new plugin methods on `Client`: `bodegaaurreraSearch(?string $query, ...)` and `bodegaaurreraProduct(array $options = [])` (Bodega Aurrera, Walmart de Mexico's discount chain; prices in MXN). The product method takes the `product_id` or `url` option.

No breaking changes.

## 0.17.0 (2026-10-30)

- 29 new plugin methods on `Client`:
  - E-commerce, new sites: `mediamarktSearch(string $query, ...)` and `mediamarktProduct(?string $productId, ...)` (MediaMarkt in ten countries and Saturn), `cdiscountSearch(string $query, ...)` and `cdiscountProduct(?string $sku, ...)`, `idealoSearch(string $query, ...)` and `idealoOffers(?string $productId, ...)` (price comparison in six countries), `rakutenSearch(?string $query, ...)` and `rakutenProduct(array $options = [])` (Rakuten Ichiba, Japan), `indiamartSearch(?string $query, ...)` and `indiamartProduct(array $options = [])`, `bedbathandbeyondSearch(?string $query, ...)` and `bedbathandbeyondProduct(string $product, ...)`, `petcoSearch(?string $query, ...)` and `petcoProduct(string $product, ...)`, `neobitsProduct(string $product, ...)`, `lowesSearch(?string $query, ...)` and `lowesProduct(?string $productId, ...)`, `menardsSearch(string $query, ...)` and `menardsProduct(array $options = [])`, `graingerSearch(?string $query, ...)` and `graingerProduct(?string $sku, ...)`.
  - Product pages next to existing searches: `walmartProduct(array $options = [])`, `ebayProduct(array $options = [])`, `etsyProduct(array $options = [])`, `bestbuyProduct(?string $sku, ...)`, `targetCategory(string $category, ...)` and `targetProduct(?string $tcin, ...)`, `aliexpressProduct(?string $productId, ...)`.
  - AI: `chatgpt(string $prompt, ...)` (ChatGPT's answer with the sites it cites).
- The nullable first arguments are for calls that pass the `url` option instead, e.g. `lowesProduct(null, ['url' => ...])`. `rakutenProduct`, `indiamartProduct`, `menardsProduct`, `walmartProduct`, `ebayProduct` and `etsyProduct` take the id (`product_id`, `sku`, `item_id`, `listing_id`) or `url` as an option.
- Plugin doc comments no longer describe exit or proxy details (`exitProvider`); API responses no longer carry them.

No breaking changes.

## 0.16.0 (2026-10-29)

- Add `mapsReviews`: Google Maps reviews of a place in Google's sort orders (relevant, newest, highest, lowest) with exact ISO dates, original and translated text, authors, photos, owner replies and page tokens. `POST /maps/reviews`.

## 0.15.1 (2026-10-29)

- `shopeeProduct` and `shopeeSearch` docs: describe `availability` and `inStock`, sold-out variations (`models[].available`, `tierIndex`), `categories` as the breadcrumb path plus `browseCategories`, `isPixPrice` (Brazilian Pix prices) and the JSON `{"status": "not_found", ...}` answer for a product that does not exist. Signatures are unchanged.

## 0.15.0 (2026-10-29)

- 23 new plugin methods on `Client`:
  - Groceries: `krogerSearch(string $query, array $options = [])` and `krogerProduct(string $product, ...)` (Kroger and its 18 banner stores such as Ralphs and Fred Meyer, priced for one store), `instacartSearch(string $query, ...)` and `instacartProduct(string $product, ...)` (any retailer on Instacart, priced for a ZIP code), `publixSearch(string $query, ...)` and `publixProduct(string $product, ...)`.
  - E-commerce: `amazonOffers(array $options = [])` (every seller's offer for a product, by the `asin` or `url` option), `amazonSeller(array $options = [])` (a seller's public profile and feedback, by the `seller_id` or `url` option), `costcoSearch(string $query, ...)` and `costcoProduct(string $product, ...)`, `flipkartSearch(string $query, ...)` and `flipkartProduct(?string $productId, ...)`, `lazadaSearch(string $query, ...)` and `lazadaProduct(?string $itemId, ...)` (six markets, `country` option), `allegroSearch(string $query, ...)` and `allegroProduct(?string $offerId, ...)`, `falabellaSearch(?string $query, ...)` and `falabellaProduct(array $options = [])` (Chile, Colombia and Peru), `magazineluizaSearch(?string $query, ...)` and `magazineluizaProduct(array $options = [])`.
  - Google: `googleAiMode(string $q, ...)` (the AI Mode answer with the pages it cites) and `googleLens(string $url, ...)` (Google Lens visual matches for an image URL).
  - AI: `gemini(string $prompt, ...)` (Google Gemini's answer with its citations and sources).
- The first argument of `flipkartProduct`, `lazadaProduct`, `allegroProduct`, `falabellaSearch` and `magazineluizaSearch` is nullable, for calls that pass the `url` option instead: `allegroProduct(null, ['url' => ...])`. `falabellaProduct` and `magazineluizaProduct` take the `product_id` or `url` option.
- `instacartSearch` needs the `retailer` option (the retailer's Instacart slug, e.g. `'costco'`); the API answers 400 without it. `instacartProduct` takes it too, unless `$product` is a link that names the retailer.
- `sheinSearch` docs: results also carry `reviewCountText`, and the price filters apply to `price`.

No breaking changes.

## 0.14.1 (2026-10-25)

- `serp()` option `captcha_pause` docs: the API ignores it; the option is kept for compatibility. CAPTCHAs are handled server-side by retrying from other exits.

## 0.14.0 (2026-10-23)

- 16 new plugin methods on `Client`:
  - Google: `googleHotels(string $q, array $options = [])` (Google Hotels search with stay prices, ratings and amenities), `googleHotelsProperty(string $propertyToken, ...)` (one property's prices from every booking site), `googleNews(?string $q, ...)` (a search, or a section with the `topic` option), `googleAdsTransparency(array $options = [])` (an advertiser's ads from the Ads Transparency Center, picked with the `advertiser` or `domain` option) and `googleAdsTransparencyAdvertisers(string $q, ...)` (advertiser lookup by name).
  - E-commerce: `shopeeSearch(?string $q, ...)` and `shopeeProduct(?string $url, ...)` (Shopee in eight markets, `country` option), `taobaoSearch(?string $q, ...)` and `taobaoProduct(?string $itemId, ...)` (Taobao and Tmall), `smythsInventory(string $code, ...)`, `smythsDetails(string $code, ...)`, `smythsSearch(string $query, ...)` and `smythsCategory(string $category, ...)` (Smyths Toys UK), `wishSearch(string $query, ...)` and `wishProduct(string $product, ...)`.
  - Jobs: `upworkJobs(?string $q, ...)`.
- The first argument of `googleNews`, `shopeeSearch`, `shopeeProduct`, `taobaoSearch`, `taobaoProduct` and `upworkJobs` is nullable, for calls that pass another input instead: `googleNews(null, ['topic' => 'technology'])`, `shopeeProduct(null, ['shop_id' => ..., 'item_id' => ...])`, `taobaoProduct(null, ['url' => ...])`, `upworkJobs(null, ['sort' => 'recency'])` for the newest jobs.
- `temuSearch` and `temuProduct` are deprecated: Temu's plugin is unlisted. They are kept for compatibility with the same signatures, now defined on `Client` instead of `PluginsTrait`, and are no longer listed in the README.
- `googleShopping` docs: result cards also carry `currencyCode` and Google's own product ids (`productId`, `catalogId`, `offerId`).

No breaking changes.

## 0.13.0 (2026-10-23)

- New `getMarkdown(string $url, array $options = [])` returns the rendered page as clean Markdown for LLMs, agents and RAG pipelines: headings, lists, tables, absolute links, images with their alt text and code blocks, without scripts, styles, navigation, footers, forms or hidden elements. It sends `markdown=true` to `/getPageSource` and is billed like an HTML call.
- The `main_content_only` option (default `true`) keeps only the page's main content, without navigation, site header, footer and sidebars; pass `false` to convert the whole page. The method also takes the `proxy_country`, `time_sleep`, `method`, `value`, `method_timeout` and `steps` options, like `getPageSource()`.
- A target page that answers 404 or 410 throws `TargetNotFoundException`, as with `getPageSource()`; the not-found page, as Markdown, is on `->html`.

No breaking changes.

## 0.12.0 (2026-10-15)

- `googleImages` takes the `time_range` option (`'hour'`, `'day'`, `'week'`, `'month'` or `'year'`) to return only the images Google found in that recent period, so a query scanned on a schedule returns only what is new. For a fixed window pass `date_from` and/or `date_to` (`'YYYY-MM-DD'`) instead; the API answers 400 when `time_range` is combined with either.

No breaking changes.

## 0.11.1 (2026-10-15)

- `getImage` docs: the API now returns the image's original bytes and format (JPEG, PNG, WebP, AVIF, GIF, SVG, ...) instead of a PNG re-encode. The method still returns a binary `string`.
- A missing image (the host's own 404/410) raises `TargetNotFoundException`; a URL that is not an image raises `UnsupportedContentException`. The 415 message no longer says "does not serve HTML", which was wrong for `getImage`.

## 0.11.0 (2026-10-13)

- Removed four plugin methods added in 0.10.0: `youtubeComments`, `telegramChannel`, `quoraQuestion` and `quoraProfile`. Those plugins are no longer offered through the SDKs; `plugin(path, params)` still reaches any endpoint your account can use.

## 0.10.1 (2026-10-13)

- `tiktokShopSearch` takes its keyword as optional, so a category-only search works (`category` option).
- `aldiAuSpecials` takes `category`: a Special Buys drop date such as `2026-10-14`.
- `capterraSearch` no longer offers `page` and `appStoreReviews` no longer offers `lang`; the API ignored both for those calls.
- Method docs say "proxy country" where they said "exit-IP country", and drop internal routing notes.

## 0.10.0 (2026-10-13)

- 104 new plugin methods on `ScrapeUnblocker\Client`, one for every public plugin endpoint: e-commerce (Walmart, Target, Best Buy, Home Depot, Etsy, Temu, SHEIN, Zalando, AliExpress, Alibaba, 1688, TikTok Shop, Amazon Best Sellers and reviews), groceries (Woolworths, Coles, ALDI Australia), travel (Booking.com reviews, Airbnb listings and reviews, Tripadvisor), Google (Trends, Shopping, Jobs, Maps place details), Bing / DuckDuckGo / Yahoo / Brave search and images, real estate (Zillow, Redfin, Rightmove, Idealista, ImmobilienScout24), vehicles (mobile.de, AutoScout24), jobs (Indeed, Glassdoor, Naukri, Wellfound, company career sites), reviews and companies (Trustpilot, G2, Capterra, Product Hunt, Crunchbase), Yelp, Naver Place, Google Play, the App Store, YouTube, Spotify, Similarweb, Ahrefs and Semrush. The README lists them by category; every parameter is on the docs plugin pages.
- Each method takes the plugin's main input positionally and the rest in an options array keyed by the API's parameter names; options left out are not sent, so the API's defaults apply. Methods for one mode of a multi-mode endpoint set the mode themselves (`woolworthsProduct('888137')`, `spotifyArtist(...)`).
- New `plugin($path, $params)` calls any plugin endpoint by path. A list value is sent as a repeated query parameter (`stars=4&stars=5`) instead of PHP's `stars[0]=4` form.

No breaking changes.

## 0.9.0 (2026-10-07)

- New `BudgetExceededException` (extends `PaymentRequiredException`): thrown when the API answers a 402 with `User set budget exceeded` - this billing period's spend has reached the monthly budget limit you set in your [profile](https://app.scrapeunblocker.com/dashboard/profile) (EUR, excluding VAT). The key works again at the start of the next billing period, or within about a minute after you raise or remove the limit. Like the other billing blocks it is not billed and never retried.

No breaking changes: `catch (PaymentRequiredException $e)` still catches it. Before, this body fell back to a plain `PaymentRequiredException`.

## 0.8.0 (2026-10-06)

- `getParsed()` on a page that rendered but held no structured data now returns a `ParsedPage` instead of throwing. The API answers this with a 200 again (billed like `getPageSource()`), and `ParsedPage` carries the new properties `dataExtracted` (false here), `detail` (the API's explanation) and `html` (the rendered page). A normal parse has `dataExtracted` true and `html` null. The same answer now covers a parser failure on the API side.
- `NoDataExtractedException` is deprecated: the API no longer sends the 422 `no_data_extracted`. The class stays in the package so existing `catch` blocks still resolve.

Behaviour change: code that caught `NoDataExtractedException` from `getParsed()` should check `$result->dataExtracted` instead.

## 0.7.1 (2026-09-30)

- New `NoDataExtractedException` (extends `ValidationException`): thrown by `getParsed()` when the page rendered but no structured data could be extracted from it. The API answers 422 with `{"error": "no_data_extracted", "detail": ...}`; the exception carries `detail`. The call is not billed and is never retried - use `getPageSource()` for the HTML. Before, this came back as a billed 200 with empty `data`.
- A dead URL fetched with `getParsed()` throws `TargetNotFoundException` with `html` null (the body is the parsed-data JSON, on `body`).

## 0.7.0 (2026-09-30)

- New `TargetNotFoundException` (extends `NotFoundException`): thrown by `getPageSource()`, `getParsed()` and `getPageWithCookies()` when the target page itself answers 404 or 410. The API now passes the target's own status through instead of a 200, marked with the `X-Origin-Status` header. The exception carries `originStatus`, the not-found page on `html` and `destinationUrl`. It is never retried, and the call is billed like any delivered page.
- A custom `transport` may return `headers` alongside `status` and `body`.

Behaviour change: a dead target URL used to return its not-found page as a normal string; it now throws `TargetNotFoundException`. `catch (NotFoundException $e)` still catches it. A 404 without `X-Origin-Status` is the API's own and stays a plain `NotFoundException`.

## 0.6.0 (2026-09-24)

- `googleImages()` takes a `pages` option (1-5): fetch up to five Google Images result pages of ~100 results each in one call. Each page fetched is billed as one request; the response's `pagesFetched` says how many. The Google market now follows `proxy_country` automatically, so `gl` is only an optional override, and `max_results` is an optional cap up to 500.

No breaking changes.

## 0.5.0 (2026-09-17)

- Added `$su->googleImages($keyword, [...])` for the new Google Images plugin (`POST /images/google-search`): returns Google Images results as an array - each with the full-size `imageUrl` and its `sourceDomain`, plus the source page URL, title, source name, thumbnail URL, pixel dimensions and file size. Options: `gl` (ISO-2 lowercase market), `max_results` (1-100) and `proxy_country` (ISO-2).

No breaking changes.

## 0.4.0 (2026-09-16)

- Added the Southwest Airlines flights plugin: `$su->southwest->flights([...])` posts to `/flights/southwest-quotes` and returns the raw booking / shopping JSON. Parameters: `origin` and `dest` (IATA codes), `depart_date` (`YYYY-MM-DD`), optional `return_date` (omit for one-way), `adults` (1-8, default 1), `fare_type` (`dollars` or `points`, default `dollars`), `proxy_country` (default `US`) and `max_attempts` (1-5, default 3). Mirrors the existing `skyscanner` namespace.

No breaking changes.

## 0.3.0 (2026-09-08)

- Added `tiktokProfile()`, `tiktokVideo()`, `tiktokHashtag()`, `tiktokSearch()` and `tiktokComments()` for the new TikTok plugin: a creator's exact follower / like / video counts with their newest videos (up to 200), any video or photo post with exact plays, likes, comments, shares, saves and reposts, hashtags, music, play / download URLs, subtitle tracks and an optional transcript, a hashtag's total views and videos with its videos, keyword search in TikTok's own ranking, and the comments of any post. No login.

## 0.2.1 (2026-09-02)

- Added `metaAdLibrary()` for the new Meta Ad Library plugin (`/ads/meta-ad-library`). `metaAdLibrary($advertiser, $options)` returns an advertiser's Meta (Facebook) Ad Library ads as an array. Options: `country`, `active_status`, `media_type` and `max_ads`; omitted options are dropped and the API applies its own defaults.

No breaking changes.

## 0.2.0 (2026-08-29)

- Added a `steps` option to `getPageSource()`: an ordered list of browser actions run in a real browser after the page loads - `wait_for`, `wait_for_text`, `wait`, `click`, `type`, `select`, `press_key` and `scroll` - so you can fill a form, submit it and wait for results in one call. Steps are JSON-encoded into the request. They run once and are non-idempotent; a failing step comes back as HTTP 422 and raises `ValidationException`, whose `$body` holds `{ error: "step_failed", step_index, action, reason, selector, html }`.
- Added `listElements()`, which sends `list_elements=true` and returns the page's elements as an array (`{ url, count, elements: [...] }`) instead of HTML. It takes the same browser options as `getPageSource()`, including `steps`.

No breaking changes.

## 0.1.9 (2026-08-28)

- Added `amazonProduct()` and `amazonSearch()` for the new Amazon plugin. `amazonProduct(['asin' => ...] or ['url' => ...])` returns one product - title, brand, numeric price and currency, list price and savings, availability, rating, review count, seller, feature bullets, categories and images. `amazonSearch($keyword, $options)` returns a keyword search's cards - asin, title, price, list price, rating, review count, a clean product URL, image and the sponsored/prime flags - on any of 20 regional marketplaces.
- Prices come back in the right currency automatically: `proxy_country` defaults to the marketplace's home country (amazon.com -> US, amazon.de -> DE), pinning the exit over our ISP pool.

## 0.1.8 (2026-07-31)

- Added `ebaySearch()` for the new eBay Search plugin: listings from any of the 19 regional eBay marketplaces as structured JSON - title, numeric price and currency, condition with a normalised `conditionCode`, seller username and feedback, shipping cost, sold/watcher/bid counts, image and a clean item URL.
- Filters map straight onto the plugin: `marketplace`, `condition`, `sort`, `listing_type`, `min_price`/`max_price`, `free_shipping`, `seller`, `category`, plus `page`/`page_size` (60, 120 or 240).
- The response carries `exactMatches`; it is `false` when eBay found no match for the keyword and answered with its own loosely-related suggestions.
- Fixed the `User-Agent` version, which still reported 0.1.6 after the 0.1.7 release.

No breaking changes.

## 0.1.7 (2026-07-27)

- Registry and README links to scrapeunblocker.com now carry UTM parameters so traffic from package registries is attributable. No functional changes.

## 0.1.6 - 2026-07-23

Version jumps from 0.1.2 to 0.1.6 so all four official SDKs (Python, Node.js, Ruby, PHP) share one version number from here on. Nothing was skipped - 0.1.3 to 0.1.5 were never released for PHP.

- Added `PaymentRequiredException` for HTTP 402, which previously surfaced as a bare `ApiException` with no explanation. The three billing blocks now each get their own subclass, picked from the response body: `QuotaExceededException` (`Quota exceeded`), `CreditLimitExceededException` (`Credit limit exceeded`) and `PaymentFailedException` (`Payment failed - update payment method`). Catch `PaymentRequiredException` to handle all three.
- Added `NoSubscriptionException`, a subclass of `AuthenticationException`, for the 401 that means "the key is fine, the account has no active plan" (`No valid subscription`) as opposed to an unrecognised key.
- Added typed exceptions for the remaining documented status codes: `NotFoundException` (404), `BrowserTimeoutException` (408), `UnsupportedContentException` (415) and `ValidationException` (422). All previously threw a bare `ApiException`.
- Error messages now describe every documented status code accurately - notably 400, which also covers a missing `x-scrapeunblocker-key` header, not just a bad URL.
- Documented the full exception hierarchy in the README, including which errors are retried, which are billed, and how each 402 clears.
- Fixed the README and `oopbuySearch()` docblock claim that Oopbuy brand keywords return HTTP 422. They return a successful `200` with `keywordRejected: true` and an empty `results` array.

No breaking changes: every new class extends `ApiException`, so existing `catch (ApiException)` / `catch (ScrapeUnblockerException)` handlers keep working unchanged.

## 0.1.2 - 2026-07-22

- Added `oopbuySearch()` for the Oopbuy goods search plugin (`/goods/oopbuy-search`) - search 1688/Taobao/official channels and get products with USD and CNY prices, images and monthly sales.

## 0.1.1 - 2026-07-21

- Added `googleLocal()` for the Google Local (Maps) plugin (`/maps/google-local`).

## 0.1.0 - 2026-07-16

- Initial release: `getPageSource()`, `getParsed()`, `getPageWithCookies()`, `serp()`, `getImage()`, Skyscanner flights/hotels/car-hire plugins, typed exceptions with automatic retries.
