<?php

namespace App\Services;

use App\Contracts\DecreeAwardeeBlockParser;
use App\Contracts\DecreeAwardeeParser;
use App\Contracts\DecreeMetaParser;
use App\Contracts\RadaDecreeHtmlFetcher as RadaDecreeHtmlFetcherContract;
use App\Exceptions\DecreeParseException;
use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Str;
use Throwable;

class RadaDecreeParser implements DecreeAwardeeParser, DecreeMetaParser
{
    private const array UKRAINIAN_MONTHS = [
        'січня' => 1, 'лютого' => 2, 'березня' => 3, 'квітня' => 4,
        'травня' => 5, 'червня' => 6, 'липня' => 7, 'серпня' => 8,
        'вересня' => 9, 'жовтня' => 10, 'листопада' => 11, 'грудня' => 12,
    ];

    private const string RADA_DATE_PATTERN = '/від\s+(?<day>\d{1,2})\.(?<month>\d{1,2})\.(?<year>\d{4})/u';

    private const string RADA_NUMBER_PATTERN = '/№\s*(?<number>\d+[А-Яа-яA-Za-z]?\/\d{2,4})/u';

    private const string RADA_URL_PATTERN = '~/laws/show/(?<number>[^/?#]+)/(?<year>\d{2,4})(?:/|$)~u';

    /** @var array<string, string> */
    private array $htmlCache = [];

    /** @var array<string, array{number: string, date: string}> */
    private array $metaCache = [];

    /** @var array<string, string> */
    private array $haystackCache = [];

    /** @var array<string, list<array{full_name: string, rank: string, award: string, is_posthumous: bool}>> */
    private array $awardeesCache = [];

    public function __construct(
        private readonly RadaDecreeHtmlFetcherContract $htmlFetcher,
        private readonly DecreeAwardeeBlockParser $awardeeBlockParser,
    ) {}

    /**
     * Use the already fetched page of the decree instead of asking the fetcher again.
     */
    public function preloadHtml(string $decreeUrl, string $html): void
    {
        $this->htmlCache[$decreeUrl] = $html;
        unset(
            $this->metaCache[$decreeUrl],
            $this->haystackCache[$decreeUrl],
            $this->awardeesCache[$decreeUrl],
        );
    }

    public function getDecreeNumber(string $decreeUrl): string
    {
        return $this->getMeta($decreeUrl)['number'];
    }

    public function getDecreeDate(string $decreeUrl): CarbonImmutable
    {
        return CarbonImmutable::parse($this->getMeta($decreeUrl)['date']);
    }

    public function isHeroDecree(string $decreeUrl): bool
    {
        return $this->isHeroDescription($this->getHaystack($decreeUrl));
    }

    public function isAmendmentDecree(string $decreeUrl): bool
    {
        return false;
    }

    /**
     * @return list<array{full_name: string, rank: string, award: string, is_posthumous: bool}>
     */
    public function getAwardees(string $decreeUrl): array
    {
        return $this->awardeesCache[$decreeUrl] ??= $this->parseAwardees(
            $this->getDocument($decreeUrl),
            $decreeUrl,
        );
    }

    /**
     * @return array{number: string, date: string}
     */
    private function getMeta(string $decreeUrl): array
    {
        return $this->metaCache[$decreeUrl] ??= $this->parseMeta(
            $this->getDocument($decreeUrl),
            $decreeUrl,
        );
    }

    private function fetchCachedHtml(string $decreeUrl): string
    {
        return $this->htmlCache[$decreeUrl] ??= $this->htmlFetcher->fetchHtml($decreeUrl);
    }

    private function getDocument(string $decreeUrl): HTMLDocument
    {
        return HTMLDocument::createFromString($this->fetchCachedHtml($decreeUrl), LIBXML_NOERROR);
    }

    private function getHaystack(string $decreeUrl): string
    {
        return $this->haystackCache[$decreeUrl] ??= $this->buildHaystack($this->getDocument($decreeUrl));
    }

