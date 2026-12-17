<?php

namespace App\Filament\Concerns;

use App\Models\Awardee;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builds the sort callback for the decree date column of the awardee tables.
 *
 * Every awardee table repeats the column, and the cursor pagination of the public
 * panel requires the same select aliases and the same secondary orders everywhere,
 * so the callback is kept in one place.
 */
trait SortsAwardeesByDecreeDate
{
    /**
     * @return Closure(Builder<Awardee>, string): Builder<Awardee>
     */
    protected static function decreeDateSortQuery(): Closure
    {
        return function (Builder $query, string $direction): Builder {
            /** @var Builder<Awardee> $query */
            $query->orderByDecreeDate($direction);

            return $query;
        };
    }
}
