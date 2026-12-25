<?php

namespace App\Contracts;

use App\Models\Award;
use App\Services\AwardSorter as AwardSorterService;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;

#[Bind(AwardSorterService::class)]
#[Singleton]
interface AwardSorter
{
    /**
     * Move the given awards to the end of the sort order.
     *
     * The selected awards keep their relative order and receive the consecutive
     * sort positions that follow the last stored position.
     *
     * @param  Collection<int, Award>  $awards
     * @return int the number of the awards moved
     */
    public function moveToEnd(Collection $awards): int;

    /**
     * Place the award immediately after another award in the sort order.
     *
     * The awards keep their relative order and receive consecutive sort positions
     * starting from zero. When the award already follows the selected one, nothing
     * is written.
     *
     * @return bool whether the sort order changed
     *
     * @throws \InvalidArgumentException when the award cannot be placed after the selected one
     */
    public function placeAfter(Award $award, Award $after): bool;

    /**
     * Get the award that precedes the given award in the sort order.
     */
    public function precedingAward(Award $award): ?Award;
}
