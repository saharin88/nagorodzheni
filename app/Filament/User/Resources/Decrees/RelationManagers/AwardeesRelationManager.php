<?php

namespace App\Filament\User\Resources\Decrees\RelationManagers;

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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lists the awardees of a single decree for the visitors of the public panel.
 *
 * The table mirrors the awardee resource; Filament renders it read-only
 * because it is displayed on a view page.
 */
class AwardeesRelationManager extends RelationManager
{
    use RestrictsFileUploadsToSchemaComponents;

    protected static string $relationship = 'awardees';

    public function table(Table $table): Table
    {
        $awardOptions = $this->awardOptions();
        $hasPosthumousAwardees = $this->hasPosthumousAwardees();

        return $table
            ->paginated([5, 10, 20])
            ->defaultPaginationPageOption(10)
            ->paginationMode(PaginationMode::Cursor)
            ->searchDebounce('750ms')
            ->heading(null)
            ->recordTitleAttribute('full_name')
            ->defaultSort('full_name')
            ->recordUrl(fn (Awardee $record): string => AwardeeResource::getUrl('view', ['record' => $record]))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('award'))
            ->columns([
                TextColumn::make('rank')
                    ->label(__('Rank'))
                    ->alignCenter()
                    ->limit(length: 30)
                    ->tooltip(fn (?string $state): ?string => mb_strlen($state ?? '') > 30 ? $state : null)
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('full_name')
                    ->label(__('Awardee full name'))
                    ->searchable()
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return match (strtolower($direction)) {
                            'desc' => $query->orderByRaw('full_name COLLATE UKRAINIAN_CI desc'),
                            default => $query->orderByRaw('full_name COLLATE UKRAINIAN_CI asc'),
                        };
                    }),
                TextColumn::make('full_name_nominative')
                    ->label(__('Awardee full name (nominative case)'))
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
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
                    ->attribute('award_id')
                    ->options($awardOptions)
                    ->multiple()
                    // A single-award decree has nothing to narrow down, so the filter
                    // would only take the space of the posthumous one.
                    ->visible(count($awardOptions) > 1),
                SelectFilter::make('is_posthumous')
                    ->label(__('Posthumous'))
                    ->options([
                        '1' => __('Yes'),
                        '0' => __('No'),
                    ])
                    // A decree without posthumous awards can only be answered one way.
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
        return Award::query()
            ->whereIn('awards.id', Awardee::query()
                ->select('award_id')
                ->where('decree_id', $this->decree()->getKey()))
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