    /**
     * @return array{number: string, date: string}
     */
    private function parseMeta(HTMLDocument $document, string $decreeUrl): array
    {
        $source = $this->getSourceText($document);

        if (preg_match(self::RADA_NUMBER_PATTERN, $source, $number) === 1) {
            $decreeNumber = $number['number'];
        } else {
            $path = (string) (parse_url($decreeUrl, PHP_URL_PATH) ?? '');

            if (preg_match(self::RADA_URL_PATTERN, $path, $urlParts) === 1) {
                $decreeNumber = rawurldecode($urlParts['number']).'/'.$urlParts['year'];
            } elseif (preg_match('/№\s*(?<number>\d+[А-Яа-яA-Za-z]?)/u', $source, $shortNumber) === 1) {
                $decreeNumber = $shortNumber['number'];
            } else {
                throw new DecreeParseException(__('Unable to parse decree number [:url].', ['url' => $decreeUrl]));
            }
        }

        return [
            'number' => $decreeNumber,
            'date' => $this->parseDecreeDate($document, $decreeUrl)->toDateString(),
        ];
    }

    private function parseDecreeDate(HTMLDocument $document, string $decreeUrl): CarbonImmutable
    {
        $source = $this->getSourceText($document);

        if (preg_match(self::RADA_DATE_PATTERN, $source, $date) === 1) {
            return $this->makeDate((int) $date['day'], (int) $date['month'], (int) $date['year'], $decreeUrl);
        }

        $articleText = Str::squish((string) $document->querySelector('#article')?->textContent);

        if (preg_match_all('/(?<day>\d{1,2})\s+(?<month>[а-яіїєґ]+)\s+(?<year>\d{4})\s+року/ui', $articleText, $dates, PREG_SET_ORDER) > 0) {
            $date = $dates[count($dates) - 1];
            $month = self::UKRAINIAN_MONTHS[mb_strtolower($date['month'])] ?? null;

            if ($month !== null) {
                return $this->makeDate((int) $date['day'], $month, (int) $date['year'], $decreeUrl);
            }
        }

        throw new DecreeParseException(__('Unable to parse decree date [:url].', ['url' => $decreeUrl]));
    }

    private function makeDate(int $day, int $month, int $year, string $decreeUrl): CarbonImmutable
    {
        if (! checkdate($month, $day, $year)) {
            throw new DecreeParseException(__('Invalid decree date value [:url]: :date', [
                'url' => $decreeUrl,
                'date' => sprintf('%02d.%02d.%04d', $day, $month, $year),
            ]));
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', sprintf('%04d-%02d-%02d', $year, $month, $day));
        } catch (Throwable $exception) {
            throw new DecreeParseException(
                __('Invalid decree date value [:url]: :date', [
                    'url' => $decreeUrl,
                    'date' => sprintf('%02d.%02d.%04d', $day, $month, $year),
                ]),
                previous: $exception,
            );
        }
    }

    private function getSourceText(HTMLDocument $document): string
    {
        $title = trim((string) $document->querySelector('title')?->textContent);
        $ogDescription = trim((string) $document->querySelector('meta[property="og:description"]')?->getAttribute('content'));
        $docInfo = Str::squish((string) $document->querySelector('#doc_info')?->textContent);

        return trim($title.' '.$ogDescription.' '.$docInfo);
    }

    private function getTitleText(HTMLDocument $document): string
    {
        $pageHeading = trim((string) $document->querySelector('.page-header h1')?->textContent);
        $ogTitle = trim((string) $document->querySelector('meta[property="og:title"]')?->getAttribute('content'));
        $titleTag = Str::before(trim((string) $document->querySelector('title')?->textContent), ' | ');

        foreach ([$pageHeading, $ogTitle, $titleTag] as $candidate) {
            $candidate = Str::squish($candidate);

            if ($candidate !== '') {
                return $candidate;
            }
        }

        return '';
    }

    private function buildHaystack(HTMLDocument $document): string
    {
        $title = $this->getTitleText($document);

        return Str::squish(mb_strtoupper($title));
    }

    private function isHeroDescription(string $haystack): bool
    {
        if (
            str_contains($haystack, 'ЗВАННЯ ГЕРОЙ УКРАЇНИ')
            && preg_match('/ПРИСВО[ЄЕС]?НН/u', $haystack) === 1
        ) {
            return true;
        }

        return str_contains($haystack, 'ГЕРОЙ УКРАЇНИ')
            && preg_match('/НАГОРОДЖЕННЯ/u', $haystack) === 1
            && (
                str_contains($haystack, 'ВІДЗНАКОЮ ПРЕЗИДЕНТА')
                || str_contains($haystack, 'ЗВАННЯМ ГЕРОЙ УКРАЇНИ')
            );
    }

