<?php

namespace App\Services;

use App\Contracts\RadaDecreeHtmlFetcher as RadaDecreeHtmlFetcherContract;
use App\Exceptions\DecreeParseException;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Cookie\CookieJarInterface;
use GuzzleHttp\Cookie\SetCookie;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;
use Uri\Rfc3986\Uri;

class RadaDecreeHtmlFetcher implements RadaDecreeHtmlFetcherContract
{
    private const string ALLOWED_HOST = 'zakon.rada.gov.ua';

    /** The file that keeps the cookies the site protection hands out. */
    private const string COOKIE_FILE_PATH = 'decrees/rada/cookies.json';

    /** How many times the page the site protection interrupted is requested again. */
    private const int MAX_ATTEMPTS = 3;

    /** The seconds to wait before every attempt that follows an interrupted one. */
    private const array RETRY_DELAYS = [5, 15];

    /**
     * The markup of the pages the AWS WAF protection serves instead of the requested one.
     */
    private const array PROTECTION_PAGE_MARKERS = [
        'challenge-container',
        'captcha-container',
        'AwsWafIntegration',
        'Human Verification',
        'awswaf.com',
    ];

    private const array BROWSER_HEADERS = [
        'Sec-Ch-Ua' => '"Not)A;Brand";v="99", "Google Chrome";v="127", "Chromium";v="127"',
        'Sec-Ch-Ua-Mobile' => '?0',
        'Sec-Ch-Ua-Platform' => '"Windows"',
        'Upgrade-Insecure-Requests' => '1',
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/127.0.0.0 Safari/537.36',
        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8,application/signed-exchange;v=b3;q=0.7',
        'Sec-Fetch-Site' => 'none',
        'Sec-Fetch-Mode' => 'navigate',
        'Sec-Fetch-User' => '?1',
        'Sec-Fetch-Dest' => 'document',
        'Accept-Language' => 'uk-UA,uk;q=0.9,en-US;q=0.8,en;q=0.7',
    ];

    private ?CookieJarInterface $cookieJar = null;

    /** @var array<string, string> */
    private array $setCookieHeaders = [];

    private ?float $lastRequestAt = null;

    public function fetchHtml(string $url): string
    {
        $normalizedUrl = $this->normalizeAndValidateUrl($url);
        $filePath = $this->getCacheFilePath($normalizedUrl);

        if (Storage::disk('local')->exists($filePath)) {
            return Storage::disk('local')->get($filePath);
        }

        $html = $this->downloadHtml($normalizedUrl);

        $this->storeHtmlCache($filePath, $html, $normalizedUrl);

        return $html;
    }

    public function fetchFreshHtml(string $url): string
    {
        return $this->downloadHtml($this->normalizeAndValidateUrl($url));
    }

    private function normalizeAndValidateUrl(string $url): string
    {
        $uri = Uri::parse($url);

        if ($uri->getScheme() !== 'https') {
            throw new InvalidArgumentException(__('Only HTTPS scheme is allowed: :url', ['url' => $url]));
        }

        $host = $uri->getHost();
        if ($host === null || ! $this->isAllowedHost($host)) {
            throw new InvalidArgumentException(__('Invalid decree URL host: :url', ['url' => $url]));
        }

        return $uri->toString();
    }

    private function isAllowedHost(string $host): bool
    {
        $host = mb_strtolower($host);

        return $host === self::ALLOWED_HOST || str_ends_with($host, '.'.self::ALLOWED_HOST);
    }

    /**
     * Get the page, asking again for the attempts the site protection interrupts.
     *
     * @throws DecreeParseException when the protection keeps interrupting the request
     */
    private function downloadHtml(string $url): string
    {
        $attempt = 0;

        while (true) {
            if ($attempt > 0) {
                Sleep::sleep(self::RETRY_DELAYS[$attempt - 1]);
            }

            $attempt++;

            try {
                $html = $this->requestHtml($url);

                if (! $this->isProtectionPage($html)) {
                    return $html;
                }

                $failure = new DecreeParseException(
                    __('The site protection answered instead of the decree page [:url].', ['url' => $url])
                );
            } catch (ConnectionException $exception) {
                $failure = new DecreeParseException(
                    __('Connection error while fetching the decree [:url]: :message', [
                        'url' => $url,
                        'message' => $exception->getMessage(),
                    ]),
                    previous: $exception,
                );
            } catch (DecreeParseException $exception) {
                $failure = $exception;
            }

            if ($attempt >= self::MAX_ATTEMPTS) {
                throw $failure;
            }

            Log::warning('Retrying the decree page the site protection interrupted.', [
                'url' => $url,
                'attempt' => $attempt,
                'exception' => $failure,
            ]);
        }
    }

    private function requestHtml(string $url): string
    {
        $this->waitForRequestSlot();

        $response = Http::withHeaders(self::BROWSER_HEADERS)
            ->withOptions(['cookies' => $this->getCookieJar()])
            ->connectTimeout(15)
            ->timeout(25)
            ->get($url);

        $this->rememberCookies($response);

        $wafAction = $response->header('x-amzn-waf-action');

        if (
            $response->status() === 202
            || $response->status() === 405
            || filled($wafAction)
            || $this->isProtectionPage($response->body())
        ) {
            throw new DecreeParseException(
                __('The site protection answered instead of the decree page [:url].', ['url' => $url])
            );
        }

        if ($response->failed()) {
            throw new DecreeParseException(
                __('Unexpected decree response status [:url]: :status', [
                    'url' => $url,
                    'status' => $response->status(),
                ])
            );
        }

        return $response->body();
    }

