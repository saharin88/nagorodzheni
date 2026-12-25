<?php

namespace App\Services;

use App\Contracts\AwardSorter as AwardSorterContract;
use App\Models\Award;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AwardSorter implements AwardSorterContract
{
    /**
     * @param  Collection<int, Award>  $awards
     */
    public function moveToEnd(Collection $awards): int
    {
        $awardIds = $awards
            ->map(static fn (Award $award): int => (int) $award->getKey())
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        if ($awardIds->isEmpty()) {
            return 0;
        }

        return DB::transaction(function () use ($awardIds): int {
            $selectedAwards = Award::query()
                ->whereKey($awardIds->all())
                ->orderBy('sort')
                ->orderBy('id')
                ->get();

            $nextSort = (int) Award::query()->max('sort');

            foreach ($selectedAwards as $award) {
                $award->sort = ++$nextSort;
                $award->save();
            }

            return $selectedAwards->count();
        });
    }

    public function placeAfter(Award $award, Award $after): bool
    {
        if ($award->is($after)) {
            throw new InvalidArgumentException(__('An award cannot be placed after itself.'));
        }

        return DB::transaction(function () use ($award, $after): bool {
            $awards = Award::query()
                ->orderBy('sort')
                ->orderBy('id')
                ->get();

            $placedAward = $awards->first(
                static fn (Award $candidate): bool => $candidate->is($award),
            );

            if (! $placedAward instanceof Award) {
                throw new InvalidArgumentException(__('The award to place does not exist.'));
            }

            $anchorAward = $awards->first(
                static fn (Award $candidate): bool => $candidate->is($after),
            );

            if (! $anchorAward instanceof Award) {
                throw new InvalidArgumentException(__('The selected award does not exist.'));
            }

            $remainingAwards = $awards
                ->reject(static fn (Award $candidate): bool => $candidate->is($placedAward))
                ->values();

            $anchorIndex = $remainingAwards->search(
                static fn (Award $candidate): bool => $candidate->is($anchorAward),
            );

            if (! is_int($anchorIndex)) {
                throw new InvalidArgumentException(__('The selected award does not exist.'));
            }

            $reorderedAwards = $remainingAwards
                ->slice(0, $anchorIndex + 1)
                ->concat([$placedAward])
                ->concat($remainingAwards->slice($anchorIndex + 1))
                ->values();

            if ($awards->modelKeys() === $reorderedAwards->modelKeys()) {
                return false;
            }

            foreach ($reorderedAwards as $position => $awardInOrder) {
                $awardInOrder->sort = $position;

                if ($awardInOrder->isDirty()) {
                    $awardInOrder->save();
                }
            }

            return true;
        });
    }

    public function precedingAward(Award $award): ?Award
    {
        $awards = Award::query()
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $index = $awards->search(
            static fn (Award $candidate): bool => $candidate->is($award),
        );

        if (! is_int($index) || $index === 0) {
            return null;
        }

        return $awards->get($index - 1);
    }
}
