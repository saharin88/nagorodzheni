<?php

namespace App\Services;

use App\Models\Awardee;
use App\Models\WikipediaProfile;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WikipediaProfileSynchronizer
{
    private const string API_URL = 'https://uk.wikipedia.org/w/api.php';

    private const string USER_AGENT = 'awarded.loc/1.0 (+https://awarded.loc)';

    /**
     * Refresh the stored Wikipedia lead of one awardee when a newer stable revision exists.
     *
     * The current data is kept untouched when the article has no stable revision yet or
     * when the response cannot be parsed, so the public page keeps showing the last
     * verified lead.
     */
    public function syncAwardee(Awardee $awardee): bool
    {
        $stablePage = $this->resolveStablePage($awardee);

        if ($stablePage === null) {
            return false;
        }

        $profile = $awardee->wikipediaProfile;

        if ($profile instanceof WikipediaProfile && (int) $profile->stable_rev_id === $stablePage['stable_rev_id']) {
            $profile->forceFill(['synced_at' => now()])->save();

            return false;
        }

        $lead = $this->fetchLead($stablePage['stable_rev_id']);

        if ($lead === null || blank($lead['extract'])) {
            return false;
        }

        $awardee->wikipediaProfile()->updateOrCreate([], [
            'wiki_page_id' => $stablePage['wiki_page_id'],
            'wiki_title' => $stablePage['wiki_title'],
            'stable_rev_id' => $stablePage['stable_rev_id'],
            'extract' => $lead['extract'],
            'thumbnail_url' => $lead['thumbnail_url'],
            'page_url' => $stablePage['page_url'],
            'synced_at' => now(),
        ]);

        return true;
    }

    /**
     * @return array{wiki_page_id: int|null, wiki_title: string, stable_rev_id: int, page_url: string}|null
     */
    private function resolveStablePage(Awardee $awardee): ?array
    {
        foreach ($this->candidateTitles($awardee) as $title) {
            $response = $this->request([
                'action' => 'query',
                'format' => 'json',
                'titles' => $title,
                'prop' => 'flagged|info',
                'inprop' => 'url',
            ]);

            if ($response === null) {
                continue;
            }

            $page = $this->firstPage($response);

            if ($page === null || array_key_exists('missing', $page)) {
                continue;
            }

            $stableRevisionId = (int) ($page['flagged']['stable_revid'] ?? 0);

            if ($stableRevisionId <= 0) {
                continue;
            }

            $pageUrl = $this->sanitizeUrl(
                is_string($page['canonicalurl'] ?? null) ? $page['canonicalurl'] : null,
                allowedHosts: ['uk.wikipedia.org']
            );

            if ($pageUrl === null) {
                continue;
            }

            return [
                'wiki_page_id' => isset($page['pageid']) ? (int) $page['pageid'] : null,
                'wiki_title' => is_string($page['title'] ?? null) ? $page['title'] : $title,
                'stable_rev_id' => $stableRevisionId,
                'page_url' => $pageUrl,
            ];
        }

        return null;
    }

    /**
     * @return array{extract: string, thumbnail_url: string|null}|null
     */
    private function fetchLead(int $stableRevisionId): ?array
    {
        $response = $this->request([
            'action' => 'parse',
            'format' => 'json',
            'oldid' => (string) $stableRevisionId,
            'prop' => 'text|images',
            'section' => '0',
            'disableeditsection' => '1',
        ]);

        if ($response === null) {
            return null;
        }

        $html = $response['parse']['text']['*'] ?? null;

        if (! is_string($html) || $html === '') {
            return null;
        }

        $xpath = $this->buildXpath($html);

        if (! $xpath instanceof DOMXPath) {
            return null;
        }

        return [
            'extract' => $this->extractLeadText($xpath),
            'thumbnail_url' => $this->extractThumbnailUrl($xpath),
        ];
    }

    /**
     * @return list<string>
     */
    private function candidateTitles(Awardee $awardee): array
    {
        $titles = [
            $awardee->full_name_nominative,
            $awardee->full_name,
        ];

        $candidates = [];

        foreach ($titles as $title) {
            if (! is_string($title) || blank($title)) {
                continue;
            }

            $normalized = trim(preg_replace('/\s+/u', ' ', $title) ?? $title);

            if ($normalized === '' || in_array($normalized, $candidates, true)) {
                continue;
            }

            $candidates[] = $normalized;
        }

        return $candidates;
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
                ->retry([200, 500], throw: false)
                ->get(self::API_URL, $query);
        } catch (\Throwable $exception) {
            Log::warning('Wikipedia API request failed.', [
                'query' => $query,
                'exception' => $exception,
            ]);

            return null;
        }

        if (! $response->ok()) {
            Log::warning('Wikipedia API request returned a non-success status.', [
                'query' => $query,
                'status' => $response->status(),
            ]);

            return null;
        }

        $decoded = $response->json();

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>|null
     */
    private function firstPage(array $response): ?array
    {
        $pages = $response['query']['pages'] ?? null;

        if (! is_array($pages) || $pages === []) {
            return null;
        }

        $page = reset($pages);

        return is_array($page) ? $page : null;
    }

    private function buildXpath(string $html): ?DOMXPath
    {
        $document = new DOMDocument;

        libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();

        if (! $loaded) {
            return null;
        }

        return new DOMXPath($document);
    }

    private function extractLeadText(DOMXPath $xpath): string
    {
        $nodes = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' mw-parser-output ')]/p");

        if ($nodes === false) {
            return '';
        }

        foreach ($nodes as $node) {
            $text = $this->sanitizeLeadText($node->textContent ?? '');

            if (mb_strlen($text, 'UTF-8') >= 40) {
                return $text;
            }
        }

        return '';
    }

    private function extractThumbnailUrl(DOMXPath $xpath): ?string
    {
        $image = $xpath->query("//table[contains(concat(' ', normalize-space(@class), ' '), ' infobox ')]//img[1]");

        if ($image === false || $image->length === 0) {
            $image = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' mw-parser-output ')]//img[1]");
        }

        if ($image === false || $image->length === 0) {
            return null;
        }

        $node = $image->item(0);

        if (! $node instanceof DOMElement) {
            return null;
        }

        $src = trim($node->getAttribute('src'));

        if ($src === '') {
            $src = trim($node->getAttribute('data-src'));
        }

        return $this->sanitizeUrl($src, ['upload.wikimedia.org', 'commons.wikimedia.org', 'uk.wikipedia.org'], 'uk.wikipedia.org');
    }

    private function sanitizeLeadText(string $text): string
    {
        $text = preg_replace('/\[[^]]+]/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * @param  list<string>  $allowedHosts
     */
    private function sanitizeUrl(?string $url, array $allowedHosts, ?string $relativeHost = null): ?string
    {
        if (! is_string($url) || blank($url)) {
            return null;
        }

        $url = trim($url);

        if (str_starts_with($url, '//')) {
            $url = 'https:'.$url;
        } elseif ($relativeHost !== null && str_starts_with($url, '/')) {
            $url = sprintf('https://%s%s', $relativeHost, $url);
        }

        $url = Str::sanitizeUrl($url);

        if (blank($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme !== 'https' || $host === '') {
            return null;
        }

        foreach ($allowedHosts as $allowedHost) {
            $allowedHost = strtolower($allowedHost);

            if ($host === $allowedHost || str_ends_with($host, '.'.$allowedHost)) {
                return $url;
            }
        }

        return null;
    }
}
