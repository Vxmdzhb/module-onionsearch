<?php
declare(strict_types=1);

namespace AstrX\OnionSearch;

/**
 * The onion bridge: a zero-dependency HTTP client for the standalone
 * onioncrawler JSON API. No curl, no Composer — a plain `file_get_contents`
 * over an http stream context with a short timeout. AstrX talks only to the
 * loopback engine; the engine owns the Tor SOCKS hop.
 *
 * SECURITY MODEL
 * --------------
 *   * The host + scheme come only from {@see OnionSearchConfig} (operator-
 *     trusted, normalised to an http(s) origin). The end user controls only `q`
 *     and `page`; `q` is rawurlencode()d and `page` is cast to int, so neither
 *     can escape the query string or reach the host/scheme. No SSRF surface.
 *   * Every network failure is swallowed (the `@` keeps the warning out of
 *     AstrX's error mask, where it would otherwise become an HTTP 500) and
 *     surfaces as a friendly `ok => false` payload — never a crash.
 *   * Results are CRAWLED, UNTRUSTED .onion content. Every text field is
 *     decoded, strip_tags()'d and whitespace-collapsed here, so the array
 *     returned to the controller contains NO markup at all. The template then
 *     renders each field through plain `{{ }}` (HTML-escaped) as a second,
 *     authoritative boundary. Result URLs are reduced to a safe href (http/https
 *     only, else `#`) so a hostile `javascript:` URL can never land in an anchor.
 *
 * This class has NO AstrX dependencies beyond {@see OnionSearchConfig}, so it
 * can be exercised in isolation (see tests/bridge_test.php).
 *
 * MIRRORS: the engine groups the same page found under several .onion
 * addresses into one result and lists the other addresses as its `mirrors`.
 * They are untrusted URLs like the rest, cleaned and reduced to safe hrefs.
 *
 * MIRROR SETS: when the engine knows the site's own list of addresses
 * (its /mirrors.txt), each result says what its address is to the site:
 * `status` is `primary` or `mirror` (on the site's list), `clone` (copies the
 * site without being on its list: possibly phishing), `unverified` (nobody
 * publishes a list), or '' (no set). `mirror_of` is the site's main address
 * when it isn't this one. `clones` are copies of the page on unlisted
 * addresses; they carry no href, so the page never links to them.
 *
 * @phpstan-type Mirror array{url:string,href:string}
 * @phpstan-type Clone array{url:string}
 * @phpstan-type Result array{title:string,url:string,href:string,host:string,snippet:string,mirrors:list<Mirror>,status:string,mirror_of:string,clones:list<Clone>,category:string}
 */
final class OnionSearchClient
{
    public function __construct(private readonly OnionSearchConfig $config) {}

    /**
     * Query the backend and return a fully-sanitised, render-ready view model.
     *
     * @return array{
     *   ok: bool,
     *   total: int,
     *   page: int,
     *   page_size: int,
     *   more: bool|null,
     *   results: list<Result>
     * }
     *
     * `more`: whether the next page has results, as the engine says, or null
     * from an engine too old to say (the caller then works it out from total).
     */
    public function search(string $query, int $page, string $category = ''): array
    {
        $page = max(1, $page);
        [$query, $category] = self::splitCategory($query, $category);

        $raw = $this->fetch($query, $page, $category);
        if ($raw === null) {
            return $this->unavailable($page);
        }

        /** @var mixed $data */
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return $this->unavailable($page);
        }

