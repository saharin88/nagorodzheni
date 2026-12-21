<?php

namespace App\Filament\Tables\Filters;

use App\Enums\AwardType;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * The table filter that narrows records down by the state award types they involve.
 *
 * An awardee carries its award directly, while a decree reaches the award through the
 * awardees it conferred, so the table passes the relation path in: the filter itself
 * only needs the `type` column of the awards table.
 */
final class AwardTypeFilter
{
    /**
     * @param  string  $relationship  the award relation of the table model, e.g. "award" or "awardees.award"
     */
    public static function make(string $relationship): SelectFilter
    {
        return SelectFilter::make('award_type')
            ->label(__('Award type'))
            ->multiple()
            ->options(AwardType::class)
            ->query(fn (Builder $query, array $data): Builder => $query->when(
                $data['values'] ?? [],
                fn (Builder $query, array $types): Builder => $query->whereHas(
                    $relationship,
                    fn (Builder $relationshipQuery): Builder => $relationshipQuery->whereIn(
                        $relationshipQuery->qualifyColumn('type'),
                        $types,
                    ),
                ),
            ))
            ->native(false);
    }
}
