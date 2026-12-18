<?php

namespace App\Services;

use App\Contracts\DecreeAwardeeParser;
use App\Jobs\InflectAwardeeNamesJob;
use App\Models\Award;
use App\Models\Decree;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DecreeAwardeeImporter
{
    public function __construct(
        private readonly DecreeAwardeeParser $decreeAwardeeParser,
        private readonly AwardNameNormalizer $awardNameNormalizer,
        private readonly ApostropheNormalizer $apostropheNormalizer,
    ) {}

    public function import(Decree $decree): int
    {
        $parsedAwardees = $this->decreeAwardeeParser->getAwardees($decree->url);

        if ($parsedAwardees === []) {
            return 0;
        }

        DB::transaction(function () use ($decree, $parsedAwardees): void {
            // The registry keeps every award once, so the awards already stored are
            // matched by the key that ignores the case, the quotes and the numerals.
            /** @var array<string, int> $awardIdsByKey */
            $awardIdsByKey = [];

            foreach (Award::query()->get(['id', 'name']) as $storedAward) {
                $awardIdsByKey[$this->awardNameNormalizer->comparisonKey($storedAward->name)] = (int) $storedAward->getKey();
            }

            foreach ($parsedAwardees as $parsedAwardee) {
                $awardName = $this->awardNameNormalizer->normalize($parsedAwardee['award']);
                $awardKey = $this->awardNameNormalizer->comparisonKey($awardName);

                if (! array_key_exists($awardKey, $awardIdsByKey)) {
                    $type = Award::typeFromName($awardName);

                    if ($type === null) {
                        throw new InvalidArgumentException(
                            __('Unable to determine the state award type from its name: :name', [
                                'name' => $awardName,
                            ])
                        );
                    }

                    $award = Award::query()->create([
                        'name' => $awardName,
                        'type' => $type,
                    ]);

                    $awardIdsByKey[$awardKey] = (int) $award->getKey();
                }

                // The name and the rank keep one apostrophe style, so the same person
                // imported from another spelling of the decree still finds the record.
                $fullName = $this->apostropheNormalizer->normalize($parsedAwardee['full_name']);
                $rank = $this->apostropheNormalizer->normalize($parsedAwardee['rank']);

                $decree->awardees()->firstOrCreate([
                    'full_name' => $fullName,
                    'rank' => $rank,
                    'award_id' => $awardIdsByKey[$awardKey],
                    'is_posthumous' => $parsedAwardee['is_posthumous'],
                ]);
            }
        });

        $decree->awardees()
            ->whereNull('full_name_nominative')
            ->pluck('id')
            ->chunk(1000)
            ->each(function ($chunk) {
                InflectAwardeeNamesJob::dispatch($chunk->all());
            });

        return count($parsedAwardees);
    }
}
