<?php

namespace App\Filament\User\Resources\Awards\RelationManagers;

use App\Filament\Concerns\MarksAwardeesWithProfiles;
use App\Filament\Concerns\RecoversFromStaleCursor;
use App\Filament\Concerns\SortsAwardeesByDecreeDate;
use App\Filament\Tables\Filters\DecreeYearFilter;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Awards\Pages\ViewAward;
use App\Filament\User\Resources\Decrees\DecreeResource;
use App\Models\Award;
use App\Models\Awardee;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Lists the awardees of a single award for the visitors of the public panel.
 *
 * The table mirrors the awardee resource; Filament renders it read-only
 * because it is displayed on a view page.
 */
class AwardeesRelationManager extends RelationManager
{
    use MarksAwardeesWithProfiles;
    use RecoversFromStaleCursor;
    use RestrictsFileUploadsToSchemaComponents;
    use SortsAwardeesByDecreeDate;

    protected static string $relationship = 'awardees';

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                /** @var Award $award */
                $award = $this->getOwnerRecord();

                return $award->awardeesQuery();
            })
            ->stackedOnMobile()
            ->paginated([5, 10, 20])
            ->defaultPaginationPageOption(10)
            ->paginationMode(PaginationMode::Cursor)
            ->searchDebounce('750ms')
            ->heading(null)
            ->recordTitleAttribute('full_name')
            ->defaultSort('full_name')
            ->recordUrl(fn (Awardee $record): string => AwardeeResource::getUrl('view', ['record' => $record]))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['decree', 'profile']))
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
                        ->suffix(fn (Awardee $record): string => trim(
                            ($record->is_posthumous ? ' '.__('(posthumous)') : '')
                            .($record->is_deprived ? ' '.__('(deprived)') : '')
                        ))
                        ->searchable()
                        ->sortable(),
                ),
                TextColumn::make('full_name_nominative')
                    ->label(__('Awardee full name (nominative case)'))
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('decree.number')
                    ->label(__('Decree number'))
                    ->alignCenter()
                    ->url(fn (Awardee $record): string => DecreeResource::getUrl('view', ['record' => $record->decree]))
                    ->color('primary')
                    ->toggleable(),
                TextColumn::make('decree.date')
                    ->label(__('Decree date'))
                    ->alignCenter()
                    ->sortable(query: self::decreeDateSortQuery())
                    ->date()
                    ->toggleable(),
            ])
            ->filters([
                DecreeYearFilter::make(
                    relationship: 'decree',
                    optionsQuery: fn (Builder $query): Builder => $query->whereHas(
                        'awardees',
                        function (Builder $awardees): Builder {
                            /** @var Builder<Awardee> $awardees */
                            return $awardees->ofAwards([
                                (int) $this->getOwnerRecord()->getKey(),
                            ]);
                        },
                    ),
                ),
                TernaryFilter::make('is_posthumous')
                    ->label(__('Posthumous'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false),
                TernaryFilter::make('is_deprived')
                    ->label(__('Deprived'))
                    ->placeholder(__('filament-tables::table.filters.select.placeholder'))
                    ->native(false),
            ]);
    }

    /**
     * Title the awardees table.
     *
     * A state prize honours laureates, an honorary title is conferred, and the Hero of
     * Ukraine title names its holders heroes, so each of them carries its own wording
     * instead of the general one.
     *
     * @param  Award&Model  $ownerRecord
     */
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return match (true) {
            $ownerRecord->isStatePrize() => __('Laureates'),
            $ownerRecord->isHonoraryTitle() => __('Awarded the title'),
            $ownerRecord->isHeroOfUkraine() => __('Heroes of Ukraine'),
            default => __('Awardees'),
        };
    }

    /**
     * @param  Award&Model  $ownerRecord
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        if ($pageClass === ViewAward::class) {
            /** @var Award $ownerRecord */
            return $ownerRecord->awardeesQuery()->exists();
        }

        return true;
    }
}
