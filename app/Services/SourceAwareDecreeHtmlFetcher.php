<?php

namespace App\Services;

use App\Contracts\DecreeHtmlFetcher;
use App\Contracts\PresidentDecreeHtmlFetcher as PresidentDecreeHtmlFetcherContract;
use App\Contracts\RadaDecreeHtmlFetcher as RadaDecreeHtmlFetcherContract;
use InvalidArgumentException;
use Uri\Rfc3986\Uri;

class SourceAwareDecreeHtmlFetcher implements DecreeHtmlFetcher
{
    public function __construct(
        private readonly PresidentDecreeHtmlFetcherContract $presidentFetcher,
        private readonly RadaDecreeHtmlFetcherContract $radaFetcher,
    ) {}

    public function fetchHtml(string $url): string
    {
        return $this->resolveFetcher($url)->fetchHtml($url);
    }

    public function fetchFreshHtml(string $url): string
    {
        return $this->resolveFetcher($url)->fetchFreshHtml($url);
    }

    private function resolveFetcher(string $url): DecreeHtmlFetcher
    {
        $uri = Uri::parse($url);

        if ($uri->getScheme() !== 'https') {
            throw new InvalidArgumentException(__('Only HTTPS scheme is allowed: :url', ['url' => $url]));
        }

        $host = $uri->getHost();

        if ($host === null) {
            throw new InvalidArgumentException(__('Invalid decree URL host: :url', ['url' => $url]));
        }

        $host = mb_strtolower($host);

        if ($host === 'zakon.rada.gov.ua' || str_ends_with($host, '.zakon.rada.gov.ua')) {
            return $this->radaFetcher;
        }

        if ($host === 'president.gov.ua' || str_ends_with($host, '.president.gov.ua')) {
            return $this->presidentFetcher;
        }

        throw new InvalidArgumentException(__('Invalid decree URL host: :url', ['url' => $url]));
    }
}
