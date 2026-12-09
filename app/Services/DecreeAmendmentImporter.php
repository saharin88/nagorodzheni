<?php

namespace App\Services;

use App\Contracts\DecreeAmendmentImporter as DecreeAmendmentImporterContract;
use App\Contracts\DecreeAmendmentParser;
use App\Models\Decree;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DecreeAmendmentImporter implements DecreeAmendmentImporterContract
{
    public function __construct(
        private readonly DecreeAmendmentParser $amendmentParser,
    ) {}

    /**
     * Store the links between the amending decree and the decrees it changes.
     *
     * The target decree may be missing from the registry, because the decrees that
     * amend an awarding decree reach back to the years the registry does not cover.
     * Such a target keeps the number and the date the amending decree names, and the
     * link is attached to the decree when that decree is stored later.
     */
    public function import(Decree $amendingDecree): int
    {
        $targets = $this->amendmentParser->getAmendedDecrees($amendingDecree->url);

        if ($targets === []) {
            return 0;
        }

        /** @var Collection<string, Decree> $storedDecrees */
        $storedDecrees = Decree::query()
            ->whereIn('number', array_column($targets, 'number'))
            ->get()
            ->keyBy('number');

        DB::transaction(function () use ($amendingDecree, $targets, $storedDecrees): void {
            foreach ($targets as $target) {
                $amendedDecree = $storedDecrees->get($target['number']);

                $amendingDecree->amendmentLinks()->updateOrCreate(
                    ['amended_number' => $target['number']],
                    [
                        'amended_decree_id' => $amendedDecree?->getKey(),
                        'amended_date' => $target['date'],
                        'positions_count' => $target['positions_count'],
                    ],
                );

                $this->warnAboutDateMismatch($amendedDecree, $target);
            }
        });

        return count($targets);
    }

    /**
     * Tell the log when the amending decree names a date the registry does not have.
     *
     * The date is kept as the amending decree writes it, so the note of the amended
     * decree stays readable even when the decree itself is missing. A difference means
     * that the decree and the registry disagree, which is worth checking by hand.
     *
     * @param  array{number: string, date: string, positions_count: int}  $target
     */
    private function warnAboutDateMismatch(?Decree $amendedDecree, array $target): void
    {
        if ($amendedDecree === null || $amendedDecree->date->toDateString() === $target['date']) {
            return;
        }

        Log::warning('The amending decree names a date that differs from the stored decree.', [
            'amended_number' => $target['number'],
            'named_date' => $target['date'],
            'stored_date' => $amendedDecree->date->toDateString(),
        ]);
    }
}
