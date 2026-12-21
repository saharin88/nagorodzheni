<?php

namespace App\Filament\Tables\Filters;

use App\Models\Awardee;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Support\Str;

final class AwardeeRankFilter
{
    public static function make(): SelectFilter
    {
        return SelectFilter::make('rank')
            ->label(__('Rank'))
            ->multiple()
            ->searchable()
            ->options(fn (): array => Awardee::query()
                ->whereNotNull('rank')
                ->where('rank', '!=', '')
                ->selectRaw('rank, COUNT(*) as rank_count')
                ->groupBy('rank')
                ->orderByDesc('rank_count')
                ->limit(10)
                ->pluck('rank', 'rank')
                ->map(fn (string $rank): string => Str::limit($rank, 60))
                ->toArray()
            )
            ->getSearchResultsUsing(fn (string $search): array => Awardee::query()
                ->whereNotNull('rank')
                ->where('rank', 'like', "%{$search}%")
                ->selectRaw('rank, COUNT(*) as rank_count')
                ->groupBy('rank')
                ->orderByDesc('rank_count')
                ->limit(20)
                ->pluck('rank', 'rank')
                ->map(fn (string $rank): string => Str::limit($rank, 60))
                ->toArray()
            )
            ->getOptionLabelsUsing(fn (array $values): array => collect($values)
                ->filter()
                ->mapWithKeys(fn (string $rank): array => [$rank => Str::limit($rank, 60)])
                ->toArray()
            );
    }
}
