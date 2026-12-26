<?php

namespace App\Filament\Admin\Resources\Awards\RelationManagers;

use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Concerns\MarksAwardeesWithProfiles;
use App\Filament\Concerns\SortsAwardeesByDecreeDate;
use App\Filament\Tables\Filters\DecreeYearFilter;
use App\Filament\User\Resources\Decrees\DecreeResource as UserDecreeResource;
use App\Models\Award;
use App\Models\Awardee;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AwardeesRelationManager extends RelationManager
{
    use MarksAwardeesWithProfiles;
    use SortsAwardeesByDecreeDate;

    protected static string $relationship = 'awardees';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        /** @var Award $ownerRecord */
        return match (true) {
            $ownerRecord->isStatePrize() => __('Laureates'),
            $ownerRecord->isHonoraryTitle() => __('Awarded the title'),
            $ownerRecord->isHeroOfUkraine() => __('Heroes of Ukraine'),
            default => __('Awardees'),
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(null)
            ->query(function (): Builder {
                /** @var Award $award */
                $award = $this->getOwnerRecord();

                return $award->awardeesQuery();
            })
            ->defaultSort('full_name')
            ->recordUrl(fn (Awardee $record): string => AwardeeResource::getUrl(
                'edit',
                ['record' => $record],
            ))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'decree',
                'profile',
            ]))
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
                    showUnpublishedProfiles: true,
                ),
                TextColumn::make('full_name_nominative')
                    ->label(__('Awardee full name (nominative case)'))
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('decree.number')
                    ->label(__('Decree number'))
                    ->alignCenter()
                    ->url(fn (Awardee $record): string => UserDecreeResource::getUrl(
                        'view',
                        ['record' => $record->decree],
                        panel: 'user',
                    ), shouldOpenInNewTab: true)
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
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
