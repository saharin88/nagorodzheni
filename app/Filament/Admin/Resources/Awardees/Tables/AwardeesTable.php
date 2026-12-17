<?php

namespace App\Filament\Admin\Resources\Awardees\Tables;

use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Admin\Resources\Decrees\DecreeResource;
use App\Filament\AwardTypeFilter;
use App\Jobs\InflectAwardeeNamesJob;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class AwardeesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->paginated([5, 10, 25, 50, 500, 1000])
            ->defaultSort('full_name')
            ->columns(components: [
                TextColumn::make('rank')
                    ->label(__('Rank'))
                    ->alignCenter()
                    ->limit(length: 30)
                    ->tooltip(fn (?string $state): ?string => mb_strlen($state ?? '') > 30 ? $state : null)
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('id')
                    ->label('ID')
                    ->alignCenter()
                    ->sortable()
                    ->copyable()
                    ->toggleable(),
                TextColumn::make('full_name')
                    ->label(__('Awardee full name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('full_name_nominative')
                    ->label(__('Awardee full name (nominative case)'))
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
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
                    ->url(fn (?string $state, Awardee $record): string => DecreeResource::getFilteredIndexUrl(
                        search: $state
                    ))
                    ->color('primary')
                    ->toggleable(),
                TextColumn::make('decree.date')
                    ->label(__('Decree date'))
                    ->alignCenter()
                    ->sortable()
                    ->date()
                    ->toggleable(isToggledHiddenByDefault: true),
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
                Filter::make('missing_nominative_name')
                    ->label(__('Missing nominative name'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->where(function (Builder $query) {
                        $query->whereNull('full_name_nominative')
                            ->orWhere('full_name_nominative', '');
                    })),
                Filter::make('full_name_equal_nominative')
                    ->label(__('Full name equals nominative'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereColumn('full_name', 'full_name_nominative')),
            ])
            ->filtersFormColumns(2)
            ->recordActions([
                ActionGroup::make([
                    Action::make('edit')
                        ->icon(Heroicon::OutlinedPencilSquare)
                        ->url(fn (Awardee $record): string => AwardeeResource::getUrl('edit', ['record' => $record])),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('fillNominativeNames')
                        ->label(__('Fill nominative names'))
                        ->icon(Heroicon::OutlinedLanguage)
                        ->requiresConfirmation()
                        ->modalHeading(__('Fill missing nominative names'))
                        ->modalDescription(__('Run nominative names inflection for selected awardees where this field is empty?'))
                        ->modalSubmitActionLabel(__('Fill'))
                        ->deselectRecordsAfterCompletion()
                        ->fetchSelectedRecords(false)
                        ->action(function (Collection $records): void {
                            $records->chunk(1000)
                                ->each(function (Collection $chunk) {
                                    InflectAwardeeNamesJob::dispatch($chunk->all());
                                });

                            Notification::make()
                                ->success()
                                ->title(__('Process started'))
                                ->body(__('Nominative names are being generated in the background.'))
                                ->send();
                        }),
                    BulkAction::make('changeAward')
                        ->label(__('Change award'))
                        ->icon(Heroicon::OutlinedTrophy)
                        ->modalHeading(__('Change award'))
                        ->modalDescription(__('The selected awardees are linked to the award you choose.'))
                        ->modalSubmitActionLabel(__('Change'))
                        ->modalWidth(Width::Small)
                        ->deselectRecordsAfterCompletion()
                        ->schema([
                            Select::make('award_id')
                                ->label(__('Award'))
                                ->options(fn (): array => Award::query()
                                    ->orderBy('name')
                                    ->pluck('name', 'id')
                                    ->all()
                                )
                                ->searchable()
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $award = Award::query()->whereKey($data['award_id'])->firstOrFail();

                            Awardee::query()
                                ->whereKey($records->pluck('id')->all())
                                ->update(['award_id' => $award->getKey()]);

                            Notification::make()
                                ->success()
                                ->title(__('Award changed'))
                                ->body(__('The awardees are linked to ":award" now. Updated awardees: :count', [
                                    'award' => $award->name,
                                    'count' => $records->count(),
                                ]))
                                ->send();
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
