<?php

namespace App\Services;

use App\Contracts\DecreeHtmlFetcher;
use App\Contracts\RadaAwardDecreeListParser as RadaAwardDecreeListParserContract;
use App\Exceptions\DecreeParseException;
use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Str;
use Throwable;

class RadaAwardDecreeListParser implements RadaAwardDecreeListParserContract
{
    private const int MAX_PAGES = 100;

    public function __construct(
        private readonly DecreeHtmlFetcher $htmlFetcher,
    ) {}

    /**
     * @return list<array{number: string, url: string, date: string, title: string, type: string, has_text: bool}>
     */
    public function getDecrees(string $listUrl): array
    {
        $baseUrl = (string) preg_replace('#/page\d+$#', '', $listUrl);
        /** @var array<string, array{number: string, url: string, date: string, title: string, type: string, has_text: bool}> $decrees */
        $decrees = [];
        $page = 1;

        while ($page <= self::MAX_PAGES) {
            $pageUrl = $page === 1 ? $listUrl : $baseUrl.'/page'.$page;
            $document = $this->parseDocument($this->htmlFetcher->fetchFreshHtml($pageUrl), $listUrl);
            $items = $document->querySelectorAll('.docs .doc-list .doc');

            if ($items->length === 0 && $document->querySelector('.docs') === null) {
                throw new DecreeParseException(__('Unable to parse the decree list [:url].', ['url' => $listUrl]));
            }

            foreach ($items as $item) {
                $decree = $this->parseItem($item, $listUrl);

                if ($decree !== null) {
                    $decrees[$decree['number']] ??= $decree;
                }
            }

            if ($document->querySelector('ul.pagination') === null) {
                break;
            }

            $lastPage = $this->getLastPage($document);

            if ($lastPage <= $page) {
                break;
            }

            $page++;
        }

        return array_values($decrees);
    }

    /**
     * @return array{number: string, url: string, date: string, title: string, type: string, has_text: bool}|null
     */
    private function parseItem(Element $item, string $listUrl): ?array
    {
        $link = $item->querySelector('a[href]');

        if ($link === null) {
            return null;
        }

        $href = trim((string) $link->getAttribute('href'));
        $title = Str::squish((string) $link->textContent);

        if ($href === '' || $title === '') {
            return null;
        }

        $url = $this->absoluteUrl($href, $listUrl);
        $date = $this->parseDate($item);

        if ($date === null) {
            return null;
        }

        $number = $this->parseNumber($item, $url);

        if ($number === '') {
            return null;
        }

        $type = Str::squish((string) $item->querySelector('.doc-card em')?->textContent);
        $imgTitle = (string) ($link->querySelector('img')?->getAttribute('title') ?? '');
        $itemText = Str::squish((string) $item->textContent);
        $hasText = ! str_contains($imgTitle, 'відсутній')
            && mb_stripos($itemText, 'формація відсутня') === false;

        return [
            'number' => $number,
            'url' => $url,
            'date' => $date,
            'title' => $title,
            'type' => $type,
            'has_text' => $hasText,
        ];
    }

    private function parseDate(Element $item): ?string
    {
        $dateText = Str::squish((string) $item->querySelector('.doc-card span')?->textContent);

        if (preg_match('/^(?<day>\d{1,2})\.(?<month>\d{1,2})\.(?<year>\d{4})$/u', $dateText, $matches) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat(
                '!d.m.Y',
                sprintf('%02d.%02d.%04d', (int) $matches['day'], (int) $matches['month'], (int) $matches['year']),
            )->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function parseNumber(Element $item, string $url): string
    {
        $strong = Str::squish((string) $item->querySelector('.doc-card strong')?->textContent);
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $id = '';

        if (preg_match('~/laws/show/(?<id>[^/?#]+/[^/?#]+)~u', $path, $matches) === 1) {
            $id = rawurldecode($matches['id']);
        }

        if (! str_contains($strong, '/') && preg_match('/^(?<number>.+?)\/(?<year>\d{2,4})$/u', $id, $parts) === 1) {
            return $parts['number'].'/'.$parts['year'];
        }

        if ($strong !== '') {
            return $strong;
        }

        return $id;
    }

    private function absoluteUrl(string $href, string $baseUrl): string
    {
        if (str_starts_with($href, 'http://') || str_starts_with($href, 'https://')) {
            return $href;
        }

        $scheme = (string) (parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https');
        $host = (string) (parse_url($baseUrl, PHP_URL_HOST) ?: 'zakon.rada.gov.ua');

        return $scheme.'://'.$host.'/'.ltrim($href, '/');
    }

    private function parseDocument(string $html, string $listUrl): HTMLDocument
    {
        try {
            return HTMLDocument::createFromString($html, LIBXML_NOERROR);
        } catch (Throwable $exception) {
            throw new DecreeParseException(
                __('Unable to parse the decree list [:url].', ['url' => $listUrl]),
                previous: $exception,
            );
        }
    }

    private function getLastPage(HTMLDocument $document): int
    {
        $lastPage = 1;

        foreach ($document->querySelectorAll('ul.pagination a[href]') as $link) {
            $href = (string) $link->getAttribute('href');

            if (preg_match('#/page(?<page>\d+)$#u', $href, $matches) === 1) {
                $lastPage = max($lastPage, (int) $matches['page']);
            }
        }

        return $lastPage;
    }
}
