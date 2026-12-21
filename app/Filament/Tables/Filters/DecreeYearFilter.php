<?php

namespace App\Filament\Tables\Filters;

use App\Models\Decree;
use Closure;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

final class DecreeYearFilter
{
    public static function make(
        ?string $relationship = null,
        ?Closure $optionsQuery = null,
    ): SelectFilter {
        return SelectFilter::make('decree_year')
            ->label(__('Year'))
            ->multiple()
            ->options(function () use ($optionsQuery): array {
                $query = Decree::query()
                    ->whereNotNull('date');

                if ($optionsQuery !== null) {
                    $query = $optionsQuery($query);
                }

                return $query
                    ->selectRaw(Decree::dateYearExpression().' as year')
                    ->distinct()
                    ->orderByDesc('year')
                    ->pluck('year', 'year')
                    ->toArray();
            })
            ->query(function (Builder $query, array $data) use ($relationship): Builder {
                $years = $data['values'] ?? [];

                if ($years === []) {
                    return $query;
                }

                $dateConstraint = fn (Builder $query): Builder => $query->where(
                    function (Builder $query) use ($years): void {
                        foreach ($years as $year) {
                            $query->orWhereBetween('date', [
                                "{$year}-01-01 00:00:00",
                                "{$year}-12-31 23:59:59",
                            ]);
                        }
                    }
                );

                if ($relationship !== null) {
                    return $query->whereHas($relationship, $dateConstraint);
                }

                return $dateConstraint($query);
            })
            ->native(false);
    }
}
