<?php

namespace App\Filament\Admin\Resources\Awards\Tables;

use App\Contracts\AwardMerger;
use App\Contracts\AwardSorter;
use App\Enums\AwardType;
use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Models\Award;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AwardsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->persistInSession()
            ->paginated([5, 10, 25, 50, 200])
            ->defaultPaginationPageOption(200)
            ->defaultSort('sort')
            ->modifyQueryUsing(function (Builder $query): Builder {
                /** @var Builder<Award> $query */
                return $query->withAwardeeCounts();
            })
            ->reorderable('sort')
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->alignCenter()
                    ->sortable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('image_path')
                    ->label('')
                    ->view('filament.tables.columns.award-image')
                    ->extraAttributes(['class' => 'flex w-full justify-center'])
                    ->extraCellAttributes(['class' => 'text-center'])
                    ->toggleable()
                    ->disabledClick(),
                TextColumn::make('name')
                    ->label(__('Award name'))
                    ->formatStateUsing(fn (string $state): string => Str::ucfirst($state))
                    ->description(fn (Award $record): null|string|array => $record->successor_id
                        ? __('Equated to: :name', ['name' => $record->successor->name])
                        : null
                    )
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('Award type'))
                    ->badge()
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('established_date')
                    ->label(__('Award established date'))
                    ->date('d.m.Y')
                    ->alignCenter()
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('awardees_count')
                    ->label(__('Awardees'))
                    ->url(fn ($state, Award $record): ?string => $state > 0 ? AwardeeResource::getFilteredIndexUrl([
                        'award' => [$record->getKey()],
                    ]) : null)
                    ->suffix(fn (Award $record): string => $record->posthumous_awardees_count > 0
                        ? ' '.__('(:count posthumous)', ['count' => $record->posthumous_awardees_count])
                        : '')
                    ->color('primary')
                    ->alignCenter()
                    ->formatStateUsing(fn (int $state) => $state > 0 ? $state : '—')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('Award type'))
                    ->multiple()
                    ->options(AwardType::class)
                    ->native(false),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make(),
                    Action::make('moveToEndOfSort')
                        ->label(__('Move to end of sorting'))
                        ->icon(Heroicon::OutlinedArrowDown)
                        ->requiresConfirmation()
                        ->modalHeading(__('Move to end of sorting'))
                        ->modalDescription(__('Move this award to the end of the sorting?'))
                        ->modalSubmitActionLabel(__('Move'))
                        ->action(function (Award $record, AwardSorter $awardSorter): void {
                            $moved = $awardSorter->moveToEnd(collect([$record]));

                            Notification::make()
                                ->success()
                                ->title(__('Awards moved'))
                                ->body(__('Moved awards: :count', ['count' => $moved]))
                                ->send();
                        }),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('mergeAwards')
                        ->label(__('Merge awards'))
                        ->icon(Heroicon::OutlinedArrowsPointingIn)
                        ->requiresConfirmation()
                        ->modalHeading(__('Merge awards'))
                        ->modalDescription(__('The awardees of the selected awards are linked to the award with the most awardees. The other selected awards are deleted.'))
                        ->modalSubmitActionLabel(__('Merge'))
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, AwardMerger $awardMerger): void {
                            try {
                                $primaryAward = $awardMerger->merge($records);
                            } catch (InvalidArgumentException $exception) {
                                Notification::make()
                                    ->danger()
                                    ->title(__('Unable to merge awards'))
                                    ->body($exception->getMessage())
                                    ->send();

                                return;
                            }

                            Notification::make()
                                ->success()
                                ->title(__('Awards merged'))
                                ->body(__('The awardees are linked to ":award" now. Deleted awards: :count', [
                                    'award' => $primaryAward->name,
                                    'count' => $records->count() - 1,
                                ]))
                                ->send();
                        }),
                    BulkAction::make('moveToEndOfSort')
                        ->label(__('Move to end of sorting'))
                        ->icon(Heroicon::OutlinedArrowDown)
                        ->requiresConfirmation()
                        ->modalHeading(__('Move to end of sorting'))
                        ->modalDescription(__('Move the selected awards to the end of the sorting?'))
                        ->modalSubmitActionLabel(__('Move'))
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, AwardSorter $awardSorter): void {
                            $moved = $awardSorter->moveToEnd($records);

                            Notification::make()
                                ->success()
                                ->title(__('Awards moved'))
                                ->body(__('Moved awards: :count', ['count' => $moved]))
                                ->send();
                        }),
                    DeleteBulkAction::make()
                        // The per-record check hides the protected awards from the
                        // bulk delete: the awardees table restricts the foreign key,
                        // so a selected award with awardees would fail the request.
                        ->authorizeIndividualRecords(),
                ]),
            ]);
    }
}
