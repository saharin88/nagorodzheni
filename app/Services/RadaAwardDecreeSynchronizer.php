<?php

namespace App\Services;

use App\Contracts\DecreeHtmlFetcher;
use App\Contracts\DecreeMetaParser;
use App\Contracts\RadaAwardDecreeListParser as RadaAwardDecreeListParserContract;
use App\Contracts\RadaAwardDecreeSynchronizer as RadaAwardDecreeSynchronizerContract;
use App\Exceptions\DecreeParseException;
use App\Models\Decree;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class RadaAwardDecreeSynchronizer implements RadaAwardDecreeSynchronizerContract
{
    public function __construct(
        private readonly RadaAwardDecreeListParserContract $listParser,
        private readonly DecreeHtmlFetcher $htmlFetcher,
        private readonly DecreeMetaParser $metaParser,
        private readonly DecreeAwardeeImporter $awardeeImporter,
    ) {}

    /**
     * @return array{
     *     added: int,
     *     awardees: int,
     *     skipped: int,
     *     noText: int,
     *     failedLists: int,
     *     failedDownloads: int,
     *     zeroAwardees: int
     * }
     */
    public function sync(int $fromYear = 1991, int $toYear = 1999): array
    {
        $stats = [
            'added' => 0,
            'awardees' => 0,
            'skipped' => 0,
            'noText' => 0,
            'failedLists' => 0,
            'failedDownloads' => 0,
            'zeroAwardees' => 0,
        ];

        $yearCount = 0;
        $firstFailure = null;

        for ($year = $fromYear; $year <= $toYear; $year++) {
            $yearCount++;
            $listUrl = $this->getListUrl($year);

            try {
                $decrees = $this->listParser->getDecrees($listUrl);
            } catch (DecreeParseException $exception) {
                $stats['failedLists']++;
                $firstFailure ??= $exception;

                Log::error('Unable to read the Rada decree list of the year.', [
                    'list_url' => $listUrl,
                    'year' => $year,
                    'exception' => $exception,
                ]);

                continue;
            }

            $candidates = [];

            foreach ($decrees as $decree) {
                if (! $this->isPresidentialDecree($decree['type']) || ! $this->isAwardingTitle($decree['title'])) {
                    $stats['skipped']++;

                    continue;
                }

                if (! $decree['has_text']) {
                    $stats['noText']++;

                    Log::info('Skipping the Rada decree whose text is missing.', [
                        'decree_number' => $decree['number'],
                        'decree_url' => $decree['url'],
                    ]);

                    continue;
                }

                $candidates[] = $decree;
            }

            if ($candidates === []) {
                continue;
            }

            $existingNumbers = Decree::query()
                ->whereIn('number', array_column($candidates, 'number'))
                ->pluck('number')
                ->all();

            foreach ($candidates as $candidate) {
                if (in_array($candidate['number'], $existingNumbers, true)) {
                    continue;
                }

                $this->importDecree($candidate, $stats);
            }
        }

        if ($yearCount > 0 && $stats['failedLists'] === $yearCount) {
            throw new DecreeParseException(
                __('None of the decree searches could be read.'),
                previous: $firstFailure,
            );
        }

        return $stats;
    }

    /**
     * @param  array{number: string, url: string, date: string, title: string, type: string, has_text: bool}  $candidate
     * @param  array{
     *     added: int,
     *     awardees: int,
     *     skipped: int,
     *     noText: int,
     *     failedLists: int,
     *     failedDownloads: int,
     *     zeroAwardees: int
     * }  $stats
     */
    private function importDecree(array $candidate, array &$stats): void
    {
        try {
            $this->htmlFetcher->fetchHtml($candidate['url']);
        } catch (Throwable $exception) {
            $stats['failedDownloads']++;

            Log::error('Unable to download the Rada decree: '.$exception->getMessage(), [
                'decree_number' => $candidate['number'],
                'decree_url' => $candidate['url'],
                'exception' => $exception,
            ]);

            return;
        }

        $decree = Decree::query()->firstOrCreate([
            'number' => $candidate['number'],
        ], [
            'date' => $candidate['date'],
            'url' => $candidate['url'],
            'is_hero' => $this->metaParser->isHeroDecree($candidate['url']),
            'is_amendment' => false,
        ]);

        if (! $decree->wasRecentlyCreated) {
            return;
        }

        $stats['added']++;

        try {
            $awardees = $this->awardeeImporter->import($decree);
            $stats['awardees'] += $awardees;

            if ($awardees === 0) {
                $stats['zeroAwardees']++;

                Log::warning('The Rada decree was stored without awardees.', [
                    'decree_number' => $decree->number,
                    'decree_url' => $decree->url,
                ]);
            }
        } catch (Throwable $exception) {
            $stats['zeroAwardees']++;

            Log::error('Unable to import the awardees of the Rada decree: '.$exception->getMessage(), [
                'decree_number' => $decree->number,
                'decree_url' => $decree->url,
                'exception' => $exception,
            ]);
        }
    }

    private function getListUrl(int $year): string
    {
        return rtrim((string) config('services.rada.classification_url'), '/').'/j530y'.$year;
    }

    private function isPresidentialDecree(string $type): bool
    {
        return Str::startsWith($type, 'Указ Президента України');
    }

    private function isAwardingTitle(string $title): bool
    {
        $haystack = $this->normalizeTitle($title);

        if (preg_match('/^ПРО\s+НАГОРОДЖЕННЯ(?!\p{L})/u', $haystack) === 1) {
            return true;
        }

        if (preg_match('/^ПРО\s+ПРИСВО[ЄЕС]?ННЯ(?!\p{L})|^ПРО\s+ПРИСВОЕННЯ(?!\p{L})/u', $haystack) === 1) {
            return true;
        }

        if (preg_match('/^ПРО\s+ВІДЗНАЧЕННЯ(?!\p{L})/u', $haystack) === 1) {
            foreach (['НАГОРОД', 'ВІДЗНАК', 'ПОЧЕСН', 'ЗВАННЯ', 'ОРДЕН', 'МЕДАЛ'] as $marker) {
                if (str_contains($haystack, $marker)) {
                    return true;
                }
            }

            return false;
        }

        if (preg_match('/^ПРО\s+ПРИСУДЖЕННЯ(?!\p{L})/u', $haystack) === 1) {
            return str_contains($haystack, 'ПРЕМІ')
                && (str_contains($haystack, 'ДЕРЖАВН') || str_contains($haystack, 'НАЦІОНАЛЬН'))
                && ! str_contains($haystack, 'ПРЕМІЇ ПРЕЗИДЕНТА УКРАЇНИ');
        }

        return false;
    }

    private function normalizeTitle(string $title): string
    {
        $title = str_replace(["\u{200B}", "\u{00A0}"], ['', ' '], $title);

        return trim(Str::squish(mb_strtoupper(Str::before($title, ' | '))));
    }
}
