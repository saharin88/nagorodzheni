<?php

namespace App\Services;

use App\Contracts\AwardDecreeListParser as AwardDecreeListParserContract;
use App\Contracts\DecreeHtmlFetcher;
use App\Exceptions\DecreeParseException;
use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Str;
use Throwable;

class PresidentAwardDecreeListParser implements AwardDecreeListParserContract
{
    private const string DECREE_NUMBER_PATTERN = '/№\s*(?<number>\d+\/\d{4})/u';

    /**
     * The page number the search page marks its links to the other pages with.
     */
    private const string PAGE_NUMBER_PATTERN = '/[?&]page=(?<page>\d+)/u';

    /**
     * The cap on the pages one search is read from.
     *
     * The searches of the synchronizer bring a few dozen decrees each, which is two or
     * three pages, so the cap only keeps a broken pagination markup from looping.
     */
    private const int MAX_PAGES = 50;

    public function __construct(
        private readonly DecreeHtmlFetcher $htmlFetcher,
    ) {}

    /**
     * @return list<array{number: string, url: string, date?: string}>
     */
    public function getDecrees(string $listUrl): array
    {
        /** @var array<string, array{number: string, url: string, date?: string}> $decrees */
        $decrees = [];
        $pageUrl = $listUrl;

        for ($page = 1; $pageUrl !== null; $page++) {
            $document = $this->parseDocument($this->htmlFetcher->fetchFreshHtml($pageUrl), $listUrl);
            $results = $document->querySelector('.search_result_body');

            if ($results === null) {
                throw new DecreeParseException(__('Unable to parse the decree list [:url].', ['url' => $listUrl]));
            }

            foreach ($results->querySelectorAll('.doc_item') as $item) {
                $link = $item->querySelector('h3 a');

                $number = Str::match(self::DECREE_NUMBER_PATTERN, Str::squish((string) $link?->textContent));
                $url = trim((string) $link?->getAttribute('href'));

                if ($number === '' || $url === '') {
                    continue;
                }

                // A decree that moves to the next page between the requests is listed
                // twice, so the number keeps it once.
                $decree = [
                    'number' => $number,
                    'url' => $url,
                ];

                $date = $this->parseDocDate($item);

                if ($date !== null) {
                    $decree['date'] = $date;
                }

                $decrees[$number] ??= $decree;
            }

            $pageUrl = $this->getNextPageUrl($document, $listUrl, $page);
        }

        return array_values($decrees);
    }

    /**
     * Read the date of the decree from the list item, when the item carries one.
     *
     * The old decrees do not write the date in the body of the document, while the list
     * of every search gives the date the decree was signed, so the synchronizer takes it
     * from here instead of failing to parse the page.
     */
    private function parseDocDate(Element $item): ?string
    {
        $text = Str::squish((string) $item->querySelector('.doc_date')?->textContent);
        $text = trim((string) preg_replace('/\s+року$/u', '', $text));

        if (preg_match('/^(?<day>\d{1,2})\s+(?<month>[а-яіїєґ]+)\s+(?<year>\d{4})$/ui', $text, $matches) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::createFromLocaleFormat(
                '!j F Y',
                'uk',
                sprintf('%d %s %d', (int) $matches['day'], $matches['month'], (int) $matches['year']),
            )->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Get the URL of the page that follows, or null when the search has no more pages.
     *
     * The search page links every page of its result, so the highest page number among
     * its links tells whether another page exists. The pages are read one after another
     * rather than jumped to, so that a result that shifts between the requests is never
     * skipped.
     */
    private function getNextPageUrl(HTMLDocument $document, string $listUrl, int $page): ?string
    {
        if ($page >= self::MAX_PAGES) {
            return null;
        }

        $lastPage = $page;

        foreach ($document->querySelectorAll('.pagination a[href]') as $link) {
            $pageNumber = Str::match(self::PAGE_NUMBER_PATTERN, (string) $link->getAttribute('href'));

            if ($pageNumber !== '') {
                $lastPage = max($lastPage, (int) $pageNumber);
            }
        }

        if ($lastPage <= $page) {
            return null;
        }

        return $listUrl.(str_contains($listUrl, '?') ? '&' : '?').'page='.($page + 1);
    }

    private function parseDocument(string $html, string $listUrl): HTMLDocument
    {
        try {
            return HTMLDocument::createFromString($html);
        } catch (Throwable $exception) {
            throw new DecreeParseException(
                __('Unable to parse the decree list [:url].', ['url' => $listUrl]),
                previous: $exception,
            );
        }
    }
}