    /**
     * @return list<array{full_name: string, rank: string, award: string, is_posthumous: bool}>
     */
    private function parseAwardees(HTMLDocument $document, string $decreeUrl): array
    {
        $haystack = $this->buildHaystack($document);

        $article = $document->querySelector('#article');

        if ($article === null) {
            throw new DecreeParseException(__('Unable to parse decree awardees [:url].', ['url' => $decreeUrl]));
        }

        $blocks = $this->extractBlocks($article);

        if ($this->isHeroDescription($haystack)) {
            $blocks = $this->normalizeHeroBlocks($blocks);
        }

        $prizeAwardName = $this->resolvePrizeAwardName($haystack, $document);

        return $this->awardeeBlockParser->getAwardeesFromBlocks(
            $blocks,
            $decreeUrl,
            $prizeAwardName,
            $this->getDecreeDate($decreeUrl),
        );
    }

    private function resolvePrizeAwardName(string $haystack, HTMLDocument $document): ?string
    {
        if (preg_match('/ПРО\s+ПРИСУДЖЕННЯ/u', $haystack) !== 1 || ! str_contains($haystack, 'ПРЕМІ')) {
            return null;
        }

        $title = $this->getTitleText($document);
        $name = (string) preg_replace('/^[^\p{L}]*Про\s+присудження\s+/iu', '', $title);
        $name = (string) preg_replace('/\s+\d{4}\s+року$/iu', '', trim($name));
        $name = str_replace(
            ['Державних премій', 'Державної премії', 'Національної премії'],
            ['Державна премія', 'Державна премія', 'Національна премія'],
            Str::squish($name),
        );

        return trim($name, " \t\n\r\0\x0B:;,.") ?: null;
    }

    /**
     * @param  list<string>  $blocks
     * @return list<string>
     */
    private function normalizeHeroBlocks(array $blocks): array
    {
        return array_map(
            static fn (string $block): string => (string) preg_replace(
                '/відзнакою\s+Президента\s+України\s*(?:[–—-]\s*)?["«“„]?Герой\s+України["»“”„]?(?:\s+з\s+(?:врученням|удостоєнням)\s+ордена\s+(?:Держави|["«“„]?Золота\s+Зірка["»“”„]?))?/ui',
                'відзнакою Президента України «Герой України»',
                $block,
            ),
            $blocks,
        );
    }

    /**
     * @return list<string>
     */
    private function extractBlocks(Element $article): array
    {
        $blocks = [];
        $preElements = $article->querySelectorAll('pre');

        if ($preElements->length > 0) {
            foreach ($preElements as $pre) {
                $this->parsePreText($this->extractPreText($pre), $blocks);
            }

            return $blocks;
        }

        $this->collectElementBlocks($article, $blocks);

        return $blocks;
    }

    private function extractPreText(Element $pre): string
    {
        $text = '';

        foreach ($pre->childNodes as $child) {
            if ($child->nodeName === '#text') {
                $text .= $child->textContent;

                continue;
            }

            if (! $child instanceof Element) {
                continue;
            }

            $tag = strtolower((string) $child->nodeName);

            if ($tag === 'br') {
                $text .= "\n";

                continue;
            }

            if (in_array($tag, ['script', 'style', 'link', 'img'], true)) {
                continue;
            }

            $text .= $this->extractPreText($child);
        }

        return str_replace("\u{00A0}", ' ', $text);
    }

    /**
     * @param  list<string>  $blocks
     */
    private function parsePreText(string $rawText, array &$blocks): void
    {
        $text = str_replace(["\r\n", "\r"], "\n", $rawText);
        $text = (string) preg_replace("/\n{2,}/u", "\n", $text);
        $lines = explode("\n", $text);

        $paragraphLines = [];
        $headingLines = [];
        $entryName = [];
        $entryRank = [];
        $rankColumn = null;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '') {
                continue;
            }

