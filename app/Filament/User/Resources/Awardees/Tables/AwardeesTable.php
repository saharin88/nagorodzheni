<?php

namespace App\Filament\User\Resources\Awardees\Tables;

use App\Filament\AwardTypeFilter;
use App\Filament\Concerns\SortsAwardeesByDecreeDate;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Decrees\DecreeResource;
use App\Models\Awardee;
use App\Models\Decree;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class AwardeesTable
{
    use SortsAwardeesByDecreeDate;

    public static function configure(Table $table): Table
    {
        return $table
            ->lazyLoaded()
            ->paginated([5, 10, 20])
            ->defaultPaginationPageOption(10)
            ->paginationMode(PaginationMode::Cursor)
            ->searchDebounce('750ms')
            ->defaultSort('full_name')
            ->recordUrl(fn (Awardee $record): string => AwardeeResource::getUrl('view', ['record' => $record]))
            ->columns(components: [
                TextColumn::make('rank')
                    ->label(__('Rank'))
                    ->alignCenter()
                    ->limit(length: 30)
                    ->tooltip(fn (?string $state): ?string => mb_strlen($state ?? '') > 30 ? $state : null)
                    ->searchable()
                    ->sortable()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('full_name')
                    ->label(__('Awardee full name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('full_name_nominative')
                    ->label(__('Awardee full name (nominative case)'))
                    ->placeholder('—')
                    ->searchable()
                    // A cursor cannot resume a nullable column: the comparison the
                    // next page needs would be made against NULL.
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('award.name')
                    ->label(__('Award'))
                    ->suffix(fn (
                        ?string $state,
                        Awardee $record
                    ): string => $record->is_posthumous ? ' '.__('(posthumous)') : '')
                    ->toggleable(),
                TextColumn::make('decree.number')
                    ->label(__('Decree number'))
                    ->alignCenter()
                    ->url(fn (Awardee $record): string => DecreeResource::getUrl('view', ['record' => $record->decree]))
                    ->color('primary')
                    ->toggleable(),
                TextColumn::make('decree.date')
                    ->label(__('Decree date'))
                    ->alignCenter()
                    // The order reads the decree date and the number ordinal through
                    // the select aliases the scope adds, which the cursor pagination
                    // can resume on its next page.
                    ->sortable(query: self::decreeDateSortQuery())
                    ->date()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('rank')
                    ->label(__('Rank'))
                    ->multiple()
                    ->options(fn (): array => Awardee::query()
                        ->selectRaw('rank, COUNT(*) as rank_count')
                        ->groupBy('rank')
                        ->orderByDesc('rank_count')
                        ->pluck('rank', 'rank')
                        // The rank is free-form text, so a full phrase would widen
                        // the dropdown. Only the label is shortened; the option value
                        // stays the exact rank the filter compares.
                        ->map(fn (string $rank): string => Str::limit($rank, 60))
                        ->toArray()
                    )
                    ->optionsLimit(limit: 10)
                    ->searchable(),
                SelectFilter::make('award')
                    ->label(__('Award'))
                    ->searchable()
                    ->multiple()
                    ->preload()
                    ->relationship('award', 'name'),
                AwardTypeFilter::make('award'),
                SelectFilter::make('decree')
                    ->label(__('Decree'))
                    ->relationship(
                        'decree',
                        'number',
                        fn (Builder $query): Builder => $query->orderByDesc('date'),
                    )
                    ->searchable()
                    ->multiple()
                    ->optionsLimit(limit: 10)
                    ->preload(),
                SelectFilter::make('decree_year')
                    ->label(__('Year'))
                    ->multiple()
                    // Only the years that actually have awardees are offered, so a year of a
                    // decree that was never imported cannot lead to an empty list.
                    ->options(fn (): array => Decree::query()
                        ->whereHas('awardees')
                        ->whereNotNull('date')
                        // @phpstan-ignore argument.type (the expression is composed per driver, while Larastan insists on a literal string)
                        ->selectRaw(Decree::dateYearExpression().' as year')
                        ->distinct()
                        ->orderByDesc('year')
                        ->pluck('year', 'year')
                        ->toArray()
                    )
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['values'] ?? [],
                        fn (Builder $query, array $years): Builder => $query->whereHas(
                            'decree',
                            fn (Builder $query): Builder => $query->where(
                                function (Builder $query) use ($years): void {
                                    foreach ($years as $year) {
                                        $query->orWhereBetween('date', [
                                            "{$year}-01-01 00:00:00",
                                            "{$year}-12-31 23:59:59",
                                        ]);
                                    }
                                }
                            )
                        )
                    ))
                    ->native(false),
                TernaryFilter::make('is_posthumous')
                    ->label(__('Posthumous'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false),

            ])
            ->filtersFormColumns(2);
    }
}
