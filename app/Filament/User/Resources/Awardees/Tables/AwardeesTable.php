<?php

namespace App\Filament\User\Resources\Awardees\Tables;

use App\Filament\Concerns\MarksAwardeesWithProfiles;
use App\Filament\Concerns\SortsAwardeesByDecreeDate;
use App\Filament\Tables\Filters\AwardeeRankFilter;
use App\Filament\Tables\Filters\AwardTypeFilter;
use App\Filament\Tables\Filters\DecreeYearFilter;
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

class AwardeesTable
{
    use MarksAwardeesWithProfiles;
    use SortsAwardeesByDecreeDate;

    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->splitSearchTerms(false)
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
                self::markWithProfile(
                    TextColumn::make('full_name')
                        ->label(__('Awardee full name'))
                        ->searchable()
                        ->sortable()
                ),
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
                    ): string => trim(
                        ($record->is_posthumous ? ' '.__('(posthumous)') : '')
                        .($record->is_deprived ? ' '.__('(deprived)') : '')
                    ))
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
                AwardeeRankFilter::make(),
                SelectFilter::make('award')
                    ->label(__('Award'))
                    ->searchable()
                    ->multiple()
                    ->preload()
                    ->relationship(
                        'award',
                        'name',
                        fn (Builder $query): Builder => $query
                            ->orderBy($query->qualifyColumn('sort'))
                            ->orderBy($query->qualifyColumn('name')),
                    )
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['values'] ?? [],
                        function (Builder $query, mixed $values): Builder {
                            /** @var Builder<Awardee> $query */
                            $values = is_array($values) ? $values : [$values];
                            $values = array_values(array_map(static fn ($value): int => (int) $value, $values));

                            return $query->ofAwards($values);
                        },
                    ))
                    ->native(false),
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
                DecreeYearFilter::make(
                    relationship: 'decree',
                    optionsQuery: fn (Builder $query): Builder => $query->whereHas('awardees'),
                ),
                TernaryFilter::make('is_posthumous')
                    ->label(__('Posthumous'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false),
                TernaryFilter::make('is_deprived')
                    ->label(__('Deprived'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false),

            ])
            ->filtersFormColumns(2);
    }
}
