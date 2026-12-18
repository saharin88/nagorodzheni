<?php

namespace App\Services;

use App\Contracts\AwardDecreeListParser;
use App\Contracts\AwardDecreeSynchronizer as AwardDecreeSynchronizerContract;
use App\Contracts\DecreeAmendmentImporter as DecreeAmendmentImporterContract;
use App\Contracts\DecreeMetaParser;
use App\Exceptions\DecreeParseException;
use App\Models\Decree;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

class AwardDecreeSynchronizer implements AwardDecreeSynchronizerContract
{
    public function __construct(
        private readonly AwardDecreeListParser $listParser,
        private readonly DecreeMetaParser $metaParser,
        private readonly DecreeAwardeeImporter $awardeeImporter,
        private readonly DecreeAmendmentImporterContract $amendmentImporter,
    ) {}

    /**
     * @return array{added: int, awardees: int, amendments: int, skipped: int, failedSearches: int}
     *
     * @throws DecreeParseException when no decree search can be read
     */
    public function sync(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $collection = $this->collectDecrees($dateFrom, $dateTo);
        $decrees = $collection['decrees'];

        $storedNumbers = Decree::query()
            ->whereIn('number', array_column($decrees, 'number'))
            ->pluck('number')
            ->all();

        $added = 0;
        $awardees = 0;
        $amendments = 0;
        $skipped = 0;

        foreach ($decrees as $decree) {
            if (in_array($decree['number'], $storedNumbers, true)) {
                continue;
            }

            try {
                $result = $this->importDecree($decree['url'], $decree['date'] ?? null);

                $awardees += $result['awardees'];
                $amendments += $result['amendments'];
                $added++;
            } catch (Throwable $exception) {
                $skipped++;

                Log::error('Error during the award decree sync: '.$exception->getMessage(), [
                    'decree_number' => $decree['number'],
                    'decree_url' => urldecode($decree['url']),
                    'exception' => $exception,
                ]);
            }
        }

        return [
            'added' => $added,
            'awardees' => $awardees,
            'amendments' => $amendments,
            'skipped' => $skipped,
            'failedSearches' => $collection['failedSearches'],
        ];
    }

    /**
     * Store the decree the page belongs to and import what it carries.
     *
     * An awarding decree carries its awardees, while an amending decree carries the
     * links to the decrees it changes and awards nobody of its own.
     *
     * A decree whose data cannot be imported is removed again, so that the next run
     * retries it instead of leaving an empty decree behind.
     *
     * @return array{awardees: int, amendments: int}
     */
    private function importDecree(string $decreeUrl, ?string $date = null): array
    {
        $decree = Decree::query()->firstOrCreate([
            'number' => $this->metaParser->getDecreeNumber($decreeUrl),
        ], [
            'date' => $date ?? $this->metaParser->getDecreeDate($decreeUrl)->toDateString(),
            'url' => $decreeUrl,
            'is_hero' => $this->metaParser->isHeroDecree($decreeUrl),
            'is_amendment' => $this->metaParser->isAmendmentDecree($decreeUrl),
        ]);

        try {
            if ($decree->is_amendment) {
                return ['awardees' => 0, 'amendments' => $this->amendmentImporter->import($decree)];
            }

            return ['awardees' => $this->awardeeImporter->import($decree), 'amendments' => 0];
        } catch (Throwable $exception) {
            if ($decree->wasRecentlyCreated) {
                $decree->delete();
            }

            throw $exception;
        }
    }