    private function waitForRequestSlot(): void
    {
        $delayMs = max(0, (int) config('services.rada.request_delay_ms', 2500));

        if ($delayMs > 0 && $this->lastRequestAt !== null) {
            Sleep::usleep($delayMs * 1000);
        }

        $this->lastRequestAt = microtime(true);
    }

    private function isProtectionPage(string $html): bool
    {
        foreach (self::PROTECTION_PAGE_MARKERS as $marker) {
            if (str_contains($html, $marker)) {
                return true;
            }
        }

        return false;
    }

    private function getCookieJar(): CookieJarInterface
    {
        if ($this->cookieJar instanceof CookieJarInterface) {
            return $this->cookieJar;
        }

        $this->cookieJar = new CookieJar;

        foreach ($this->readStoredCookies() as $setCookieHeader) {
            $cookie = $this->parseCookie($setCookieHeader);

            if ($cookie instanceof SetCookie) {
                $this->cookieJar->setCookie($cookie);
            }
        }

        $wafToken = trim((string) config('services.rada.waf_token'));

        if ($wafToken !== '') {
            $this->cookieJar->setCookie(new SetCookie([
                'Name' => 'aws-waf-token',
                'Value' => $wafToken,
                'Domain' => self::ALLOWED_HOST,
                'Path' => '/',
                'Secure' => true,
                'HttpOnly' => true,
            ]));
        }

        return $this->cookieJar;
    }

    private function rememberCookies(Response $response): void
    {
        $setCookieHeaders = $this->getSetCookieHeaders($response);

        if ($setCookieHeaders === []) {
            return;
        }

        foreach ($setCookieHeaders as $setCookieHeader) {
            $this->setCookieHeaders[Str::before($setCookieHeader, '=')] = $setCookieHeader;
        }

        $this->storeCookies();
    }

    /**
     * @return list<string>
     */
    private function getSetCookieHeaders(Response $response): array
    {
        $setCookieHeaders = [];

        foreach ($response->headers() as $name => $values) {
            if (! is_string($name) || strcasecmp($name, 'Set-Cookie') !== 0 || ! is_array($values)) {
                continue;
            }

            foreach ($values as $value) {
                if (is_string($value)) {
                    $setCookieHeaders[] = $value;
                }
            }
        }

        return $setCookieHeaders;
    }

    /**
     * @return list<string>
     */
    private function readStoredCookies(): array
    {
        $disk = Storage::disk('local');

        try {
            if (! $disk->exists(self::COOKIE_FILE_PATH)) {
                return [];
            }

            $cookies = json_decode((string) $disk->get(self::COOKIE_FILE_PATH), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            Log::warning('Unable to read the stored decree site cookies.', ['exception' => $exception]);

            return [];
        }

        if (! is_array($cookies)) {
            return [];
        }

        $stored = [];

        foreach ($cookies as $cookie) {
            if (is_string($cookie)) {
                $stored[] = $cookie;
            }
        }

        return $stored;
    }

    private function storeCookies(): void
    {
        $cookies = [];

        foreach ($this->setCookieHeaders as $setCookieHeader) {
            $cookie = $this->parseCookie($setCookieHeader);

            if ($cookie instanceof SetCookie && ! $cookie->isExpired()) {
                $cookies[] = $setCookieHeader;
            }
        }

        try {
            Storage::disk('local')->put(self::COOKIE_FILE_PATH, json_encode($cookies, JSON_THROW_ON_ERROR));
        } catch (Throwable $exception) {
            Log::warning('Unable to store the decree site cookies.', ['exception' => $exception]);
        }
    }

    private function parseCookie(string $setCookieHeader): ?SetCookie
    {
        try {
            return SetCookie::fromString($setCookieHeader);
        } catch (Throwable $exception) {
            Log::warning('Unable to parse a decree site cookie.', [
                'cookie' => Str::before($setCookieHeader, '='),
                'exception' => $exception,
            ]);

            return null;
        }
    }

    private function getCacheFilePath(string $url): string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');

        if (preg_match('#/laws/show/(?<number>[^/]+)/(?<year>\d{2}|\d{4})(?:/|$)#u', $path, $matches) === 1) {
            $number = rawurldecode($matches['number']);
            $year = $matches['year'];
            $fullYear = strlen($year) === 2 ? '19'.$year : $year;

            return "decrees/{$fullYear}/{$number}_{$year}.html";
        }

        $cacheToken = hash('sha256', $url);

        return "decrees/rada/uncategorized/hash-{$cacheToken}.html";
    }

    private function storeHtmlCache(string $filePath, string $html, string $url): void
    {
        try {
            Storage::disk('local')->put($filePath, $html);
        } catch (Throwable $exception) {
            Log::warning('Unable to cache decree HTML on disk.', [
                'url' => $url,
                'path' => $filePath,
                'exception' => $exception,
            ]);
        }
    }
}
