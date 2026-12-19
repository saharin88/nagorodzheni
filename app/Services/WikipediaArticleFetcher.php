<?php

namespace App\Services;

use App\Contracts\WikipediaArticleFetcher as WikipediaArticleFetcherContract;
use App\Data\WikipediaArticleData;
use App\Exceptions\WikipediaArticleFetchException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Loads the full text and the lead image of a Ukrainian Wikipedia article.
 *
 * The administrator chooses the article title, so the client stays a thin wrapper
 * around the MediaWiki API: it resolves redirects, rejects missing, invalid and
 * disambiguation pages and returns the plain text extract with the page thumbnail.
 */
class WikipediaArticleFetcher implements WikipediaArticleFetcherContract
{
    /**
     * The log channel the profile generation writes its decisions to.
     */
    public const string LOG_CHANNEL = 'profiles';

    private const string API_URL = 'https://uk.wikipedia.org/w/api.php';

    private const string USER_AGENT = 'awarded.loc/1.0 (+https://awarded.loc)';

    /**
     * The number of characters of the article text passed to the AI agents.
     *
     * The limit is a guard against a runaway input rather than a token saving
     * measure: a biographical article is normally well below it, and a truncated
     * text is logged so the loss of facts is never silent.
     */
    private const int MAX_ARTICLE_LENGTH = 60000;

    /**
     * The width of the lead image requested from the API, in pixels.
     */
    private const int THUMBNAIL_SIZE = 640;

    /**
     * The delays between attempts of a failed API request, in milliseconds.
     *
     * @var list<int>
     */
    private const array RETRY_DELAYS = [500, 1000, 3000];

    /**
     * The total number of attempts of one API request.
     */
    private const int MAX_ATTEMPTS = 4;

    /**
     * The HTTP statuses the API may answer with while the request is still worth repeating.
     *
     * @var list<int>
     */
    private const array RETRYABLE_STATUSES = [429, 500, 502, 503, 504];