    /**
     * Collect the decrees the searches of the synchronizer list.
     *
     * A decree that awards the Hero of Ukraine title along with the other state
     * awards is listed by both searches, so the lists are merged on the number.
     *
     * A search that matches no decree is a normal outcome: the site answers such a
     * search with the results container that lists no document, so the search gives
     * nothing and leaves no trace. A search whose list cannot be read is logged and
     * counted, and the run continues with the rest of the searches, because the sync
     * is idempotent and a later run picks up what this one misses. Only a run that
     * cannot read a single search fails.
     *
     * @return array{decrees: list<array{number: string, url: string, date?: string}>, failedSearches: int}
     *
     * @throws DecreeParseException when no decree search can be read
     */
    private function collectDecrees(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $decrees = [];
        $failedSearches = 0;
        $firstFailure = null;

        $listUrls = $this->getDecreeListUrls($dateFrom, $dateTo);

        foreach ($listUrls as $listUrl) {
            try {
                $listed = $this->listParser->getDecrees($listUrl);
            } catch (DecreeParseException $exception) {
                $failedSearches++;
                $firstFailure ??= $exception;

                Log::error('Unable to read the decree list of a search.', [
                    'search_url' => urldecode($listUrl),
                    'exception' => $exception,
                ]);

                continue;
            }

            Log::debug('The decree search listed the decrees.', [
                'search_url' => urldecode($listUrl),
                'decrees' => count($listed),
            ]);

            foreach ($listed as $decree) {
                $decrees[$decree['number']] ??= $decree;
            }
        }

        if ($failedSearches === count($listUrls)) {
            throw new DecreeParseException(
                __('None of the decree searches could be read.'),
                previous: $firstFailure,
            );
        }

        return [
            'decrees' => array_values($decrees),
            'failedSearches' => $failedSearches,
        ];
    }

    /**
     * Get the decree list URL of every search the synchronizer watches.
     *
     * @return list<string>
     */
    private function getDecreeListUrls(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $dateFromValue = $dateFrom !== null
            ? CarbonImmutable::parse($dateFrom)->format('d-m-Y')
            : now()->subMonthNoOverflow()->format('d-m-Y');
        $dateToValue = $dateFrom !== null
            ? CarbonImmutable::parse($dateTo ?? now()->toDateString())->format('d-m-Y')
            : null;

        return array_map(
            fn (string $searchText): string => 'https://www.president.gov.ua/documents/decrees?'.http_build_query(array_filter([
                's-num' => '',
                'contain-rule' => 'contains',
                's-text' => $searchText,
                'date-from' => $dateFromValue,
                'date-to' => $dateToValue,
            ], static fn (?string $value): bool => $value !== null)),
            $this->getSearchTexts(),
        );
    }

    /**
     * Get the search texts that keep only the decrees about state awards.
     *
     * The President publishes the deeds that deserve the Hero of Ukraine title in
     * decrees of their own, which the state awards search does not list.
     *
     * The decrees that name the awards they confer instead of grouping them, as in
     * "Про нагородження орденом «За мужність»", are not listed by that search either,
     * even though they honour one person or a whole list of them.
     *
     * An honorary title is a state award too, and the decrees about it name the
     * titles either in the plural or in the singular, so both forms are searched.
     *
     * A state prize is conferred with a verb of its own, as in "Про присудження премій
     * Президента України для молодих вчених", and the site searches its documents by
     * the exact phrase, so the titles of the prizes cannot be searched: a single word
     * lists every one of them, while "присудження премій" misses the decrees that word
     * the title differently ("присудження Державних премій України в галузі науки і
     * техніки"). The word describes the prizes alone, so it lists no other decrees;
     * the parser tells the prize decrees from the rest by the description anyway.
     *
     * The site searches its Ukrainian documents, so the phrases are always resolved
     * in Ukrainian, whatever locale the application runs in.
     *
     * @return list<string>
     */
    private function getSearchTexts(): array
    {
        return [
            __('the search text of the decree list about state awards', locale: 'uk'),
            __('the search text of the decree list about awarding', locale: 'uk'),
            __('the search text of the decree list about the Hero of Ukraine title', locale: 'uk'),
            __('the search text of the decree list about honorary titles', locale: 'uk'),
            __('the search text of the decree list about an honorary title', locale: 'uk'),
            __('the search text of the decree list about awarding a prize', locale: 'uk'),
        ];
    }
}
