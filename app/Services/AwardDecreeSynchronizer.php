<?php

namespace App\Services;

use App\Contracts\AwardDecreeListParser;
use App\Contracts\AwardDecreeSynchronizer as AwardDecreeSynchronizerContract;
use App\Contracts\DecreeAmendmentImporter as DecreeAmendmentImporterContract;
use App\Contracts\DecreeMetaParser;
use App\Exceptions\DecreeParseException;
use App\Models\Decree;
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
     * @return array{added: int, awardees: int, amendments: int, skipped: int}
     *
     * @throws DecreeParseException when the decree list cannot be read
     */
    public function sync(): array
    {
        $decrees = $this->getDecrees();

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
                $result = $this->importDecree($decree['url']);

                $awardees += $result['awardees'];
                $amendments += $result['amendments'];
                $added++;
            } catch (Throwable $exception) {
                $skipped++;

                Log::error('Error during the award decree sync: '.$exception->getMessage(), [
                    'decree_number' => $decree['number'],
                    'decree_url' => $decree['url'],
                    'exception' => $exception,
                ]);
            }
        }

        return [
            'added' => $added,
            'awardees' => $awardees,
            'amendments' => $amendments,
            'skipped' => $skipped,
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
    private function importDecree(string $decreeUrl): array
    {
        $decree = Decree::query()->firstOrCreate([
            'number' => $this->metaParser->getDecreeNumber($decreeUrl),
        ], [
            'date' => $this->metaParser->getDecreeDate($decreeUrl),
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
     * @return list<array{number: string, url: string}>
     *
     * @throws DecreeParseException when a decree list cannot be read
     */
    private function getDecrees(): array
    {
        $decrees = [];

        foreach ($this->getDecreeListUrls() as $listUrl) {
            $listed = $this->listParser->getDecrees($listUrl);

            if ($listed === []) {
                throw new DecreeParseException(__('The decree list came back empty [:url].', ['url' => $listUrl]));
            }

            foreach ($listed as $decree) {
                $decrees[$decree['number']] ??= $decree;
            }
        }

        return array_values($decrees);
    }

    /**
     * Get the decree list URL of every search the synchronizer watches.
     *
     * @return list<string>
     */
    private function getDecreeListUrls(): array
    {
        return array_map(
            fn (string $searchText): string => 'https://www.president.gov.ua/documents/decrees?'.http_build_query([
                's-num' => '',
                'contain-rule' => 'contains',
                's-text' => $searchText,
                'date-from' => '20-05-2019',
                'date-to' => date('d-m-Y'),
                'order=desc' => 'desc',
                // 'page' => '4',
            ]),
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