            $leadingSpaces = mb_strlen($line) - mb_strlen(ltrim($line, ' '));
            $isRankContinuation = $rankColumn !== null
                && $leadingSpaces > 0
                && $leadingSpaces >= $rankColumn - 4;

            if (! $isRankContinuation && $this->isSignatureLine($trimmed)) {
                $this->flushEntry($entryName, $entryRank, $blocks);
                $this->flushParagraphLines($paragraphLines, $blocks);
                $this->flushHeadingLines($headingLines, $blocks);

                break;
            }

            if ($headingLines !== []) {
                $headingLines[] = $trimmed;

                if ($this->endsHonoraryTitleHeading($trimmed)) {
                    $this->flushHeadingLines($headingLines, $blocks);
                }

                continue;
            }

            if ($this->startsHonoraryTitleHeading($trimmed)) {
                $this->flushEntry($entryName, $entryRank, $blocks);
                $this->flushParagraphLines($paragraphLines, $blocks);
                $rankColumn = null;

                $headingLines[] = $trimmed;

                if ($this->endsHonoraryTitleHeading($trimmed)) {
                    $this->flushHeadingLines($headingLines, $blocks);
                }

                continue;
            }

            if (preg_match('/^\s*(?<surname>[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'`-]+)[ \t]+(?<rank>-\s*.*)$/u', $line, $entry, PREG_OFFSET_CAPTURE) === 1) {
                $this->flushEntry($entryName, $entryRank, $blocks);
                $this->flushParagraphLines($paragraphLines, $blocks);

                $rankByteOffset = $entry['rank'][1];
                $rankColumn = mb_strlen(substr($line, 0, $rankByteOffset));

                $entryName[] = trim(mb_substr($line, 0, $rankColumn));
                $entryRank[] = trim(mb_substr($line, $rankColumn));

                continue;
            }

            if ($rankColumn !== null) {
                $leadingSpaces = mb_strlen($line) - mb_strlen(ltrim($line, ' '));

                if ($leadingSpaces > 0 && $leadingSpaces >= $rankColumn - 4) {
                    $entryRank[] = $trimmed;

                    continue;
                }

                $stripped = ltrim($line);

                if (preg_match('/^(?<left>\S.*?)\s{2,}(?<right>\S.*)$/u', $stripped, $parts) === 1) {
                    $entryName[] = trim($parts['left']);
                    $entryRank[] = trim($parts['right']);

                    continue;
                }

                if ($leadingSpaces > 0) {
                    $entryRank[] = $trimmed;
                } else {
                    $entryName[] = $trimmed;
                }

                continue;
            }

            $paragraphLines[] = $trimmed;
        }

        $this->flushEntry($entryName, $entryRank, $blocks);
        $this->flushParagraphLines($paragraphLines, $blocks);
        $this->flushHeadingLines($headingLines, $blocks);
    }

    private function startsHonoraryTitleHeading(string $line): bool
    {
        return preg_match(
            '/^["«“„‟]\s*(?:ЗАСЛУЖЕН|НАРОДН|МАТИ-ГЕРОЇНЯ|ПОЧЕСН)/ui',
            ltrim($line),
        ) === 1;
    }

    private function endsHonoraryTitleHeading(string $line): bool
    {
        return preg_match('/["»“”„‟]\s*$/u', $line) === 1;
    }

    /**
     * @param  list<string>  $headingLines
     * @param  list<string>  $blocks
     */
    private function flushHeadingLines(array &$headingLines, array &$blocks): void
    {
        if ($headingLines === []) {
            return;
        }

        $this->appendBlock($blocks, Str::squish(implode(' ', $headingLines)));
        $headingLines = [];
    }

    /**
     * @param  list<string>  $paragraphLines
     * @param  list<string>  $blocks
     */
    private function flushParagraphLines(array &$paragraphLines, array &$blocks): void
    {
        if ($paragraphLines === []) {
            return;
        }

        $this->appendBlock($blocks, Str::squish(implode(' ', $paragraphLines)));
        $paragraphLines = [];
    }

    /**
     * @param  list<string>  $entryName
     * @param  list<string>  $entryRank
     * @param  list<string>  $blocks
     */
    private function flushEntry(array &$entryName, array &$entryRank, array &$blocks): void
    {
        $name = trim(implode(' ', $entryName));
        $rank = trim(ltrim(implode(' ', $entryRank), "- \t"));

        if ($name !== '') {
            $blocks[] = $rank === '' ? $name : $name.' - '.$rank;
        }

        $entryName = [];
        $entryRank = [];
    }

    private function isSignatureLine(string $line): bool
    {
        return preg_match('/^(?:Президент\s+України|м\.\s*Київ|[N№]\s*\d|Голова\s+Верховної\s+Ради)/iu', $line) === 1;
    }

    /**
     * @param  list<string>  $blocks
     */
    private function collectElementBlocks(Element $root, array &$blocks): void
    {
        foreach ($root->childNodes as $child) {
            if ($child->nodeName === '#text') {
                $this->appendBlock($blocks, $child->textContent);

                continue;
            }

            if (! $child instanceof Element) {
                continue;
            }

            $tag = strtolower((string) $child->nodeName);

            if (in_array($tag, ['script', 'style', 'link', 'br', 'img'], true)) {
                continue;
            }

            if ($tag === 'table') {
                $this->collectTableBlocks($child, $blocks);

                continue;
            }

            if ($tag === 'p') {
                $this->appendBlock($blocks, $this->elementText($child));

                continue;
            }

            if ($child->querySelector('table, p') !== null) {
                $this->collectElementBlocks($child, $blocks);

                continue;
            }

            $this->appendBlock($blocks, $this->elementText($child));
        }
    }

    /**
     * @param  list<string>  $blocks
     */
    private function collectTableBlocks(Element $table, array &$blocks): void
    {
        foreach ($table->querySelectorAll('tr') as $row) {
            $cells = [];

            foreach ($row->querySelectorAll('td, th') as $cell) {
                $text = $this->normalizeText($this->elementText($cell));

                if ($text !== '') {
                    $cells[] = $text;
                }
            }

            if ($cells === []) {
                continue;
            }

            $this->appendBlock($blocks, implode(' ', $cells));
        }
    }

    private function elementText(Element $element): string
    {
        $text = '';

        foreach ($element->childNodes as $child) {
            if ($child->nodeName === '#text') {
                $text .= $child->textContent;

                continue;
            }

            if (! $child instanceof Element) {
                continue;
            }

            $tag = strtolower((string) $child->nodeName);

            if ($tag === 'br') {
                $text .= ' ';

                continue;
            }

            if (in_array($tag, ['script', 'style', 'link', 'img'], true)) {
                continue;
            }

            $text .= $this->elementText($child);
        }

        return $text;
    }

    /**
     * @param  list<string>  $blocks
     */
    private function appendBlock(array &$blocks, string $text): void
    {
        $text = $this->normalizeText($text);

        if ($text === '') {
            return;
        }

        if ($this->isSignatureLine($text)) {
            return;
        }

        if (preg_match('/постановляю\s*:?\s*(?<clause>(?:Нагородити|Присвоїти|Присудити)\s+.+)$/ui', $text, $matches) === 1) {
            $blocks[] = trim($matches['clause']);

            return;
        }

        if (preg_match('/постановляю\b/iu', $text) === 1) {
            return;
        }

        if (
            preg_match('/^За\s+/ui', $text) === 1
            && preg_match('/(?<![\p{L}])(?<clause>(?:Нагородити|Присвоїти|Присудити)\s+.+)$/ui', $text, $matches) === 1
        ) {
            $blocks[] = trim($matches['clause']);

            return;
        }

        if (preg_match('/(?<![\p{L}])(?<clause>(?:Нагородити|Присвоїти|Присудити)\s+.+)$/ui', $text, $matches) === 1) {
            $blocks[] = trim($matches['clause']);

            return;
        }

        $blocks[] = $text;
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\u{200B}", "\u{00A0}"], ['', ' '], $text);

        $collapsed = preg_replace_callback(
            '/(?<![\p{L}\p{N}])(?:[А-Яа-яІіЇїЄєҐґ]\s+){2,}[А-Яа-яІіЇїЄєҐґ](?![\p{L}\p{N}])/u',
            static fn (array $matches): string => (string) preg_replace('/\s+/u', '', $matches[0]),
            $text,
        );

        return Str::squish($collapsed ?? $text);
    }
}
