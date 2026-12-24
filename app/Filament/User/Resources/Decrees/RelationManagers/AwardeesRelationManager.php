<?php

namespace App\Filament\User\Resources\Decrees\RelationManagers;

use App\Filament\Concerns\MarksAwardeesWithProfiles;
use App\Filament\Concerns\RecoversFromStaleCursor;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Awards\AwardResource;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Lists the awardees of a single decree for the visitors of the public panel.
 *
 * The table mirrors the awardee resource; Filament renders it read-only
 * because it is displayed on a view page.
 */
class AwardeesRelationManager extends RelationManager
{
    use MarksAwardeesWithProfiles;
    use RecoversFromStaleCursor;
    use RestrictsFileUploadsToSchemaComponents;

    protected static string $relationship = 'awardees';

    /**
     * Title the awardees table of the decree.
     */
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Awardees');
    }

    public function table(Table $table): Table
    {
        $awardOptions = $this->awardOptions();
        $hasPosthumousAwardees = $this->hasPosthumousAwardees();

        return $table
            ->stackedOnMobile()
            ->paginated([5, 10, 20])
            ->defaultPaginationPageOption(10)
            ->paginationMode(PaginationMode::Cursor)
            ->searchDebounce('750ms')
            ->heading(null)
            ->recordTitleAttribute('full_name')
            ->defaultSort('full_name')
            ->recordUrl(fn (Awardee $record): string => AwardeeResource::getUrl('view', ['record' => $record]))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['award', 'profile']))
            ->columns([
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
                        ->sortable(),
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
                    ->url(fn (Awardee $record): string => AwardResource::getUrl('view', ['record' => $record->award]))
                    ->color('primary')
                    ->suffix(fn (Awardee $record): string => $record->is_posthumous ? ' '.__('(posthumous)') : '')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('award')
                    ->label(__('Award'))
                    ->options($awardOptions)
                    ->multiple()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['values'] ?? [],
                        function (Builder $query, mixed $values): Builder {
                            $values = is_array($values) ? $values : [$values];

                            return $query->whereIn(
                                'awardees.award_id',
                                Award::expandFilterAwardIds(array_values(array_map(static fn ($value): int => (int) $value, $values))),
                            );
                        },
                    ))
                    // A single-award decree has nothing to narrow down, so the filter
                    // would only take the space of the posthumous one.
                    ->visible(count($awardOptions) > 1)
                    ->native(false),
                TernaryFilter::make('is_posthumous')
                    ->label(__('Posthumous'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false)
                    ->visible($hasPosthumousAwardees),
            ]);
    }

    /**
     * Get the awards the decree confers, keyed by the award identifier.
     *
     * The visitors of a decree page filter the awardees of that decree only, so the
     * whole award registry is not worth offering: the options are read from a single
     * subquery over the decree's awardees, and they keep the order of the awards
     * tables. A decree confers a dozen awards at most, so the options are rendered
     * at once instead of being searched for on the server.
     *
     * @return array<int, string>
     */
    private function awardOptions(): array
    {
        $effectiveAwardIds = Award::query()
            ->whereIn('id', Awardee::query()
                ->select('award_id')
                ->where('decree_id', $this->decree()->getKey()))
            ->selectRaw('DISTINCT COALESCE(successor_id, id) AS effective_award_id')
            ->pluck('effective_award_id')
            ->map(static fn (int|string $id): int => (int) $id)
            ->all();

        return Award::query()
            ->current()
            ->whereIn('awards.id', $effectiveAwardIds)
            ->orderBy('awards.sort')
            ->orderBy('awards.name')
            ->pluck('awards.name', 'awards.id')
            ->all();
    }

    /**
     * Tell whether the decree awards anyone posthumously.
     *
     * The check is answered by the awardees index of the decree, and the visitor only
     * sees the posthumous filter when both answers are possible.
     */
    private function hasPosthumousAwardees(): bool
    {
        return $this->decree()
            ->awardees()
            ->where('is_posthumous', true)
            ->exists();
    }

    /**
     * Get the decree the awardees belong to.
     *
     * The relation manager serves the decree page only, so the owner record is always
     * a decree; the accessor states that for the static analysis.
     */
    private function decree(): Decree
    {
        /** @var Decree $decree */
        $decree = $this->getOwnerRecord();

        return $decree;
    }
}