        return [
            'ok'        => true,
            'total'     => max(0, self::i($data['total'] ?? null)),
            'page'      => max(1, self::i($data['page'] ?? null, $page)),
            // onioncrawler's API paginates with `per_page`, not `page_size`.
            'page_size' => max(1, self::i($data['per_page'] ?? null, $this->config->perPage())),
            'more'      => is_bool($data['more'] ?? null) ? $data['more'] : null,
            'results'   => $this->mapResults($data['results'] ?? null),
        ];
    }

    /**
     * Perform the GET. Returns the raw body, or null on any transport error /
     * timeout. `@` suppression is deliberate: a connection-refused warning is
     * in AstrX's error mask and would be promoted to a 500 otherwise.
     */
    private function fetch(string $query, int $page, string $category = ''): ?string
    {
        $url = $this->config->baseUrl()
            . '/api/search?q=' . rawurlencode($query)
            . '&page=' . $page
            . ($category !== '' ? '&cat=' . $category : '')
            // Mirrors grouped (the engine's default, said for older engines).
            . '&collapse=1';

        $context = stream_context_create(['http' => [
            'method'          => 'GET',
            'timeout'         => $this->config->timeoutSeconds(),
            'ignore_errors'   => true,   // read the body even on a 4xx/5xx status
            'follow_location' => 0,      // never chase a redirect (SSRF hardening)
            'max_redirects'   => 0,
            'header'          => "Accept: application/json\r\nConnection: close\r\n",
        ]]);

        $raw = @file_get_contents($url, false, $context);
        return is_string($raw) ? $raw : null;
    }

    /**
     * Project the untrusted JSON `results` array onto the sanitised view model.
     *
     * @return list<Result>
     */
    private function mapResults(mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $url = self::cleanText(self::s($row['url'] ?? null));
            $out[] = [
                'title'   => self::cleanText(self::s($row['title'] ?? null)),
                'url'     => $url,
                'href'    => self::safeHref($url),
                'host'    => self::cleanText(self::s($row['host'] ?? null)),
                // onioncrawler strips <mark> in its API already; we strip again
                // defensively so untrusted content can never carry markup through.
                'snippet' => self::cleanText(self::s($row['snippet'] ?? null)),
                'mirrors' => self::mapMirrors($row['mirrors'] ?? null),
                'status'  => self::mirrorStatus($row['mirror_status'] ?? null),
                'mirror_of' => self::onionHost(self::s($row['mirror_of'] ?? null)),
                'clones'  => self::mapClones($row['clones'] ?? null),
                'category' => in_array($c = self::s($row['category'] ?? null), self::CATEGORIES, true) ? $c : '',
            ];
        }
        return $out;
    }

    /** The kinds of site the engine tells apart (onioncrawler's category.rs). */
    public const array CATEGORIES = ['forum', 'market', 'wiki', 'mail', 'search', 'blog', 'chat'];

    /**
     * A `cat:forum` word in the query becomes the kind filter (it wins over
     * `$category`); an unknown kind is dropped.
     *
     * @return array{0:string, 1:string}
     */
    public static function splitCategory(string $query, string $category = ''): array
    {
        if (preg_match('/(?:^|\s)cat:([a-z]+)(?=\s|$)/i', $query, $m) === 1) {
            $category = strtolower($m[1]);
            $query = trim((string) preg_replace('/\s+/', ' ', str_replace($m[0], ' ', $query)));
        }
        return [$query, in_array($category, self::CATEGORIES, true) ? $category : ''];
    }

    /** The most mirrors shown under one result. */
    public const int MAX_MIRRORS = 50;

    /**
     * The other addresses of a result, cleaned like its own URL.
     *
     * @return list<Mirror>
     */
    private static function mapMirrors(mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $url = self::cleanText(self::s($row));
            if ($url === '') {
                continue;
            }
            $out[] = ['url' => $url, 'href' => self::safeHref($url)];
            if (count($out) >= self::MAX_MIRRORS) {
                break;
            }
        }
        return $out;
    }

    /** The statuses an address can have in its mirror set. */
    public const array STATUSES = ['primary', 'mirror', 'clone', 'unverified'];

    private static function mirrorStatus(mixed $v): string
    {
        return is_string($v) && in_array($v, self::STATUSES, true) ? $v : '';
    }

    /** A v3 onion address, or '' for anything else. */
    private static function onionHost(string $v): string
    {
        $v = strtolower(trim($v));
        return preg_match('/^[a-z2-7]{56}\.onion$/', $v) === 1 ? $v : '';
    }

    /**
     * The unlisted copies of a result: shown as text, never linked.
     *
     * @return list<Clone>
     */
    private static function mapClones(mixed $rows): array
    {
        $out = [];
        foreach (self::mapMirrors($rows) as $m) {
            $out[] = ['url' => $m['url']];
        }
        return $out;
    }

    /**
     * @return array{ok:bool,total:int,page:int,page_size:int,more:bool|null,results:list<Result>}
     */
    private function unavailable(int $page): array
    {
        return [
            'ok'        => false,
            'total'     => 0,
            'page'      => $page,
            'page_size' => $this->config->perPage(),
            'more'      => false,
            'results'   => [],
        ];
    }

    /**
     * Reduce an untrusted string to tag-free plain text: decode entities first
     * (so an entity-hidden `<script>` is surfaced), strip ALL tags, then
     * collapse whitespace. The result contains no `<`/`>` markup, so even before
     * the template's `{{ }}` escaping nothing raw from the engine survives.
     */
    private static function cleanText(string $s): string
    {
        if ($s === '') {
            return '';
        }
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = strip_tags($s);
        $collapsed = preg_replace('/\s+/u', ' ', $s);
        return trim(is_string($collapsed) ? $collapsed : $s);
    }

    /**
     * A link target safe to drop into an href: the URL only if it is http(s),
     * otherwise `#`. Blocks javascript:/data: and other scheme-based XSS.
     */
    private static function safeHref(string $url): string
    {
        if ($url === '') {
            return '#';
        }
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $scheme = is_string($scheme) ? strtolower($scheme) : '';
        return in_array($scheme, ['http', 'https'], true) ? $url : '#';
    }

    /** Cast mixed→string safely (PHPStan level 10). */
    private static function s(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }

    /** Cast mixed→int safely (PHPStan level 10). */
    private static function i(mixed $v, int $default = 0): int
    {
        return is_int($v) ? $v : (is_numeric($v) ? (int) $v : $default);
    }
}