    public function fetch(string $title): WikipediaArticleData
    {
        $normalizedTitle = trim((string) preg_replace('/\s+/u', ' ', $title));

        if ($normalizedTitle === '') {
            throw new WikipediaArticleFetchException(__('The Wikipedia article title is required.'));
        }

        $response = $this->request([
            'action' => 'query',
            'format' => 'json',
            'formatversion' => '2',
            'redirects' => '1',
            'prop' => 'extracts|pageimages|pageprops|info',
            'inprop' => 'url',
            'explaintext' => '1',
            'exlimit' => '1',
            'exsectionformat' => 'plain',
            'piprop' => 'thumbnail',
            'pithumbsize' => (string) self::THUMBNAIL_SIZE,
            'titles' => $normalizedTitle,
        ]);

        if ($response === null) {
            throw new WikipediaArticleFetchException(__('Unable to reach Wikipedia. Please try again later.'));
        }

        $page = $this->firstPage($response);

        if ($page === null) {
            $this->log('warning', 'Wikipedia article: the title resolved to no page.', [
                'wiki_title' => $normalizedTitle,
            ]);

            throw new WikipediaArticleFetchException(__('Unable to find a Wikipedia article by this title.'));
        }

        if ($this->isDisambiguation($page)) {
            $this->log('warning', 'Wikipedia article: the title resolved to a disambiguation page.', [
                'wiki_title' => $normalizedTitle,
            ]);

            throw new WikipediaArticleFetchException(__('The Wikipedia page is a disambiguation page. Choose the exact article title.'));
        }

        if (! empty($page['missing']) || ! empty($page['invalid'])) {
            $this->log('warning', 'Wikipedia article: the title does not exist.', [
                'wiki_title' => $normalizedTitle,
            ]);

            throw new WikipediaArticleFetchException(__('Unable to find a Wikipedia article by this title.'));
        }

        $resolvedTitle = is_string($page['title'] ?? null) && filled($page['title'])
            ? $page['title']
            : $normalizedTitle;

        $extract = is_string($page['extract'] ?? null) ? trim($page['extract']) : '';

        if ($extract === '') {
            $this->log('warning', 'Wikipedia article: the page has no text extract.', [
                'wiki_title' => $resolvedTitle,
            ]);

            throw new WikipediaArticleFetchException(__('The Wikipedia article has no text to generate a biography from.'));
        }

        $text = $this->limitText($extract, $resolvedTitle);
        $photoUrl = $this->thumbnailUrl($page);
        $articleUrl = $this->articleUrl($page);

        $this->log('info', 'Wikipedia article loaded.', [
            'requested_title' => $normalizedTitle,
            'wiki_title' => $resolvedTitle,
            'text_length' => mb_strlen($text, 'UTF-8'),
            'photo_url' => $photoUrl,
            'article_url' => $articleUrl,
        ]);

        return new WikipediaArticleData($resolvedTitle, $text, $photoUrl, $articleUrl);
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>|null
     */
    private function firstPage(array $response): ?array
    {
        $query = $response['query'] ?? null;
        $pages = is_array($query) ? ($query['pages'] ?? null) : null;

        if (! is_array($pages)) {
            return null;
        }

        $page = $pages[0] ?? null;

        return is_array($page) ? $page : null;
    }

    /**
     * @param  array<string, mixed>  $page
     */
    private function isDisambiguation(array $page): bool
    {
        $pageProps = $page['pageprops'] ?? null;

        return is_array($pageProps) && array_key_exists('disambiguation', $pageProps);
    }

    /**
     * @param  array<string, mixed>  $page
     */
    private function thumbnailUrl(array $page): ?string
    {
        $thumbnail = $page['thumbnail'] ?? null;
        $source = is_array($thumbnail) ? ($thumbnail['source'] ?? null) : null;

        if (! is_string($source) || blank($source)) {
            return null;
        }

        $url = Str::sanitizeUrl(trim($source));

        if (blank($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($scheme !== 'https' || ($host !== 'wikimedia.org' && ! str_ends_with($host, '.wikimedia.org'))) {
            return null;
        }

        return $url;
    }

    /**
     * Get the address of the resolved article, which the biography links to.
     *
     * @param  array<string, mixed>  $page
     */
    private function articleUrl(array $page): ?string
    {
        $candidates = [
            $page['canonicalurl'] ?? null,
            $page['fullurl'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (! is_string($candidate) || blank($candidate)) {
                continue;
            }

            $url = Str::sanitizeUrl(trim($candidate));

            if (blank($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
                continue;
            }

            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));

            if ($scheme === 'https' && ($host === 'uk.wikipedia.org' || str_ends_with($host, '.wikipedia.org'))) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Cut the article text to the input limit at a sentence boundary.
     */
    private function limitText(string $text, string $title): string
    {
        $length = mb_strlen($text, 'UTF-8');

        if ($length <= self::MAX_ARTICLE_LENGTH) {
            return $text;
        }

        $cut = mb_substr($text, 0, self::MAX_ARTICLE_LENGTH, 'UTF-8');

        $lastBoundary = max(
            (int) mb_strrpos($cut, '. '),
            (int) mb_strrpos($cut, ".\n"),
            (int) mb_strrpos($cut, '! '),
            (int) mb_strrpos($cut, '? '),
        );

        if ($lastBoundary > intdiv(self::MAX_ARTICLE_LENGTH, 2)) {
            $cut = mb_substr($cut, 0, $lastBoundary + 1, 'UTF-8');
        }

        $this->log('info', 'Wikipedia article: the text was truncated before the AI generation.', [
            'wiki_title' => $title,
            'original_length' => $length,
            'kept_length' => mb_strlen($cut, 'UTF-8'),
        ]);

        return trim($cut);
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>|null
     */
    private function request(array $query): ?array
    {
        try {
            $response = Http::acceptJson()
                ->withHeaders(['User-Agent' => self::USER_AGENT])
                ->connectTimeout(10)
                ->timeout(20)
                ->retry(
                    self::MAX_ATTEMPTS,
                    function (int $attempt, Throwable $exception): int {
                        if ($exception instanceof RequestException) {
                            $retryAfter = $exception->response->header('Retry-After');

                            if (is_numeric($retryAfter)) {
                                return min(30_000, max(500, (int) $retryAfter * 1000));
                            }
                        }

                        return self::RETRY_DELAYS[$attempt - 1] ?? 3000;
                    },
                    when: function (Throwable $exception): bool {
                        if ($exception instanceof ConnectionException) {
                            return true;
                        }

                        return $exception instanceof RequestException
                            && in_array($exception->response->status(), self::RETRYABLE_STATUSES, true);
                    },
                    throw: false,
                )
                ->get(self::API_URL, $query);
        } catch (Throwable $exception) {
            $this->log('warning', 'Wikipedia API request failed.', [
                'query' => $query,
                'exception' => $exception,
            ]);

            return null;
        }

        if (! $response->ok()) {
            $this->log('warning', 'Wikipedia API request returned a non-success status.', [
                'query' => $query,
                'status' => $response->status(),
            ]);

            return null;
        }

        $decoded = $response->json();

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Write one record to the profile generation log without ever failing the request.
     *
     * @param  array<string, mixed>  $context
     */
    private function log(string $level, string $message, array $context = []): void
    {
        try {
            $logger = Log::channel(self::LOG_CHANNEL);

            $logger->log($level, $message, $context);
        } catch (Throwable) {
            // A missing or unwritable log must not interrupt the profile generation.
        }
    }
}
