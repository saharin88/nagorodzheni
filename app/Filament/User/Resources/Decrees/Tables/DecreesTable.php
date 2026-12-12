<?php

namespace App\Filament\User\Resources\Decrees\Tables;

use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Decrees\DecreeResource;
use App\Models\Decree;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\IconSize;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DecreesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->lazyLoaded()
            ->paginated([5, 10, 20])
            ->defaultPaginationPageOption(10)
            ->paginationMode(PaginationMode::Cursor)
            ->searchDebounce('750ms')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->where('is_amendment', false)
                // The cursor pagination turns every order into a comparison, so it can only
                // order plain columns whose value it reads from the model. The date is kept
                // both with and without the time part, so the query orders the normalised
                // date under the `date_only` name, which the model exposes for the cursor.
                ->select('decrees.*')
                ->selectRaw(match (DB::connection()->getDriverName()) {
                    'pgsql' => 'CAST(decrees.date AS DATE) as date_only',
                    default => 'DATE(decrees.date) as date_only',
                }))
            ->searchPlaceholder(__('Decree number'))
            ->defaultSort('date', 'desc')
            ->recordUrl(fn (Decree $record): string => DecreeResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('number')
                    ->label(__('Decree number'))
                    ->alignCenter()
                    ->searchable()
                    ->icon(fn (Decree $record): ?Heroicon => $record->is_hero ? Heroicon::Star : null)
                    ->iconColor('warning')
                    ->iconPosition(IconPosition::After)
                    ->tooltip(fn (Decree $record): array|string|null => $record->is_hero
                        ? __('Decree about conferring the Hero of Ukraine title')
                        : null)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('number', $search)),
                TextColumn::make('date')
                    ->label(__('Decree date'))
                    ->alignCenter()
                    ->date()
                    // The cursor pagination turns every order into a where clause on the same
                    // column, so the order has to reference the normalised `date_only` alias
                    // that the query selects. The identifier keeps the order deterministic,
                    // which the cursor requires when several decrees share the same date.
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

                        /** @var Builder<Decree> $query */
                        return $query->orderBy('date_only', $direction)->orderBy('id', $direction);
                    }),
                TextColumn::make('awardees_count')
                    ->label(__('Awardees'))
                    ->counts([
                        'awardees',
                        'awardees as posthumous_awardees_count' => fn (Builder $query): Builder => $query->where('is_posthumous', true),
                    ])
                    ->url(fn ($state, Decree $record): ?string => $state > 0 ? AwardeeResource::getFilteredIndexUrl([
                        'decree' => [$record->getKey()],
                    ]) : null)
                    ->suffix(fn (Decree $record): string => $record->posthumous_awardees_count > 0
                        ? ' '.($record->posthumous_awardees_count < $record->awardees_count
                            ? __('(:count posthumous)', ['count' => $record->posthumous_awardees_count])
                            : __('(posthumous)'))
                        : '')
                    ->alignCenter()
                    ->color('primary')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('decree_year')
                    ->label(__('Year'))
                    ->options(fn (): array => Decree::query()
                        ->where('is_amendment', false)
                        ->whereNotNull('date')
                        ->selectRaw(match (DB::connection()->getDriverName()) {
                            'sqlite' => "strftime('%Y', date) as year",
                            'pgsql' => "to_char(date, 'YYYY') as year",
                            default => 'YEAR(date) as year',
                        })
                        ->distinct()
                        ->orderByDesc('year')
                        ->pluck('year', 'year')
                        ->toArray()
                    )
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'],
                        fn (Builder $query, $year): Builder => $query->whereBetween('date', [
                            "{$year}-01-01 00:00:00",
                            "{$year}-12-31 23:59:59",
                        ])
                    ))
                    ->native(false),
                TernaryFilter::make('is_hero')
                    ->label(__('Hero of Ukraine title'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('president')
                        ->label(__('Decree on the President of Ukraine website'))
                        ->url(fn ($record) => Str::sanitizeUrl($record->url), shouldOpenInNewTab: true)
                        ->visible(fn ($record) => filled($record->url)),

                    Action::make('rada')
                        ->label(__('Decree on the Verkhovna Rada website'))
                        ->url(fn ($record) => $record->rada_url, shouldOpenInNewTab: true)
                        ->visible(fn ($record) => filled($record->rada_url)),
                ])
                    ->dropdownWidth(Width::TwoExtraSmall)
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->link()
                    ->iconSize(IconSize::Small)
                    ->label(__('Sources')),
            ]);
    }
}
