<?php

namespace App\Services;

use App\Contracts\DecreeAmendmentParser;
use App\Contracts\DecreeAwardeeParser;
use App\Contracts\DecreeHtmlFetcher;
use App\Contracts\DecreeMetaParser;
use Carbon\CarbonImmutable;

class SourceAwareDecreeParser implements DecreeAmendmentParser, DecreeAwardeeParser, DecreeMetaParser
{
    private const string RADA_SITE_NAME = 'Офіційний вебпортал парламенту України';

    /** @var array<string, string> */
    private array $htmlCache = [];

    public function __construct(
        private readonly DecreeHtmlFetcher $htmlFetcher,
        private readonly PresidentDecreeParser $presidentParser,
        private readonly RadaDecreeParser $radaParser,
    ) {}

    public function getDecreeNumber(string $decreeUrl): string
    {
        return $this->resolveParser($decreeUrl)->getDecreeNumber($decreeUrl);
    }

    public function getDecreeDate(string $decreeUrl): CarbonImmutable
    {
        return $this->resolveParser($decreeUrl)->getDecreeDate($decreeUrl);
    }

    public function isHeroDecree(string $decreeUrl): bool
    {
        return $this->resolveParser($decreeUrl)->isHeroDecree($decreeUrl);
    }

    public function isAmendmentDecree(string $decreeUrl): bool
    {
        $parser = $this->resolveParser($decreeUrl);

        if ($parser instanceof RadaDecreeParser) {
            return false;
        }

        return $parser->isAmendmentDecree($decreeUrl);
    }

    /**
     * @return list<array{number: string, date: string, positions_count: int}>
     */
    public function getAmendedDecrees(string $decreeUrl): array
    {
        $parser = $this->resolveParser($decreeUrl);

        if ($parser instanceof RadaDecreeParser) {
            return [];
        }

        return $parser->getAmendedDecrees($decreeUrl);
    }

    /**
     * @return list<array{full_name: string, rank: string, award: string, is_posthumous: bool}>
     */
    public function getAwardees(string $decreeUrl): array
    {
        return $this->resolveParser($decreeUrl)->getAwardees($decreeUrl);
    }

    private function resolveParser(string $decreeUrl): PresidentDecreeParser|RadaDecreeParser
    {
        $html = $this->htmlCache[$decreeUrl] ??= $this->htmlFetcher->fetchHtml($decreeUrl);

        if ($this->isRadaHtml($html)) {
            $this->radaParser->preloadHtml($decreeUrl, $html);

            return $this->radaParser;
        }

        $this->presidentParser->preloadHtml($decreeUrl, $html);

        return $this->presidentParser;
    }

    private function isRadaHtml(string $html): bool
    {
        if (str_contains($html, self::RADA_SITE_NAME)) {
            return true;
        }

        return str_contains($html, 'zakon.rada.gov.ua') && str_contains($html, 'id="article"');
    }
}
